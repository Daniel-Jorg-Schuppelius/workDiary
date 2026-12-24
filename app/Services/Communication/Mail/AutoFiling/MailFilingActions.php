<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingActions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Mail\AutoFiling;

use App\Enums\Communication\MailFilingStatus;
use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus};
use App\Enums\Integration\IntegrationInboxStatus;
use App\Exceptions\MailFilingException;
use App\Models\Communication\{CommunicationNote, MailFiling, MailFilingEvent};
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\Document\{Document, DocumentVersion};
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Mail\{EmailConnection, MailSenderRule};
use App\Models\Platform\User;
use App\Models\Scopes\OrganizationScope;
use App\Services\Communication\CommunicationNoteService;
use App\Services\Communication\Mail\MailToCommunicationNote;
use App\Services\Diary\Documents\OrderDocumentChecklist;
use App\Services\Diary\Parking\OrderParking;
use App\Services\Document\DocumentService;
use App\Services\Document\Mail\MailAttachmentsToDms;
use App\Services\Mail\Contracts\RelocatesMailboxMessages;
use App\Services\Mail\Dto\MailboxLocation;
use App\Services\Mail\{MailIntakeService, MailboxGateway};
use Carbon\CarbonInterface;
use CommonToolkit\Helper\Data\EmailHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * „Gesehen“ und „Zurücknehmen“ einer automatischen Ablage (Feature 215,
 * MVP-2061). Zurücknehmen stellt den Stand davor her: Positionen wieder offen,
 * eine dadurch verkürzte Wiedervorlage wie zuvor, Dokumente und Notiz gelöscht
 * (weich, mit Audit), der Inbox-Fall wieder offen und die Mail auf dem Server
 * zurück im Eingang. Was jemand seither ergänzt hat, bleibt (MVP-2107). Eine
 * Korrektur bucht die Mail von Hand beim richtigen Kunden und merkt sich auf
 * Wunsch den Absender für diesen Kunden.
 */
final class MailFilingActions {
    public function __construct(
        private readonly OrderDocumentChecklist $checklist,
        private readonly DocumentService $documents,
        private readonly CommunicationNoteService $notes,
        private readonly MailToCommunicationNote $booking,
        private readonly OrderParking $parking,
        private readonly MailboxGateway $mailbox,
    ) {}

    public function acknowledge(MailFiling $filing, User $actor): MailFiling {
        return DB::transaction(function () use ($filing, $actor): MailFiling {
            $locked = $this->lockAndRefresh($filing);
            if (! $locked->status->canTransitionTo(MailFilingStatus::Acknowledged)) {
                throw MailFilingException::notAcknowledgeable();
            }
            $locked->forceFill(['status' => MailFilingStatus::Acknowledged, 'acknowledged_at' => now()])->save();
            $locked->record(MailFilingEvent::ACKNOWLEDGED, [], $actor);

            return $locked;
        });
    }

    /** Den Kunden der Korrektur prüft der Aufrufer (Organisation und Leserecht). */
    public function undo(MailFiling $filing, User $actor, ?Customer $correctCustomer = null, bool $rememberSender = false): MailFiling {
        return DB::transaction(function () use ($filing, $actor, $correctCustomer, $rememberSender): MailFiling {
            $locked = $this->lockAndRefresh($filing);
            if (! $locked->canBeUndone()) {
                throw MailFilingException::notUndoable();
            }
            $organizationId = (int) $locked->organization_id;
            $kept = $this->supplemented($locked);
            $keptDocuments = array_map(static fn (Document $document): int => (int) $document->id, $kept['documents']);
            $documentIds = array_values(array_diff(array_map('intval', (array) ($locked->document_ids ?? [])), $keptDocuments));

            $reopened = $this->reopenPositions($locked, $documentIds, $actor);
            $restored = $this->restoreParking($locked, $reopened, $actor);
            $documents = $this->deleteDocuments($organizationId, $documentIds, $actor);
            if ($kept['note'] === null) {
                $this->deleteNote($locked, $actor);
            }
            $item = $this->reopenCase($locked);

            $locked->forceFill(['status' => MailFilingStatus::Undone, 'undone_at' => now()])->save();
            $locked->record(MailFilingEvent::UNDONE, [
                'note_id' => $locked->communication_note_id,
                'documents' => $documents,
                'positions' => count($reopened),
                'customer_id' => $correctCustomer?->id,
                'kept_note' => $kept['note'] !== null,
                'kept_documents' => $keptDocuments,
                'park_restored' => $restored,
            ], $actor);

            if ($correctCustomer !== null && $item instanceof IntegrationInboxItem) {
                $this->booking->bookAsCommunicationNote($item, $correctCustomer, $actor);
                if ($rememberSender) {
                    $this->rememberSender($locked, $item, $correctCustomer, $actor);
                }
            }
            // Phase 209 (MVP-2110): der Server erst nach dem Commit — kein Netzaufruf unter der Sperre.
            if ($locked->remote_folder !== null) {
                DB::afterCommit(fn () => $this->moveBack($locked, $item));
            }

            return $locked;
        });
    }

    /**
     * Phase 209 (MVP-2107): Was seit der Ablage ergänzt wurde und beim
     * Zurücknehmen stehen bleibt — die Notiz, wenn sie Anhänge trägt (die
     * Ablage bucht sie ohne) oder später geändert wurde, und Dokumente mit
     * einer späteren Fassung. Der Rücknahme-Dialog nennt beides.
     *
     * @return array{note: ?CommunicationNote, documents: list<Document>}
     */
    public function supplemented(MailFiling $filing): array {
        $note = $this->note($filing);
        $keepNote = $note !== null && ($this->changedAfter($note->updated_at, $filing->filed_at) || $note->attachments()->withoutGlobalScopes()->exists());

        $ids = array_map('intval', (array) ($filing->document_ids ?? []));
        $revised = $ids === [] ? [] : DocumentVersion::query()->withoutGlobalScopes()
            ->whereIn('document_id', $ids)
            ->where(static fn ($query) => $query->where('version_no', '>', 1)->orWhere('created_at', '>', $filing->filed_at))
            ->distinct()
            ->pluck('document_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $documents = $revised === [] ? [] : Document::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $filing->organization_id)
            ->whereKey($revised)
            ->orderBy('id')
            ->get()
            ->all();

        return ['note' => $keepNote ? $note : null, 'documents' => array_values($documents)];
    }

    private function lockAndRefresh(MailFiling $filing): MailFiling {
        return MailFiling::query()->withoutGlobalScope(OrganizationScope::class)->lockForUpdate()->findOrFail($filing->id);
    }

    private function changedAfter(?CarbonInterface $changed, ?CarbonInterface $filed): bool {
        return $changed !== null && $filed !== null && $changed->greaterThan($filed);
    }

    /**
     * Nur Positionen, die noch auf dem Mail-Eingang dieser Ablage stehen und
     * deren Dokument entfällt; was jemand seither von Hand geändert hat, bleibt.
     *
     * @param  list<int>  $documentIds
     * @return list<OrderDocumentRequest>
     */
    private function reopenPositions(MailFiling $filing, array $documentIds, User $actor): array {
        $positions = OrderDocumentRequest::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $filing->organization_id)
            ->whereKey(array_map('intval', (array) ($filing->position_ids ?? [])))
            ->get();
        $reopened = [];
        foreach ($positions as $position) {
            if ($position->status === DocumentRequestStatus::Received && $position->received_via === DocumentReceiptSource::Mail
                && in_array((int) $position->document_id, $documentIds, true)) {
                $reopened[] = $this->checklist->reopen($position, $actor);
            }
        }

        return $reopened;
    }

    /**
     * Phase 209 (MVP-2107): Hat der Eingang einer dieser Positionen die
     * Wiedervorlage fällig gemacht, gilt wieder das Datum davor.
     *
     * @param  list<OrderDocumentRequest>  $positions
     */
    private function restoreParking(MailFiling $filing, array $positions, User $actor): bool {
        $order = $positions === [] ? null : DiaryEntry::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $filing->organization_id)
            ->find($filing->diary_entry_id);
        if (! $order instanceof DiaryEntry) {
            return false;
        }
        foreach ($positions as $position) {
            if ($this->parking->restoreReleased($order, $position, $actor, ['mail_filing_id' => $filing->id])) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<int>  $documentIds */
    private function deleteDocuments(int $organizationId, array $documentIds, User $actor): int {
        if ($documentIds === []) {
            return 0;
        }
        $documents = Document::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organizationId)
            ->whereKey($documentIds)
            ->get();
        foreach ($documents as $document) {
            ExternalReference::query()->forPlugin($organizationId, MailIntakeService::PLUGIN_ID, MailAttachmentsToDms::DMS_EXTERNAL_TYPE)
                ->forReferenceable($document)
                ->delete();
            try {
                $this->documents->delete($document, $actor);
            } catch (ValidationException) {
                throw MailFilingException::documentInUse($document->title);
            }
        }

        return $documents->count();
    }

    private function note(MailFiling $filing): ?CommunicationNote {
        $note = $filing->communication_note_id === null ? null : CommunicationNote::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $filing->organization_id)
            ->find($filing->communication_note_id);

        return $note instanceof CommunicationNote ? $note : null;
    }

    private function deleteNote(MailFiling $filing, User $actor): void {
        $note = $this->note($filing);
        if ($note === null) {
            return;
        }
        ExternalReference::query()->forPlugin((int) $filing->organization_id, MailIntakeService::PLUGIN_ID, MailIntakeService::EXTERNAL_TYPE)
            ->forReferenceable($note)
            ->delete();
        $this->notes->delete($note, $actor, (string) __('mail_filing.undo.note_reason'));
    }

    private function reopenCase(MailFiling $filing): ?IntegrationInboxItem {
        $item = $filing->integration_inbox_item_id === null ? null : IntegrationInboxItem::query()->withoutGlobalScopes()
            ->where('organization_id', $filing->organization_id)
            ->lockForUpdate()
            ->find($filing->integration_inbox_item_id);
        if (! $item instanceof IntegrationInboxItem || $item->status === IntegrationInboxStatus::Open) {
            return $item;
        }
        if (! $item->status->canTransitionTo(IntegrationInboxStatus::Open)) {
            throw MailFilingException::caseNotReopenable();
        }
        $item->forceFill([
            'status' => IntegrationInboxStatus::Open,
            'resolved_to_type' => null,
            'resolved_to_id' => null,
            'resolved_by' => null,
            'resolved_at' => null,
        ])->save();

        return $item;
    }

    /**
     * Phase 209 (MVP-2110): Die Mail aus dem Ordner der Person dorthin, wo der
     * Eingang sie sonst lässt — in den Verarbeitet-Ordner, ohne ihn in den
     * Eingangsordner. Scheitert das, bleibt sie liegen; die Rücknahme gilt.
     */
    private function moveBack(MailFiling $filing, ?IntegrationInboxItem $item): void {
        $connection = $filing->email_connection_id === null ? null : EmailConnection::query()->withoutGlobalScopes()
            ->where('organization_id', $filing->organization_id)
            ->find($filing->email_connection_id);
        $gateway = $this->mailbox;
        $messageId = (string) $item?->external_id;
        if (! $connection instanceof EmailConnection || ! $connection->isActive() || ! $gateway instanceof RelocatesMailboxMessages || $messageId === '') {
            return;
        }
        $from = (string) $filing->remote_folder;
        $target = trim((string) $connection->processed_folder) !== '' ? trim((string) $connection->processed_folder) : (string) $connection->folder;

        try {
            $location = $gateway->relocate($connection, new MailboxLocation($from, $messageId, externalId: $filing->remote_message_id), $target);
        } catch (Throwable $e) {
            report($e);
            $location = null;
        }
        if ($location === null) {
            $filing->record(MailFilingEvent::MOVE_FAILED, ['folder' => $target, 'from' => $from]);

            return;
        }
        $filing->forceFill(['remote_folder' => null, 'remote_message_id' => null])->save();
        $filing->record(MailFilingEvent::MOVED_BACK, ['folder' => $location->folder, 'from' => $from]);
    }

    private function rememberSender(MailFiling $filing, IntegrationInboxItem $item, Customer $customer, User $actor): void {
        $sender = EmailHelper::normalize((string) (((array) ($item->remote_snapshot ?? []))['from']['email'] ?? ''));
        if ($sender === '') {
            return;
        }
        $rule = MailSenderRule::query()->withoutGlobalScope(OrganizationScope::class)->updateOrCreate(
            ['organization_id' => $filing->organization_id, 'sender_email' => $sender],
            ['customer_id' => $customer->id, 'created_by' => $actor->id],
        );
        $filing->record(MailFilingEvent::RULE_SAVED, ['rule_id' => $rule->id, 'customer_id' => $customer->id], $actor);
    }
}
