<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentSummaryService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai\Suggestions;

use App\Enums\Ai\{AiContentFinding, AiInstructionCapability, AiInstructionStatus};
use App\Enums\Document\DocumentTextFailure;
use App\Exceptions\DocumentTextUnavailableException;
use App\Models\Ai\DocumentSummary;
use App\Models\Document\Document;
use App\Models\Platform\{Organization, User};
use App\Services\Ai\{AiInvocationService, AiMemoryService};
use App\Services\Ai\Dto\{AiTextResult, SummarizeRequest};
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Instructions\AiInstructionLibrary;
use App\Services\Ai\Support\CustomerNameMasker;
use App\Services\Document\DocumentTextExtractor;
use CommonToolkit\Helper\Data\StringHelper;

/**
 * Kurzfassung eines DMS-Dokuments auf Klick (Feature 025, MVP-2076). Sie
 * gehört zur Dokumentversion und zur Anweisungsfassung, mit der sie entstand;
 * ändert sich eine von beiden, ist sie veraltet, bleibt aber mit Hinweis
 * sichtbar, bis jemand sie neu erzeugt.
 *
 * Vertrauliche Dokumente und Personalakten gehen nie an die KI — wie
 * vertrauliche Notizen. Den Text liefert der gemeinsame Extractor.
 */
final class DocumentSummaryService {
    public const string CAPABILITY = 'dms.document_summary';

    public const string STALE_VERSION = 'version';

    public const string STALE_INSTRUCTION = 'instruction';

    public const int MAX_TEXT_CHARACTERS = 12000;

    /** @var list<string> Feste Regeln, auch mit Anweisung der Organisation */
    private const array RULES = [
        'Fasse EIN Dokument zusammen, nicht mehrere Notizen; der Eintrag ist der Text des Dokuments.',
        'Nenne Art des Dokuments, Beteiligte in ihrer Rolle, Beträge, Daten und Fristen nur, wenn sie im Text stehen.',
        'Bewerte nichts und gib keinen Rat.',
    ];

    /** @var list<string> Eingebauter Stil; eine freigegebene Anweisung tritt an seine Stelle. */
    private const array STYLE = [
        'Höchstens fünf kurze, sachliche Sätze.',
    ];

    public function __construct(
        private readonly AiInvocationService $invocation,
        private readonly AiMemoryService $memory,
        private readonly CustomerNameMasker $masker,
        private readonly DocumentTextExtractor $textExtractor,
        private readonly AiInstructionLibrary $instructions,
    ) {}

    /**
     * Erzeugt die Kurzfassung der aktuellen Version neu und ersetzt die bisherige.
     *
     * @param  string|null  $instruction  gewählte Anweisung (Sqid); nur freigegebene
     *
     * @throws AiException
     */
    public function summarize(Document $document, User $user, ?string $instruction = null, ?int $connectionId = null): DocumentSummary {
        if ($document->isExcludedFromAi()) {
            throw new AiException((string) __('ai.error.document_confidential'));
        }
        $version = $document->currentVersion;
        if ($version === null) {
            throw new AiException((string) __(DocumentTextFailure::VersionMissing->aiMessageKey()));
        }
        $organization = Organization::query()->withoutGlobalScopes()->findOrFail($document->organization_id);
        $approved = $this->instructions->resolve($organization, AiInstructionCapability::Summary, $instruction);

        try {
            $text = $this->textExtractor->extract($version);
        } catch (DocumentTextUnavailableException $e) {
            throw new AiException((string) __($e->reason->aiMessageKey()), 0, $e);
        }
        $text = trim(StringHelper::truncate(trim($text), self::MAX_TEXT_CHARACTERS, ''));
        if ($text === '') {
            throw new AiException((string) __(DocumentTextFailure::Empty->aiMessageKey()));
        }

        $request = new SummarizeRequest(
            items: [$this->masker->mask($organization, $text)],
            language: app()->getLocale(),
            styleRules: array_merge(self::RULES, $approved === null ? self::STYLE : [], $this->memory->styleRulesFor($organization, self::CAPABILITY)),
            glossary: $this->memory->glossaryFor($organization, self::CAPABILITY),
            instruction: $approved,
        );

        // Dokument eines Kunden: die Weiche nach Inhalt hebt nach Einstellung an (MVP-2058).
        $declared = $document->customerId() !== null ? [AiContentFinding::CustomerDocument] : [];
        $invocation = $this->invocation->invoke($organization, self::CAPABILITY, $request, $connectionId, $declared);
        $result = $invocation->result;
        $summary = $result instanceof AiTextResult ? trim($result->text) : '';
        if ($summary === '') {
            throw new AiException((string) __('ai_instructions.summary.error.failed'));
        }

        return DocumentSummary::query()->updateOrCreate(
            ['document_id' => $document->id],
            [
                'organization_id' => $document->organization_id,
                'document_version_id' => $version->id,
                'ai_instruction_version_id' => $invocation->instructionVersionId,
                'summary' => $summary,
                'provider' => $invocation->provider->value,
                'created_by' => $user->id,
            ],
        );
    }

    /**
     * Gründe, aus denen die Kurzfassung nicht mehr zum Dokument passt: neue
     * Version, ihre Anweisungsfassung ist nicht mehr freigegeben, oder sie
     * entstand mit der eingebauten Anweisung und inzwischen gibt es eine
     * freigegebene Standardanweisung.
     *
     * @return list<string>
     */
    public function staleReasons(DocumentSummary $summary, Document $document): array {
        $reasons = [];
        if ((int) $summary->document_version_id !== (int) $document->current_version_id) {
            $reasons[] = self::STALE_VERSION;
        }
        if ($summary->ai_instruction_version_id !== null) {
            if ($summary->instructionVersion?->status !== AiInstructionStatus::Approved) {
                $reasons[] = self::STALE_INSTRUCTION;
            }
        } else {
            $organization = Organization::query()->withoutGlobalScopes()->find($document->organization_id);
            if ($organization !== null && $this->instructions->defaultVersionId($organization, AiInstructionCapability::Summary) !== null) {
                $reasons[] = self::STALE_INSTRUCTION;
            }
        }

        return $reasons;
    }
}
