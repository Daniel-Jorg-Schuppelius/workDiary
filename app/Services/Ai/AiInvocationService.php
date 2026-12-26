<?php
/*
 * Created on   : Thu Jul 16 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInvocationService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\Ai\AiFamily;
use App\Models\Ai\AiProviderConnection;
use App\Models\Audit\AuditLog;
use App\Models\Platform\Organization;
use App\Services\Ai\Contracts\AiInvoker;
use App\Services\Ai\Contracts\{AiRequestInterface, InstructedRequest, LlmProviderInterface, TranslatesTextInterface};
use App\Services\Ai\Dto\{AiCapability, AiClassificationResult, AiContentRoute, AiExtractionResult, AiFindResult, AiInstructionText, AiInvocationResult, AiTextResult, AiTranslationResult, ClassifyRequest, ExplainRequest, ExtractRequest, FindRequest, FormulateRequest, SummarizeRequest, TranslateRequest};
use App\Services\Ai\Exceptions\{AiException, AiUnavailableException};
use App\Services\Ai\Support\SensitiveDataMask;
use App\Support\MorphMap;
use Illuminate\Support\Facades\{Auth, Cache};
use Throwable;

/**
 * Ausführung eines KI-Aufrufs (Feature 025, MVP-399): Routing →
 * Budget-Vorab-Check → Ergebnis-Cache → Provider-Aufruf mit
 * Fallback-Kette. Jeder Kandidat wurde vom Resolver bereits durch das
 * Sensibilitäts-/Profil-Gate gefiltert — die Fallback-Kette kann daher
 * keine Grenze überschreiten. Fehlgeschlagene Verbindungen werden im
 * Health-Tracking vermerkt (Auto-Disable nach Schwelle); erfolgreiche
 * Aufrufe schreiben Verbrauch und ein Audit-Ereignis OHNE
 * Prompt-/Antwort-Klartext.
 *
 * Maskierung (MVP-1671): Je Kandidat entscheidet die Verbindung — Cloud
 * immer, lokal nach `ai.privacy.mask_local` —, ob IBAN, USt-IdNr.,
 * Steuer-IDs, E-Mail und Telefon vor dem Anbieter durch Platzhalter ersetzt
 * werden. Cache-Schlüssel und Cache-Wert beziehen sich auf die maskierte
 * Anfrage bzw. Antwort; die Rückersetzung geschieht erst beim Zurückgeben.
 *
 * Weiche nach Inhalt (MVP-2058): Vor dem Routing bestimmt
 * {@see AiContentRouting} aus den Funden der Maskierung die Stufe der
 * Anfrage; das Audit nennt Anbieter und Grund (Stufe und Fundarten), ein
 * Abbruch an der Weiche wird als `ai.routing_blocked` festgehalten.
 *
 * Anweisungsbibliothek (MVP-2076): Trägt die Anfrage eine freigegebene
 * Anweisung, vermerken Audit und Ergebnis deren Fassung; angewandt gilt sie
 * nur bei Sprachmodellen.
 */
class AiInvocationService implements AiInvoker {
    /** Cache-Art je Ergebnisklasse: kurze Schlüssel statt Klassennamen im Cache. */
    private const array RESULT_KINDS = [
        'text' => AiTextResult::class,
        'classification' => AiClassificationResult::class,
        'find' => AiFindResult::class,
        'translation' => AiTranslationResult::class,
        'extraction' => AiExtractionResult::class,
    ];

    public function __construct(
        private readonly AiCapabilityRegistry $registry,
        private readonly AiRoutingResolver $resolver,
        private readonly AiBudgetService $budget,
        private readonly AiProviderFactory $providers,
        private readonly AiConnectionChoice $choice,
        private readonly AiConnectionPrivacy $privacy,
        private readonly AiContentRouting $contentRouting,
    ) {}

    public function invoke(
        Organization $organization,
        string $capabilityKey,
        AiRequestInterface $request,
        ?int $requestedConnectionId = null,
        array $declared = [],
    ): AiInvocationResult {
        $capability = $this->registry->get($capabilityKey);

        if ($request->verb() !== $capability->verb) {
            throw new AiException((string) __('ai.error.verb_mismatch', [
                'verb' => $request->verb()->value,
                'capability' => $capabilityKey,
                'expected' => $capability->verb->value,
            ]));
        }

        // Wahl aus der Vorschlagskomponente (MVP-1590), wenn der Aufrufer keine Verbindung nennt.
        $requestedConnectionId ??= $this->choice->for($capabilityKey);
        $route = $this->contentRouting->route($organization, $capability, $request, $declared);
        try {
            $candidates = $this->resolver->resolveCandidates($organization, $capabilityKey, $requestedConnectionId, $route);
        } catch (AiUnavailableException $e) {
            if ($e->reason === AiUnavailableException::REASON_CONTENT_BLOCKED) {
                $this->auditBlocked($organization, $capability, $route);
            }

            throw $e;
        }

        $instruction = $request instanceof InstructedRequest ? $request->instruction() : null;
        $lastError = null;
        foreach ($candidates as $index => $connection) {
            // Je Kandidat neu: ein Fallback von lokal auf Cloud maskiert, der umgekehrte Weg nicht.
            $mask = $this->privacy->masksFor($organization, $connection) ? new SensitiveDataMask() : null;
            $sent = $mask?->maskRequest($request) ?? $request;
            $cacheKey = $this->cacheKey($organization, $capability, $connection, $sent);

            $cached = $this->fromCache(Cache::get($cacheKey));
            if ($cached !== null) {
                return $this->wrap($organization, $capability, $connection, $mask?->restoreResult($cached) ?? $cached, $index > 0, true, $requestedConnectionId, $mask, $route, $instruction);
            }

            $this->budget->assertWithinBudget($organization, $connection->family, $sent->estimatedUnits());

            try {
                $provider = $this->providers->make($connection);
                $result = $this->perform($provider, $sent);
            } catch (Throwable $e) {
                // Redigiert: gekürzte, lokalisierte Meldung, nie Prompt-Inhalte.
                $lastError = $e;
                $connection->recordConnectionFailure(AiException::describe($e));

                continue;
            }

            $connection->recordConnectionSuccess();

            $units = $result->usage->unitsFor($connection->family);
            $this->budget->recordUsage(
                $organization,
                $connection->family,
                $units > 0 ? $units : $sent->estimatedUnits()
            );

            // Im Cache liegt die maskierte Antwort — kein Klartext der Platzhalter.
            Cache::put($cacheKey, $this->cacheable($result), now()->addDays(max(1, (int) config('ai.cache_ttl_days', 7))));

            return $this->wrap($organization, $capability, $connection, $mask?->restoreResult($result) ?? $result, $index > 0, false, $requestedConnectionId, $mask, $route, $instruction);
        }

        if ($lastError !== null && ! $lastError instanceof AiException) {
            report($lastError); // Unerwartete Fehlerklassen sichtbar machen.
        }

        throw AiUnavailableException::allProvidersFailed($capabilityKey);
    }

    private function perform(
        object $provider,
        AiRequestInterface $request,
    ): AiTextResult|AiClassificationResult|AiFindResult|AiTranslationResult|AiExtractionResult {
        if ($request instanceof TranslateRequest) {
            if (! $provider instanceof TranslatesTextInterface) {
                throw new AiException((string) __('ai.error.verb_translate_unsupported'));
            }

            return $provider->translate($request);
        }

        if (! $provider instanceof LlmProviderInterface) {
            throw new AiException((string) __('ai.error.verb_translate_only'));
        }

        return match (true) {
            $request instanceof FormulateRequest => $provider->formulate($request),
            $request instanceof SummarizeRequest => $provider->summarize($request),
            $request instanceof ClassifyRequest => $provider->classify($request)->onlyFromCatalog($request->catalog),
            $request instanceof ExplainRequest => $provider->explain($request),
            $request instanceof FindRequest => $provider->find($request),
            $request instanceof ExtractRequest => $provider->extract($request)->onlyFromSchema($request->schema),
            default => throw new AiException('Unbekannter KI-Request-Typ: ' . $request::class),
        };
    }

    private function wrap(
        Organization $organization,
        AiCapability $capability,
        AiProviderConnection $connection,
        AiTextResult|AiClassificationResult|AiFindResult|AiTranslationResult|AiExtractionResult $result,
        bool $fallbackUsed,
        bool $fromCache,
        ?int $requestedConnectionId = null,
        ?SensitiveDataMask $mask = null,
        ?AiContentRoute $route = null,
        ?AiInstructionText $instruction = null,
    ): AiInvocationResult {
        // Anweisungsfeld haben nur Sprachmodelle; Übersetzungsdienste lassen die Anweisung weg (MVP-2076).
        $appliedInstruction = $instruction !== null && $connection->family === AiFamily::Llm ? $instruction->versionId : null;
        // Audit ohne Prompt-/Antwort-Klartext (Feature 025, Leitprinzip 8);
        // Cache-Treffer erzeugen keinen neuen Provider-Kontakt und werden
        // nicht erneut auditiert.
        if (! $fromCache) {
            $actor = Auth::user();
            AuditLog::create([
                'organization_id' => $organization->id,
                'user_id' => $actor instanceof \App\Models\Platform\User ? (int) $actor->getKey() : null,
                'event' => 'ai.invoked',
                'auditable_type' => MorphMap::stableKey($connection::class),
                'auditable_id' => $connection->getKey(),
                'changes' => [
                    'capability' => $capability->key,
                    'verb' => $capability->verb->value,
                    'provider' => $connection->provider->value,
                    'prompt_version' => $capability->promptVersion,
                    'fallback_used' => $fallbackUsed,
                    // Nutzerwahl der Verbindung (Feature 025): gewählt und ob sie auch geantwortet hat.
                    'connection_chosen' => $requestedConnectionId !== null,
                    'chosen_connection_id' => $requestedConnectionId,
                    // Maskierung (MVP-1671): null = nicht angewandt (lokal), sonst nur Anzahl je Art — nie Werte.
                    'masked' => $mask?->counts(),
                    // Weiche nach Inhalt (MVP-2058): Stufe und Fundarten, nie Werte.
                    'routing' => $route?->toAudit(),
                    // Anweisungsbibliothek (MVP-2076): Fassung und ob der Anbieter sie bekam, nie der Text.
                    'instruction' => $instruction !== null ? ['version_id' => $instruction->versionId, 'applied' => $appliedInstruction !== null] : null,
                ],
            ]);
        }

        return new AiInvocationResult(
            capability: $capability->key,
            connectionId: (int) $connection->id,
            provider: $connection->provider,
            result: $result,
            fallbackUsed: $fallbackUsed,
            fromCache: $fromCache,
            instructionVersionId: $appliedInstruction,
        );
    }

    /** Abbruch an der Weiche nach Inhalt: Fähigkeit und Grund, ohne Text und ohne Werte. */
    private function auditBlocked(Organization $organization, AiCapability $capability, AiContentRoute $route): void {
        $actor = Auth::user();
        AuditLog::create([
            'organization_id' => $organization->id,
            'user_id' => $actor instanceof \App\Models\Platform\User ? (int) $actor->getKey() : null,
            'event' => 'ai.routing_blocked',
            'auditable_type' => MorphMap::stableKey($organization::class),
            'auditable_id' => $organization->getKey(),
            'changes' => [
                'capability' => $capability->key,
                'verb' => $capability->verb->value,
                'routing' => $route->toAudit(),
            ],
        ]);
    }

    /**
     * Cache-Form des Ergebnisses: Art und Felder — der Cache hält keine Objekte (CLAUDE.md „Cache“).
     *
     * @return array{kind: string, data: array<string, mixed>}
     */
    private function cacheable(AiTextResult|AiClassificationResult|AiFindResult|AiTranslationResult|AiExtractionResult $result): array {
        return ['kind' => (string) array_search($result::class, self::RESULT_KINDS, true), 'data' => $result->toArray()];
    }

    private function fromCache(mixed $cached): AiTextResult|AiClassificationResult|AiFindResult|AiTranslationResult|AiExtractionResult|null {
        if (! is_array($cached)) {
            return null;
        }
        $kind = $cached['kind'] ?? null;
        $data = $cached['data'] ?? null;
        $class = is_string($kind) ? (self::RESULT_KINDS[$kind] ?? null) : null;

        return $class !== null && is_array($data) ? $class::fromArray($data) : null;
    }

    private function cacheKey(
        Organization $organization,
        AiCapability $capability,
        AiProviderConnection $connection,
        AiRequestInterface $request,
    ): string {
        return sprintf(
            'ai:result:%d:%s:v%d:c%d:%s',
            $organization->id,
            $capability->key,
            $capability->promptVersion,
            $connection->id,
            $request->fingerprint()
        );
    }
}
