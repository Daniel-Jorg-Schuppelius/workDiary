<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentApprovals.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Documents;

use App\Enums\Communication\CommunicationDirection;
use App\Enums\Diary\{DocumentApprovalChannel, DocumentApprovalStatus};
use App\Enums\Document\DocumentStatus;
use App\Enums\Notification\NotificationEvent;
use App\Exceptions\{DocumentApprovalException, InvalidOrderTransitionException};
use App\Models\Communication\CommunicationNote;
use App\Models\Diary\{DiaryEntry, DocumentApprovalRequest};
use App\Models\Document\{Document, DocumentVersion};
use App\Models\Platform\User;
use App\Services\Customer\CustomerQueryService;
use App\Services\Diary\OrderService;
use App\Services\Notification\NotificationDispatcher;
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\StringHelper;
use CommonToolkit\Helper\FileSystem\File;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\ValidationException;

/**
 * Dokumente zur Kundenfreigabe (Feature 218, MVP-2073): genau eine Fassung
 * mit SHA-256, im Portal oder per Mail. Vor jeder Freigabe wird die Datei
 * erneut gehasht; eine neue Vorlage desselben Dokuments ersetzt die offene.
 */
final class DocumentApprovals {
    public const string EVENT_PRESENTED = 'order.approvalPresented';

    public const string EVENT_APPROVED = 'order.customerApproved';

    public const string EVENT_QUESTIONED = 'order.approvalQuestioned';

    public const string EVENT_WITHDRAWN = 'order.approvalWithdrawn';

    public const string EVENT_CHECKSUM_FAILED = 'order.approvalChecksumFailed';

    public const string EVENT_NOT_ADVANCED = 'order.approvalNotAdvanced';

    /** Wörter, an denen eine Mailantwort nach Freigabe aussieht — nur ein Vorschlag. */
    private const string APPROVAL_WORDS = '/\b(freigabe|freigegeben|einverstanden|approved?|approval|aprobad[oa]|apruebo|approuv[ée]e?|j\'approuve|approvato|approvo|ok|okay)\b/iu';

    public function __construct(
        private readonly OrderService $orders,
        private readonly CustomerQueryService $queries,
        private readonly DocumentRequestMailer $mailer,
        private readonly NotificationDispatcher $notifications,
    ) {}

    /**
     * Dokumente am Auftrag, die sich vorlegen lassen: aktiv, mit Fassung,
     * weder vertraulich noch Personalakte.
     *
     * @return Collection<int, Document>
     */
    public function presentable(DiaryEntry $order): Collection {
        return Document::query()
            ->where('organization_id', $order->organization_id)
            ->ofCarrier($order)
            ->where('status', DocumentStatus::Active->value)
            ->where('confidential', false)
            ->whereNotNull('current_version_id')
            ->with('currentVersion')
            ->orderByDesc('updated_at')
            ->get()
            ->reject(static fn (Document $document): bool => $document->isPersonnelFile())
            ->values();
    }

    /**
     * Aktuelle Fassung vorlegen. Eine offene Vorlage desselben Dokuments am
     * Auftrag gilt danach als ersetzt; die Freigabe beginnt neu.
     *
     * @param array{to: string, subject: string, body: string}|null $mail Pflicht beim Weg Mail
     */
    public function present(DiaryEntry $order, Document $document, User $actor, DocumentApprovalChannel $channel, ?string $note = null, ?array $mail = null): DocumentApprovalRequest {
        if ($order->customer_id === null) {
            throw DocumentApprovalException::noCustomer();
        }
        $version = $this->presentableVersion($order, $document);
        $sha256 = $this->hashOf($version);

        $mailNote = null;
        if ($channel === DocumentApprovalChannel::Mail) {
            if ($mail === null) {
                throw DocumentApprovalException::notPresentable();
            }
            $mailNote = $this->mailer->sendForOrder($order, $actor, $mail['to'], $mail['subject'], $mail['body'], $version);
        }

        return DB::transaction(function () use ($order, $document, $version, $sha256, $actor, $channel, $note, $mailNote): DocumentApprovalRequest {
            /** @var DiaryEntry $locked */
            $locked = DiaryEntry::query()->lockForUpdate()->findOrFail($order->id);
            $pending = DocumentApprovalRequest::query()->withoutGlobalScopes()
                ->where('diary_entry_id', $locked->id)
                ->where('document_id', $document->id)
                ->whereIn('status', DocumentApprovalStatus::pendingValues())
                ->lockForUpdate()
                ->get();

            $request = DocumentApprovalRequest::query()->create([
                'organization_id' => $locked->organization_id,
                'diary_entry_id' => $locked->id,
                'customer_id' => $locked->customer_id,
                'document_id' => $document->id,
                'document_version_id' => $version->id,
                'version_no' => (int) $version->version_no,
                'file_name' => mb_substr((string) $version->original_name, 0, 255),
                'sha256' => $sha256,
                'channel' => $channel,
                'status' => DocumentApprovalStatus::Open,
                'note' => StringHelper::trimToNull($note),
                'communication_note_id' => $mailNote?->id,
                'created_by' => $actor->id,
            ]);
            foreach ($pending as $old) {
                $old->forceFill(['status' => DocumentApprovalStatus::Superseded, 'superseded_by_id' => $request->id])->save();
            }

            $this->journal($locked, self::EVENT_PRESENTED, $request, $actor, [
                'channel' => $channel->value,
                'superseded' => $pending->modelKeys(),
            ], $request->note);
            $document->audit('document.presented_for_approval', [
                'actor_user_id' => $actor->id,
                'diary_entry_id' => $locked->id,
                'version_no' => $request->version_no,
                'sha256' => $sha256,
                'channel' => $channel->value,
            ]);

            return $request;
        });
    }

    /**
     * Freigabe durch das Portalkonto des Kunden. Stimmt die Prüfsumme der
     * gespeicherten Datei nicht mehr, bleibt die Vorlage offen.
     */
    public function approve(DocumentApprovalRequest $request, User $portalUser): DocumentApprovalRequest {
        return $this->decideApproval($request, $portalUser, null);
    }

    /**
     * Freigabe per Mail: eine eingegangene Antwort am Auftrag nach der Vorlage,
     * vom Team bestätigt — nie automatisch.
     */
    public function recordMailApproval(DocumentApprovalRequest $request, User $staff, CommunicationNote $reply): DocumentApprovalRequest {
        if (! $this->replyCandidates($request)->contains('id', $reply->id)) {
            throw DocumentApprovalException::replyNotMatching();
        }

        return $this->decideApproval($request, $staff, $reply);
    }

    /** Frage des Kunden: kommt als Rückfrage am Auftrag beim Team an. */
    public function ask(DocumentApprovalRequest $request, User $portalUser, string $question): DocumentApprovalRequest {
        $question = trim($question);

        return DB::transaction(function () use ($request, $portalUser, $question): DocumentApprovalRequest {
            [$locked, $row] = $this->lockAndRefreshPair($request);
            if ($row->status !== DocumentApprovalStatus::Open) {
                throw DocumentApprovalException::notPending();
            }
            $query = $this->queries->raise($locked, [
                'organization_id' => (int) $locked->organization_id,
                'customer_id' => $row->customer_id,
                'asker_name' => $portalUser->name,
                'asker_email' => $portalUser->email,
                'question' => (string) __('portal_flow.approvals.query_prefix', ['file' => $row->file_name, 'version' => $row->version_no]) . "\n\n" . $question,
            ]);
            $row->forceFill([
                'status' => DocumentApprovalStatus::Questioned,
                'question' => $question,
                'customer_query_id' => $query->id,
            ])->save();
            $this->journal($locked, self::EVENT_QUESTIONED, $row, $portalUser, ['customer_query_id' => $query->id], null, 'customer');

            return $row;
        });
    }

    public function withdraw(DocumentApprovalRequest $request, User $staff): DocumentApprovalRequest {
        return DB::transaction(function () use ($request, $staff): DocumentApprovalRequest {
            [$locked, $row] = $this->lockAndRefreshPair($request);
            if (! $row->status->canTransitionTo(DocumentApprovalStatus::Withdrawn)) {
                throw DocumentApprovalException::notPending();
            }
            $row->forceFill(['status' => DocumentApprovalStatus::Withdrawn, 'decider_user_id' => $staff->id, 'decided_at' => CarbonImmutable::now()])->save();
            $this->journal($locked, self::EVENT_WITHDRAWN, $row, $staff);

            return $row;
        });
    }

    /**
     * Eingegangene Mails am Auftrag seit der Mail-Vorlage; `suggested` markiert
     * eine Antwort, die nach Freigabe aussieht.
     *
     * @return Collection<int, CommunicationNote>
     */
    public function replyCandidates(DocumentApprovalRequest $request): Collection {
        if ($request->channel !== DocumentApprovalChannel::Mail || ! $request->isPending() || $request->created_at === null) {
            return new Collection;
        }

        return CommunicationNote::query()->withoutGlobalScopes()
            ->where('organization_id', $request->organization_id)
            ->where('notable_type', MorphMap::alias(DiaryEntry::class))
            ->where('notable_id', $request->diary_entry_id)
            ->where('direction', CommunicationDirection::Inbound->value)
            ->where('created_at', '>=', $request->created_at)
            ->orderBy('occurred_at')
            ->limit(10)
            ->get();
    }

    public function looksLikeApproval(CommunicationNote $reply): bool {
        return preg_match(self::APPROVAL_WORDS, trim((string) $reply->subject . ' ' . mb_substr((string) $reply->body, 0, 600))) === 1;
    }

    /**
     * Offene Vorlagen am Auftrag zuerst, dann die übrigen.
     *
     * @return Collection<int, DocumentApprovalRequest>
     */
    public function forOrder(DiaryEntry $order): Collection {
        return DocumentApprovalRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $order->organization_id)
            ->where('diary_entry_id', $order->id)
            ->with(['decider:id,name', 'creator:id,name'])
            ->orderByRaw('CASE WHEN status IN (?, ?) THEN 0 ELSE 1 END', DocumentApprovalStatus::pendingValues())
            ->orderByDesc('id')
            ->limit(30)
            ->get();
    }

    /** Fassung der Vorlage, solange sie zur Vorlage gehört und die Datei liegt. */
    public function fileOf(DocumentApprovalRequest $request): ?DocumentVersion {
        $version = $request->document_version_id !== null ? DocumentVersion::query()->find($request->document_version_id) : null;
        if ($version === null || (int) $version->document_id !== (int) $request->document_id || ! Storage::disk($version->disk)->exists($version->path)) {
            return null;
        }

        return $version;
    }

    private function decideApproval(DocumentApprovalRequest $request, User $decider, ?CommunicationNote $reply): DocumentApprovalRequest {
        $version = $this->fileOf($request);
        $actual = $version !== null ? $this->hashOf($version) : null;
        if ($actual === null || ! hash_equals($request->sha256, $actual)) {
            $order = DiaryEntry::query()->withoutGlobalScopes()->findOrFail($request->diary_entry_id);
            $this->journal($order, self::EVENT_CHECKSUM_FAILED, $request, $decider, [], null, $reply === null ? 'customer' : 'user');

            throw ValidationException::withMessages(['approval' => DocumentApprovalException::checksumMismatch()->getMessage()]);
        }

        $approved = DB::transaction(function () use ($request, $decider, $reply, $actual): DocumentApprovalRequest {
            [$locked, $row] = $this->lockAndRefreshPair($request);
            if (! $row->status->canTransitionTo(DocumentApprovalStatus::Approved) || ! hash_equals($row->sha256, (string) $actual)) {
                throw DocumentApprovalException::notPending();
            }
            $row->forceFill([
                'status' => DocumentApprovalStatus::Approved,
                'decider_user_id' => $decider->id,
                'decided_at' => CarbonImmutable::now(),
                'reply_note_id' => $reply?->id,
            ])->save();
            $this->journal($locked, self::EVENT_APPROVED, $row, $decider, ['reply_note_id' => $reply?->id], null, $reply === null ? 'customer' : 'user');
            Document::query()->withoutGlobalScopes()->find($row->document_id)?->audit('document.customer_approved', [
                'actor_user_id' => $decider->id,
                'diary_entry_id' => $locked->id,
                'version_no' => $row->version_no,
                'sha256' => $row->sha256,
                'channel' => $row->channel->value,
            ]);

            return $row;
        });

        $this->advance($approved);
        $this->notifyPresenter($approved);

        return $approved;
    }

    /** Auftrag auf den Folgestatus der Eintragsart; scheitert der Schritt, steht der Grund im Verlauf. */
    private function advance(DocumentApprovalRequest $request): void {
        $order = DiaryEntry::query()->withoutGlobalScopes()->with('entryType')->find($request->diary_entry_id);
        $target = $order?->entryType?->approvalNextStatus();
        if ($order === null || $target === null || $order->status === $target) {
            return;
        }
        $note = (string) __('portal_flow.approvals.advance_note', ['file' => $request->file_name, 'version' => $request->version_no]);
        try {
            $advanced = $this->orders->advanceAfterCustomerApproval($order, $target, $note);
            $reason = $advanced === null ? (string) __('portal_flow.approvals.not_reachable', ['status' => $target->label()]) : null;
        } catch (InvalidOrderTransitionException|ValidationException $e) {
            $reason = $e->getMessage();
        }
        if ($reason !== null) {
            $order->refresh()->record(self::EVENT_NOT_ADVANCED, ['request_id' => $request->id, 'target' => $target->slug()], null, extra: $this->extra($order, 'system', $reason));
        }
    }

    private function notifyPresenter(DocumentApprovalRequest $request): void {
        $order = DiaryEntry::query()->withoutGlobalScopes()->find($request->diary_entry_id);
        $affected = User::query()->withoutGlobalScopes()->find($request->created_by ?? $order?->assigned_user_id);
        if ($order === null || $affected === null) {
            return;
        }
        $title = $order->title !== null && $order->title !== '' ? $order->title : '#' . $order->id;
        $this->notifications->notify(NotificationEvent::DiaryCustomerApproved, $request, $affected, [
            'title' => (string) __('portal_flow.approvals.notification', ['title' => $title]),
            'title_key' => 'portal_flow.approvals.notification',
            'title_params' => ['title' => $title],
            'url' => route('diary.show', $order),
        ]);
    }

    private function presentableVersion(DiaryEntry $order, Document $document): DocumentVersion {
        $ok = (int) $document->organization_id === (int) $order->organization_id
            && MorphMap::is($document->documentable_type, DiaryEntry::class)
            && (int) $document->documentable_id === (int) $order->id
            && $document->status === DocumentStatus::Active
            && ! $document->confidential
            && ! $document->isPersonnelFile();
        $version = $ok && $document->current_version_id !== null ? DocumentVersion::query()->find($document->current_version_id) : null;
        if ($version === null || (int) $version->document_id !== (int) $document->id) {
            throw DocumentApprovalException::notPresentable();
        }
        if (! Storage::disk($version->disk)->exists($version->path)) {
            throw DocumentApprovalException::fileMissing();
        }

        return $version;
    }

    private function hashOf(DocumentVersion $version): string {
        return File::hash(Storage::disk($version->disk)->path($version->path));
    }

    /** @return array{0: DiaryEntry, 1: DocumentApprovalRequest} */
    private function lockAndRefreshPair(DocumentApprovalRequest $request): array {
        /** @var DiaryEntry $locked */
        $locked = DiaryEntry::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($request->diary_entry_id);
        /** @var DocumentApprovalRequest $row */
        $row = DocumentApprovalRequest::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($request->id);
        $row->setRelation('diaryEntry', $locked);

        return [$locked, $row];
    }

    /** @param array<string, mixed> $payload */
    private function journal(DiaryEntry $locked, string $event, DocumentApprovalRequest $row, ?User $actor, array $payload = [], ?string $note = null, string $actorKind = 'user'): void {
        $locked->record($event, [
            'request_id' => $row->id,
            'document_id' => $row->document_id,
            'version_no' => $row->version_no,
            'sha256' => $row->sha256,
        ] + $payload, $actor, extra: $this->extra($locked, $actorKind, $note));
    }

    /** @return array<string, mixed> */
    private function extra(DiaryEntry $order, string $actorKind, ?string $note = null): array {
        return [
            'from_status' => $order->status->slug(),
            'to_status' => $order->status->slug(),
            'actor_kind' => $actorKind,
            'note' => $note,
        ];
    }
}
