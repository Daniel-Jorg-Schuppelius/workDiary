<?php
/*
 * Created on   : Sun Jul 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailIntakeService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\Mail\MailTrustReason;
use App\Models\Customer\Customer;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Mail\{EmailConnection, MailSenderRule};
use App\Models\Platform\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Models\ServiceTicket\ServiceQueue;
use App\Modules\ModuleRegistry;
use App\Services\Integration\Match\{EntityMatcher, MatchStrategy};
use App\Services\Integration\Profiles\CustomerMatchProfile;
use App\Services\Licensing\ModuleExtensions;
use App\Services\Mail\Contracts\{MailIntakeAnnotator, MailIntakeFiler, MailIntakeHandler, SentMailFiler};
use App\Services\Mail\Trust\{MailFileVerdicts, MailTrustInspector};
use CommonToolkit\Helper\Data\EmailHelper;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Nimmt eine geparste Eingangsnachricht in die Integrations-Inbox auf
 * (Feature 056, MVP-117) — Inbox-First, nie blind anlegen: Dublettenschutz über
 * die Message-ID (Unique-Index org+plugin+dedupe_key), Kunden-Zuordnung nur als
 * Vorschlag ({@see EntityMatcher}/{@see CustomerMatchProfile}; Treffer →
 * ambiguous, sonst unmatched), Herkunftsnachweis im `remote_snapshot` (DoD 056).
 * Sichere Treffer legt danach ein {@see MailIntakeFiler} auf dem Weg von Hand
 * ab, wenn die Organisation es eingeschaltet hat (Feature 215).
 */
class MailIntakeService {
    public const string PLUGIN_ID = 'email';

    public const string EXTERNAL_TYPE = 'message';

    public function __construct(
        private readonly EntityMatcher $matcher,
        private readonly CustomerMatchProfile $profile,
        private readonly MailReferenceMatcher $references,
        private readonly MailAttachmentStore $attachments,
    ) {}

    /**
     * @return 'created'|'skipped'|'ticket_message'|'einvoice'|'b2b_order'|'callreport'|'invoice_inquiry'
     */
    public function intake(Organization $organization, EmailConnection $connection, ParsedMessage $message): string {
        // Phase 206: Echtheitsprüfung (Feature 214, MVP-2059) — einmal vor den Handlern. Bei
        // Zweifel am Absender übernimmt kein Handler die Mail (Ticket-Antwort, E-Rechnung,
        // Bestellung); sie wird ein Inbox-Fall mit Urteil und gesperrten Anhängen.
        if ($message->trust === null) {
            $message = app(MailTrustInspector::class)->inspected($organization, $connection, $message);
        }
        $handlers = $message->trust === null || MailTrustReason::blocksHandlers($message->trust->reasons) ? [] : $this->handlers();
        foreach ($handlers as $handler) {
            $result = $handler->handle($organization, $connection, $message);
            if ($result !== null) {
                return $result;
            }
        }

        // Queue-Postfach ohne Ticket-Treffer: Inbox-Eintrag trägt die Queue
        // für die spätere Ticket-Anlage.
        $queue = ServiceQueue::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $connection->organization_id)
            ->where('email_connection_id', $connection->id)
            ->first();

        $item = IntegrationInboxItem::query()->withoutGlobalScopes()->firstOrNew([
            'organization_id' => $connection->organization_id,
            'plugin_id' => self::PLUGIN_ID,
            'dedupe_key' => 'message:' . $message->messageId,
        ]);
        if ($item->exists) {
            return 'skipped'; // bereits gesehen (Message-ID)
        }

        $candidates = $this->customerCandidates($organization, $message->fromEmail, $message->fromName, $message->subject . "\n" . $message->body);

        $best = $candidates[0]['model'] ?? null;

        // Herkunftsnachweis + beim Intake persistierte Anhänge (Whitelist/Größe;
        // abgelehnte mit Grund). Nie Auto-Übernahme — erst bei der Auflösung.
        $snapshot = $message->snapshot($connection);
        if ($queue !== null) {
            $snapshot['service_queue_id'] = $queue->id;
            $snapshot['auto_submitted'] = $message->isAutoSubmitted; // Loop-Schutz: nie Auto-Antwort
            $snapshot['mail_message_id'] = $message->messageId;
        }
        $attachments = $this->attachments->persistFromMessage($organization, $message);
        if ($attachments !== []) {
            $snapshot['attachments'] = $attachments;
        }
        // Rechnungspostfach ohne Rechnungsanhang (MVP-1107), z. B. nur ein Download-Link.
        if ($connection->einvoice_intake) {
            $snapshot['invoice_mailbox'] = true;
        }
        // Markierungen der Fachmodule für die Klärung von Hand (MVP-1200), z. B.
        // erkannte Rechnungsnummern; Basisfelder gewinnen bei gleichem Schlüssel.
        foreach ($this->annotators() as $annotator) {
            $snapshot += $annotator->annotate($organization, $connection, $message);
        }

        $item->fill([
            'source' => 'imap',
            'target_type' => (new Customer())->getMorphClass(),
            'external_type' => self::EXTERNAL_TYPE,
            'external_id' => $message->messageId,
            'case_type' => $candidates !== [] ? IntegrationInboxItem::CASE_AMBIGUOUS : IntegrationInboxItem::CASE_UNMATCHED,
            'status' => IntegrationInboxStatus::Open,
            'referenceable_type' => $best instanceof Model ? $best->getMorphClass() : null,
            'referenceable_id' => $best instanceof Model ? $best->getKey() : null,
            'candidate_ids' => IntegrationInboxItem::candidatePayload($candidates),
            'remote_snapshot' => $snapshot,
            'display_title' => $message->subject !== '' ? $message->subject : __('mail.inbox.no_subject'),
            'display_subtitle' => $connection->einvoice_intake ? __('mail.inbox.invoice_mailbox', ['from' => $message->fromEmail]) : $message->fromEmail,
            'occurred_at' => $message->receivedAt,
        ])->save();
        // Phase 209: A — Urteile je Datei (MVP-2100) kennen jetzt ihren Fall.
        if ($message->trust !== null) {
            app(MailFileVerdicts::class)->linkItem($item, $message->attachments);
        }

        // Phase 206: Mail-Ablage (Feature 215, MVP-2061) — nach Handlern und Annotatoren; ein
        // Fehler lässt den Fall offen, hält aber den Abruf nicht an.
        foreach (app(ModuleExtensions::class)->activeFor(MailIntakeFiler::class, $organization) as $filer) {
            try {
                app($filer)->file($organization, $connection, $message, $item);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return 'created';
    }

    /**
     * Phase 209: B — eine Mail aus dem Gesendet-Ordner (MVP-2109). Kein
     * Inbox-Fall, keine Echtheitsprüfung, keine Handler: nur ein
     * {@see SentMailFiler} legt sie ab. Ein Fehler hält den Abruf nicht an.
     */
    public function intakeSent(Organization $organization, EmailConnection $connection, ParsedMessage $message): bool {
        foreach (app(ModuleExtensions::class)->activeFor(SentMailFiler::class, $organization) as $filer) {
            try {
                if (app($filer)->fileSent($organization, $connection, $message)) {
                    return true;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return false;
    }

    /**
     * Kunden-Kandidaten einer Mail: Absender über Regel und Kundenprofil, dazu
     * Referenznummern und Auftragskennungen aus Betreff und Text (erhöhen nur
     * die Konfidenz). Auch die Übernahme aus dem Mailclient schlägt so vor (MVP-2044).
     *
     * @return list<array{model: Model, confidence: string, reasons: list<string>}>
     */
    public function customerCandidates(Organization $organization, string $fromEmail, string $fromName, string $text): array {
        return $this->mergeCandidates(
            [...$this->senderRuleCandidates($organization, $fromEmail), ...$this->matcher->match($organization, $this->profile, ['email' => $fromEmail, 'name' => $fromName])->candidates()],
            $this->references->customerCandidates($organization, $text),
        );
    }

    /**
     * Phase 206: Mail-Ablage (Feature 215, MVP-2061) — gemerkte Korrektur
     * Absender → Kunde aus dem Zurücknehmen einer Ablage.
     *
     * @return list<array{model: Model, confidence: string, reasons: list<string>}>
     */
    private function senderRuleCandidates(Organization $organization, string $fromEmail): array {
        $sender = EmailHelper::normalize($fromEmail);
        if ($sender === '') {
            return [];
        }
        $rule = MailSenderRule::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organization->id)
            ->where('sender_email', $sender)
            ->with(['customer' => static fn ($query) => $query->withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organization->id)])
            ->first();

        return $rule?->customer instanceof Customer
            ? [['model' => $rule->customer, 'confidence' => MatchStrategy::EXACT, 'reasons' => [MailSenderRule::REASON]]]
            : [];
    }

    /** @return list<MailIntakeAnnotator> */
    private function annotators(): array {
        return array_map(static fn (string $class): MailIntakeAnnotator => app($class), app(ModuleRegistry::class)->extensions(MailIntakeAnnotator::class));
    }

    /** @return list<MailIntakeHandler> nach Priorität */
    private function handlers(): array {
        $handlers = array_map(static fn (string $class): MailIntakeHandler => app($class), app(ModuleRegistry::class)->extensions(MailIntakeHandler::class));
        usort($handlers, static fn (MailIntakeHandler $a, MailIntakeHandler $b): int => $a->priority() <=> $b->priority());

        return $handlers;
    }

    /**
     * Führt Sender- und Referenz-Kandidaten zusammen: je Modell einmal, Gründe
     * vereint, höchste Konfidenz gewinnt; anschließend nach Konfidenz absteigend
     * (der stärkste Treffer ist der Default-Vorschlag, bleibt aber ein Vorschlag).
     *
     * @param  list<array{model: Model, confidence: string, reasons: list<string>}>  $base
     * @param  list<array{model: Model, confidence: string, reasons: list<string>}>  $extra
     * @return list<array{model: Model, confidence: string, reasons: list<string>}>
     */
    private function mergeCandidates(array $base, array $extra): array {
        $rank = [MatchStrategy::FUZZY => 1, MatchStrategy::LIKELY => 2, MatchStrategy::EXACT => 3];

        /** @var array<int|string, array{model: Model, confidence: string, reasons: list<string>}> $byId */
        $byId = [];
        foreach ([...$base, ...$extra] as $candidate) {
            $id = $candidate['model']->getKey();
            if (! isset($byId[$id])) {
                $byId[$id] = $candidate;

                continue;
            }
            $existing = $byId[$id];
            $existing['reasons'] = array_values(array_unique([...$existing['reasons'], ...$candidate['reasons']]));
            if (($rank[$candidate['confidence']] ?? 0) > ($rank[$existing['confidence']] ?? 0)) {
                $existing['confidence'] = $candidate['confidence'];
            }
            $byId[$id] = $existing;
        }

        $merged = array_values($byId);
        usort($merged, static fn (array $a, array $b): int => ($rank[$b['confidence']] ?? 0) <=> ($rank[$a['confidence']] ?? 0));

        return $merged;
    }
}
