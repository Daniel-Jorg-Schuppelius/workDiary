<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAutoFiler.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Mail\AutoFiling;

use App\Enums\Communication\{MailFilingReason, MailFilingStatus};
use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus};
use App\Enums\Mail\MailAutoFilingMode;
use App\Models\Communication\{MailFiling, MailFilingEvent};
use App\Models\Customer\{Customer, CustomerDeadlineProfile};
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\Document\Document;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Mail\{EmailConnection, MailSenderRule};
use App\Models\Platform\{Organization, User};
use App\Models\Scopes\OrganizationScope;
use App\Services\Communication\Mail\MailToCommunicationNote;
use App\Services\Diary\Documents\OrderDocumentChecklist;
use App\Services\Document\Mail\MailAttachmentsToDms;
use App\Services\Mail\Contracts\{MailIntakeFiler, RelocatesMailboxMessages};
use App\Services\Mail\Dto\{MailToneVerdict, MailTrustVerdict, MailboxLocation};
use App\Services\Mail\{MailReferenceMatcher, MailboxGateway, OrderMailTag, ParsedMessage};
use App\Settings\SettingsRegistry;
use App\Support\Tz;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Automatische Ablage im Mail-Eingang (Feature 215, MVP-2061). Legt nur sichere
 * Treffer ab: gültige Kennung im Betreff oder genau ein Kunde über den Absender
 * mit genau einem passenden offenen Auftrag. Nie ohne grünes Echtheitsurteil,
 * nie bei automatisch erzeugten Mails, nie aus Rechnungs-, Gesprächs- oder
 * Ticketpostfächern. Abgelegt wird auf dem Weg von Hand: Notiz am Auftrag,
 * freie Anhänge ins DMS, passende Positionen als eingegangen. Auf Wunsch
 * verschiebt er die Mail danach in den Ordner der zuständigen Person (MVP-2110).
 */
final class MailAutoFiler implements MailIntakeFiler {
    public const string SETTING_MODE = 'mail.auto_filing';

    public const string SETTING_THRESHOLD = 'mail.auto_filing_threshold';

    public const int SCORE_ORDER_TAG = 100;

    /** Genau ein offener Auftrag des Absender-Kunden. */
    public const int SCORE_SENDER_SINGLE_ORDER = 90;

    /** Mehrere offene Aufträge, aber genau einer wartet auf Unterlagen. */
    public const int SCORE_SENDER_WAITING_ORDER = 85;

    /** Gründe eines Kandidaten, die den Absender selbst belegen. */
    private const array SENDER_REASONS = ['email', MailSenderRule::REASON];

    /** Kürzere Positionstitel passen zu zufällig auf Dateinamen. */
    private const int MIN_TITLE_LENGTH = 4;

    public function __construct(
        private readonly SettingsRegistry $settings,
        private readonly MailReferenceMatcher $references,
        private readonly MailToCommunicationNote $notes,
        private readonly MailAttachmentsToDms $dms,
        private readonly OrderDocumentChecklist $checklist,
        private readonly MailboxGateway $mailbox,
    ) {}

    /** Stufe für ein Postfach; ohne Postfach die der Organisation. */
    public function mode(Organization $organization, ?EmailConnection $connection = null): MailAutoFilingMode {
        $value = $this->settings->effective(self::SETTING_MODE, $organization)->value;
        $mode = MailAutoFilingMode::tryFrom(is_string($value) ? $value : '') ?? MailAutoFilingMode::Off;

        return $connection === null ? $mode : MailAutoFilingMode::effective($mode, $connection->auto_filing);
    }

    public function threshold(Organization $organization): int {
        $value = (int) $this->settings->effective(self::SETTING_THRESHOLD, $organization)->value;

        return max(self::SCORE_SENDER_WAITING_ORDER, min(self::SCORE_ORDER_TAG, $value));
    }

    public function file(Organization $organization, EmailConnection $connection, ParsedMessage $message, IntegrationInboxItem $item): void {
        $mode = $this->mode($organization, $connection);
        if ($mode === MailAutoFilingMode::Off || ! $item->isOpen()) {
            return;
        }
        $decision = $this->decide($organization, $connection, $message, $item);
        if ($decision === null) {
            return;
        }

        $mode === MailAutoFilingMode::DryRun
            ? $this->simulate($item, $connection, $decision)
            : $this->fileFor($item, $connection, $decision, $message);
    }

    /** Sicherer Treffer oder null; schreibt nichts. */
    public function decide(Organization $organization, EmailConnection $connection, ParsedMessage $message, IntegrationInboxItem $item): ?MailFilingDecision {
        $snapshot = (array) ($item->remote_snapshot ?? []);
        if ($connection->einvoice_intake || $connection->callreport_intake || isset($snapshot['service_queue_id'])
            || $message->isAutoSubmitted || ! MailTrustVerdict::allowsAutomation($snapshot)) {
            return null;
        }
        // Schon von Hand aus einem Postfach übernommen (MVP-2044): das Zurücknehmen löschte sonst fremde Notizen.
        if ($this->notes->notesForMail((int) $organization->id, (string) $item->external_id)->isNotEmpty()) {
            return null;
        }

        $senders = $this->senderCustomerIds($item);
        if (OrderMailTag::parse($message->subject) !== []) {
            // Eine unlesbare Kennung fällt nicht auf den Absender zurück.
            $order = $this->references->order($organization, $message->subject);
            if ($order === null || ! $this->isOpen($order)
                || ($senders !== [] && $order->customer_id !== null && ! in_array((int) $order->customer_id, $senders, true))) {
                return null;
            }
            $reason = MailFilingReason::OrderTag;
            $score = self::SCORE_ORDER_TAG;
        } else {
            $match = count($senders) === 1 ? $this->onlyOpenOrder($organization, $senders[0]) : null;
            if ($match === null) {
                return null;
            }
            [$order, $score] = $match;
            $reason = MailFilingReason::Sender;
        }
        if ($score < $this->threshold($organization)) {
            return null;
        }

        $recipient = $this->recipient($organization, $order);
        if ($recipient === null) {
            return null;
        }
        $customer = $order->customer_id === null ? null : Customer::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organization->id)
            ->find($order->customer_id);

        return new MailFilingDecision(
            order: $order,
            customer: $customer,
            recipientUserId: (int) $recipient->id,
            reason: $reason,
            score: $score,
            trust: MailTrustVerdict::fromSnapshot($snapshot)?->level,
            tone: MailToneVerdict::fromSnapshot($snapshot)?->level,
        );
    }

    private function simulate(IntegrationInboxItem $item, EmailConnection $connection, MailFilingDecision $decision): void {
        DB::transaction(function () use ($item, $connection, $decision): void {
            $filing = $this->newFiling($item, $connection, $decision, MailFilingStatus::Simulated);
            $filing->record(MailFilingEvent::SIMULATED, $this->journalPayload($decision));
        });
    }

    private function fileFor(IntegrationInboxItem $item, EmailConnection $connection, MailFilingDecision $decision, ParsedMessage $message): void {
        $actor = User::query()->find($decision->recipientUserId);
        if (! $actor instanceof User) {
            return;
        }

        DB::transaction(function () use ($item, $connection, $decision, $actor, $message): void {
            // Erneut kurz vor dem Buchen: eine inzwischen von Hand übernommene Notiz gäbe die Buchung zurück, das Zurücknehmen löschte sie.
            if ($this->notes->notesForMail((int) $item->organization_id, (string) $item->external_id)->isNotEmpty()) {
                return;
            }
            $note = $this->notes->bookAsCommunicationNote($item, $decision->order, $actor, attachFiles: false);
            // Gesperrte Anhänge (Feature 214) liefert der Speicher nicht mit.
            $documents = $this->dms->importAttachmentsToDms($item, $actor, $decision->order);
            $positions = $this->markPositions($decision, $documents, $actor);

            $filing = $this->newFiling($item, $connection, $decision, MailFilingStatus::Filed);
            $filing->forceFill([
                'communication_note_id' => $note->id,
                'document_ids' => array_map(static fn (Document $document): int => (int) $document->id, $documents),
                'position_ids' => $positions,
            ])->save();
            $filing->record(MailFilingEvent::FILED, $this->journalPayload($decision) + [
                'note_id' => $note->id,
                'documents' => count($documents),
                'positions' => count($positions),
            ]);
            // Phase 209: B — der Server erst nach dem Commit, kein Netzaufruf unter der Sperre.
            if ($connection->filingFolderFor($actor) !== null) {
                DB::afterCommit(fn () => $this->moveToPerson($filing, $connection, $message, $actor));
            }
        });
    }

    /**
     * Phase 209 (MVP-2110): Die Mail auf dem Server in den Ordner der
     * zuständigen Person. Scheitert das, bleibt sie im Eingang und der
     * Verlauf der Ablage nennt es.
     */
    private function moveToPerson(MailFiling $filing, EmailConnection $connection, ParsedMessage $message, User $person): void {
        $folder = $connection->filingFolderFor($person);
        $gateway = $this->mailbox;
        if ($folder === null || ! $gateway instanceof RelocatesMailboxMessages) {
            return;
        }
        $from = new MailboxLocation((string) $connection->folder, $message->messageId, $message->uid > 0 ? $message->uid : null, $message->externalId);
        try {
            $location = $gateway->relocate($connection, $from, $folder);
        } catch (Throwable $e) {
            report($e);
            $location = null;
        }
        if ($location === null) {
            $filing->record(MailFilingEvent::MOVE_FAILED, ['folder' => $folder]);

            return;
        }
        $filing->forceFill(['remote_folder' => $location->folder, 'remote_message_id' => $location->externalId])->save();
        $filing->record(MailFilingEvent::MOVED, ['folder' => $location->folder]);
    }

    private function newFiling(IntegrationInboxItem $item, EmailConnection $connection, MailFilingDecision $decision, MailFilingStatus $status): MailFiling {
        $subject = (string) (($item->remote_snapshot ?? [])['subject'] ?? $item->display_title ?? '');

        return MailFiling::query()->create([
            'organization_id' => $item->organization_id,
            'integration_inbox_item_id' => $item->id,
            'email_connection_id' => $connection->id,
            'customer_id' => $decision->customer?->id,
            'diary_entry_id' => $decision->order->id,
            'recipient_user_id' => $decision->recipientUserId,
            'status' => $status,
            'reason' => $decision->reason,
            'score' => $decision->score,
            'trust_level' => $decision->trust,
            'tone_level' => $decision->tone,
            'subject' => StringHelper::trimToNull(StringHelper::truncate($subject, MailToCommunicationNote::MAX_SUBJECT_CHARS, '…')),
            'filed_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function journalPayload(MailFilingDecision $decision): array {
        return [
            'customer_id' => $decision->customer?->id,
            'order_id' => $decision->order->id,
            'recipient_user_id' => $decision->recipientUserId,
            'reason' => $decision->reason->value,
            'score' => $decision->score,
            'trust' => $decision->trust?->value,
            'tone' => $decision->tone?->value,
        ];
    }

    /**
     * Kunden, die der Absender selbst belegt (Adresse oder gemerkte Regel);
     * eine Regel geht der Adresse vor.
     *
     * @return list<int>
     */
    private function senderCustomerIds(IntegrationInboxItem $item): array {
        $byRule = [];
        $byAddress = [];
        foreach ((array) ($item->candidate_ids ?? []) as $candidate) {
            $reasons = (array) ($candidate['reasons'] ?? []);
            $id = (int) $candidate['id'];
            if ($id <= 0 || array_intersect($reasons, self::SENDER_REASONS) === []) {
                continue;
            }
            if (in_array(MailSenderRule::REASON, $reasons, true)) {
                $byRule[$id] = $id;
            } else {
                $byAddress[$id] = $id;
            }
        }

        return array_values($byRule !== [] ? $byRule : $byAddress);
    }

    /** @return array{0: DiaryEntry, 1: int}|null */
    private function onlyOpenOrder(Organization $organization, int $customerId): ?array {
        $orders = DiaryEntry::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organization->id)
            ->where('customer_id', $customerId)
            ->where('is_archived', false)
            ->open()
            ->limit(50)
            ->get();
        if ($orders->count() === 1) {
            return [$orders->sole(), self::SCORE_SENDER_SINGLE_ORDER];
        }
        $waiting = $orders->filter(static fn (DiaryEntry $order): bool => $order->waiting_since !== null);

        return $waiting->count() === 1 ? [$waiting->sole(), self::SCORE_SENDER_WAITING_ORDER] : null;
    }

    private function isOpen(DiaryEntry $order): bool {
        return ! $order->is_archived && in_array($order->status->value, DiaryEntry::openStatusValues(), true);
    }

    /** Zuständige des Auftrags, sonst die heute gültige Kundenverantwortung; nur aktive Personen der Organisation. */
    public function recipient(Organization $organization, DiaryEntry $order): ?User {
        $ids = $order->assigned_user_id !== null ? [(int) $order->assigned_user_id] : [];
        if ($order->customer_id !== null) {
            $responsible = CustomerDeadlineProfile::query()->withoutGlobalScope(OrganizationScope::class)
                ->where('organization_id', $organization->id)
                ->where('customer_id', $order->customer_id)
                ->whereNotNull('responsible_user_id')
                ->validOn(Tz::today($organization))
                ->orderByDesc('valid_from')
                ->orderByDesc('id')
                ->pluck('responsible_user_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();
            $ids = [...$ids, ...$responsible];
        }
        if ($ids === []) {
            return null;
        }
        $active = User::query()->where('organization_id', $organization->id)->whereNull('deactivated_at')->whereKey($ids)->get()->keyBy('id');
        foreach ($ids as $id) {
            if ($active->has($id)) {
                return $active->get($id);
            }
        }

        return null;
    }

    /**
     * Offene Positionen, deren Titel eindeutig im Namen genau eines abgelegten
     * Dokuments steht; bei einer Antwort mit Kennung auf genau eine angeforderte
     * Position zählt auch das einzige Dokument.
     *
     * @param  list<Document>  $documents
     * @return list<int>
     */
    private function markPositions(MailFilingDecision $decision, array $documents, User $actor): array {
        if ($documents === []) {
            return [];
        }
        $positions = OrderDocumentRequest::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $decision->order->organization_id)
            ->where('diary_entry_id', $decision->order->id)
            ->whereIn('status', DocumentRequestStatus::openValues())
            ->get();
        if ($positions->isEmpty()) {
            return [];
        }

        $pairs = [];
        foreach ($documents as $document) {
            $name = ' ' . Str::slug($document->title, ' ') . ' ';
            $hits = $positions->filter(static function (OrderDocumentRequest $position) use ($name): bool {
                $title = Str::slug($position->title, ' ');

                return mb_strlen($title) >= self::MIN_TITLE_LENGTH && str_contains($name, ' ' . $title . ' ');
            });
            if ($hits->count() === 1) {
                $pairs[(int) $hits->sole()->id][] = $document;
            }
        }
        $pairs = array_filter($pairs, static fn (array $docs): bool => count($docs) === 1);

        $requested = $positions->filter(static fn (OrderDocumentRequest $position): bool => $position->status === DocumentRequestStatus::Requested);
        if ($pairs === [] && $decision->reason === MailFilingReason::OrderTag && count($documents) === 1 && $requested->count() === 1) {
            $pairs[(int) $requested->sole()->id] = $documents;
        }

        $marked = [];
        foreach ($pairs as $positionId => [$document]) {
            $position = $positions->firstWhere('id', $positionId);
            if ($position instanceof OrderDocumentRequest) {
                $this->checklist->markReceived($position, DocumentReceiptSource::Mail, $actor, $document);
                $marked[] = (int) $positionId;
            }
        }

        return $marked;
    }
}
