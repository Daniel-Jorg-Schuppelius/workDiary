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
use App\Models\Diary\OrderDocumentRequest;
use App\Models\Document\Document;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Mail\MailSenderRule;
use App\Models\Platform\User;
use App\Models\Scopes\OrganizationScope;
use App\Services\Communication\CommunicationNoteService;
use App\Services\Communication\Mail\MailToCommunicationNote;
use App\Services\Diary\Documents\OrderDocumentChecklist;
use App\Services\Document\DocumentService;
use App\Services\Document\Mail\MailAttachmentsToDms;
use App\Services\Mail\MailIntakeService;
use CommonToolkit\Helper\Data\EmailHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * „Gesehen“ und „Zurücknehmen“ einer automatischen Ablage (Feature 215,
 * MVP-2061). Zurücknehmen stellt den Stand davor her: Positionen wieder offen,
 * Dokumente und Notiz gelöscht (weich, mit Audit), der Inbox-Fall wieder offen.
 * Eine Korrektur bucht die Mail von Hand beim richtigen Kunden und merkt sich
 * auf Wunsch den Absender für diesen Kunden.
 */
final class MailFilingActions {
    public function __construct(
        private readonly OrderDocumentChecklist $checklist,
        private readonly DocumentService $documents,
        private readonly CommunicationNoteService $notes,
        private readonly MailToCommunicationNote $booking,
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
            $documentIds = array_map('intval', (array) ($locked->document_ids ?? []));

            $positions = $this->reopenPositions($locked, $documentIds, $actor);
            $documents = $this->deleteDocuments($organizationId, $documentIds, $actor);
            $this->deleteNote($locked, $actor);
            $item = $this->reopenCase($locked);

            $locked->forceFill(['status' => MailFilingStatus::Undone, 'undone_at' => now()])->save();
            $locked->record(MailFilingEvent::UNDONE, [
                'note_id' => $locked->communication_note_id,
                'documents' => $documents,
                'positions' => $positions,
                'customer_id' => $correctCustomer?->id,
            ], $actor);

            if ($correctCustomer !== null && $item instanceof IntegrationInboxItem) {
                $this->booking->bookAsCommunicationNote($item, $correctCustomer, $actor);
                if ($rememberSender) {
                    $this->rememberSender($locked, $item, $correctCustomer, $actor);
                }
            }

            return $locked;
        });
    }

    private function lockAndRefresh(MailFiling $filing): MailFiling {
        return MailFiling::query()->withoutGlobalScope(OrganizationScope::class)->lockForUpdate()->findOrFail($filing->id);
    }

    /**
     * Nur Positionen, die noch auf dem Mail-Eingang dieser Ablage stehen; was
     * jemand seither von Hand geändert hat, bleibt.
     *
     * @param  list<int>  $documentIds
     */
    private function reopenPositions(MailFiling $filing, array $documentIds, User $actor): int {
        $positions = OrderDocumentRequest::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $filing->organization_id)
            ->whereKey(array_map('intval', (array) ($filing->position_ids ?? [])))
            ->get();
        $reopened = 0;
        foreach ($positions as $position) {
            if ($position->status === DocumentRequestStatus::Received && $position->received_via === DocumentReceiptSource::Mail
                && in_array((int) $position->document_id, $documentIds, true)) {
                $this->checklist->reopen($position, $actor);
                $reopened++;
            }
        }

        return $reopened;
    }

    /** @param  list<int>  $documentIds */
    private function deleteDocuments(int $organizationId, array $documentIds, User $actor): int {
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

    private function deleteNote(MailFiling $filing, User $actor): void {
        $note = $filing->communication_note_id === null ? null : CommunicationNote::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $filing->organization_id)
            ->find($filing->communication_note_id);
        if (! $note instanceof CommunicationNote) {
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
