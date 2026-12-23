<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\{MailDraftMode, MailRight};
use App\Http\Controllers\Controller;
use App\Http\Requests\MailClient\SaveMailDraftRequest;
use App\Models\MailClient\{MailAccount, MailAttachment, MailDraft, MailDraftAttachment, MailMessage};
use App\Models\Platform\User;
use App\Services\MailClient\Compose\Exceptions\MailDraftConflictException;
use App\Services\MailClient\Compose\{MailAddressList, MailDraftService};
use App\Services\MailClient\Compose\Templates\MailTemplates;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Send\MailDispatchService;
use App\Services\UI\RichText\PlainTextParagraphs;
use App\Support\{CarbonFmt, SqidEncoder};
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Verfassen und Entwürfe (Feature 209, MVP-2040). Ein Entwurf gehört seiner
 * verfassenden Person; ein fremder Entwurf antwortet wie ein unbekannter (404).
 * Der Dialog speichert selbst im Hintergrund (Kopfzeile `X-Mail-Autosave`,
 * Antwort JSON) und auf Knopfdruck. Ein älterer Stand aus einem zweiten Tab
 * überschreibt nichts, sondern bekommt 409. Versendet wird in MVP-2041.
 *
 * Formatierter Text, Vorlagen, Priorität und Lesebestätigung (MVP-2090): Eine
 * Vorlage wird in den gespeicherten Entwurf eingefügt; den Text setzt der
 * Editor an der Schreibmarke ein. Wartet ein Versandauftrag, bleibt der
 * Entwurf, wie er ist.
 */
class MailDraftController extends Controller {
    public const string AUTOSAVE_HEADER = 'X-Mail-Autosave';

    private const int PER_PAGE = 50;

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailDraftService $drafts,
        private readonly MailTemplates $templates,
        private readonly MailDispatchService $dispatches,
    ) {}

    /** Offene Entwürfe der Person über alle bearbeitbaren Postfächer; offene Arbeit, daher ohne Zeitraum. */
    public function index(): View {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();

        $drafts = MailDraft::query()
            ->accessibleTo($user, MailRight::Edit)
            ->with('account')
            ->withCount('attachments')
            ->orderByDesc('mail_drafts.saved_at')
            ->orderByDesc('mail_drafts.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('mailclient.compose.index', [
            'drafts' => $drafts,
            'canCompose' => $this->access->accounts($user, MailRight::Edit)->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        $accounts = $this->access->accounts($user, MailRight::Edit);
        $requested = $request->query('account');
        $id = is_string($requested) && $requested !== '' ? app(SqidEncoder::class)->decode(MailAccount::class, $requested) : null;
        $account = ($id !== null ? $accounts->find($id) : null) ?? $accounts->first();
        abort_if($account === null, 403);

        return $this->dialog($user, $this->drafts->blank($user, $account), $accounts);
    }

    public function store(SaveMailDraftRequest $request): JsonResponse|RedirectResponse {
        $account = $request->selectedAccount();
        abort_if($account === null, 404);
        $draft = $this->drafts->create($this->authUser(), $account, $request->draftAttributes(), $request->uploads());

        return $this->saved($request, $draft, 201);
    }

    public function edit(MailDraft $draft): View {
        $user = $this->authorizeDraft($draft);
        $draft->load(['account', 'attachments']);

        return $this->dialog($user, $draft, $draft->mode === MailDraftMode::New ? $this->access->accounts($user, MailRight::Edit) : null);
    }

    public function update(SaveMailDraftRequest $request, MailDraft $draft): JsonResponse|RedirectResponse {
        try {
            $draft = $this->drafts->update($draft, (int) $request->validated('version'), $request->draftAttributes(), $request->uploads(), $request->selectedAccount());
        } catch (MailDraftConflictException $e) {
            $message = (string) __('mailclient_compose.conflict.message');
            if ($request->expectsJson() || $request->headers->has(self::AUTOSAVE_HEADER)) {
                return response()->json(['message' => $message, 'conflict' => true, 'version' => $e->currentVersion], 409);
            }

            return redirect()->back()->with('error', $message);
        }

        return $this->saved($request, $draft, 200);
    }

    public function destroy(MailDraft $draft): RedirectResponse {
        $this->authorizeDraft($draft);
        $editPath = parse_url(route('mailclient.drafts.edit', $draft), PHP_URL_PATH);
        try {
            $this->drafts->delete($draft, unlessWaiting: true);
        } catch (ValidationException $e) {
            return redirect()->back(302, [], route('mailclient.drafts.index'))->with('error', (string) collect($e->errors())->flatten()->first());
        }

        // Aus dem eigenständig geöffneten Dialog führt „zurück“ auf den gelöschten Entwurf.
        $previous = parse_url(url()->previous(), PHP_URL_PATH);
        $redirect = $previous === $editPath ? redirect()->toList('mailclient.drafts.index') : redirect()->back(302, [], route('mailclient.drafts.index'));

        return $redirect->with('success', (string) __('mailclient_compose.flash.deleted'));
    }

    /**
     * Vorlage einfügen (MVP-2090): Dateien als neuer Stand, der Text als
     * bereinigtes HTML für den Editor. Antwort wie beim Speichern plus `html`.
     */
    public function applyTemplate(Request $request, MailDraft $draft): JsonResponse {
        $user = $this->authorizeDraft($draft);
        $data = $request->validate([
            'template' => ['required', 'string', 'max:64'],
            'version' => ['required', 'integer', 'min:1'],
        ]);
        $template = $this->templates->find($user, (int) $draft->organization_id, (string) $data['template']);
        if ($template === null) {
            throw ValidationException::withMessages(['template' => (string) __('mailclient_templates.error.unknown')]);
        }
        try {
            $result = $this->templates->apply($user, $draft, $template, (int) $data['version']);
        } catch (MailDraftConflictException $e) {
            return response()->json(['message' => (string) __('mailclient_compose.conflict.message'), 'conflict' => true, 'version' => $e->currentVersion], 409);
        }

        return $this->savedPayload($result['draft'], ['html' => $result['html']]);
    }

    /** Dialog für Antworten, Allen antworten und Weiterleiten, vorbelegt aus der Nachricht. */
    public function respond(MailMessage $message, string $mode): View {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($message->remote_deleted_at === null && $this->access->allowsMessage($user, $message), 404);
        abort_unless($this->access->allowsMessage($user, $message, MailRight::Edit), 403);

        return $this->dialog($user, $this->drafts->response($user, $message, MailDraftMode::from($mode)), null);
    }

    public function storeResponse(SaveMailDraftRequest $request, MailMessage $message, string $mode): JsonResponse|RedirectResponse {
        abort_if($message->remote_deleted_at !== null, 404);
        $account = MailAccount::query()->withoutGlobalScopes()->whereKey($message->mail_account_id)->firstOrFail();
        $draft = $this->drafts->create(
            $this->authUser(),
            $account,
            $request->draftAttributes(),
            $request->uploads(),
            $message,
            MailDraftMode::from($mode),
            $request->sourceAttachmentIds(),
        );

        return $this->saved($request, $draft, 201);
    }

    private function authorizeDraft(MailDraft $draft): User {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($this->access->allowsDraft($user, $draft), 404);

        return $user;
    }

    /**
     * @param  Collection<int, MailAccount>|null  $accounts  wählbare Postfächer; null = Konto steht fest
     */
    private function dialog(User $user, MailDraft $draft, ?Collection $accounts): View {
        $source = $draft->source_message_id !== null && ! $draft->exists && $draft->mode === MailDraftMode::Forward
            ? MailAttachment::query()->withoutGlobalScopes()
                ->where('mail_message_id', $draft->source_message_id)
                ->where('is_inline', false)
                ->orderBy('id')
                ->get()
            : new Collection;

        return view('mailclient.compose._dialog', [
            'draft' => $draft,
            'bodyHtml' => $draft->body_html ?? PlainTextParagraphs::toHtml((string) $draft->body_text),
            'templates' => $this->templates->forUser($user, (int) $draft->organization_id),
            'waiting' => $draft->exists ? $this->dispatches->waitingFor($draft) : null,
            'account' => $draft->account,
            'accounts' => $accounts,
            'action' => $this->action($draft),
            'fields' => [
                'to_addresses' => MailAddressList::format($draft->to_addresses),
                'cc_addresses' => MailAddressList::format($draft->cc_addresses),
                'bcc_addresses' => MailAddressList::format($draft->bcc_addresses),
            ],
            'attachments' => $draft->exists ? $draft->attachments->map(fn (MailDraftAttachment $a): array => $this->attachmentPayload($draft, $a))->all() : [],
            'sourceAttachments' => $source,
            'appendix' => $this->drafts->appendix($draft),
            'maxAttachment' => NumberHelper::formatBytes(MailDraftService::maxAttachmentBytes(), 0),
            'maxTotal' => NumberHelper::formatBytes(MailDraftService::MAX_TOTAL_BYTES, 0),
            'user' => $user,
        ]);
    }

    private function action(MailDraft $draft): string {
        if ($draft->exists) {
            return route('mailclient.drafts.update', $draft);
        }
        if ($draft->source_message_id !== null) {
            return route('mailclient.drafts.respond.store', ['message' => $draft->sourceMessage, 'mode' => $draft->mode->value]);
        }

        return route('mailclient.drafts.store');
    }

    /** Antwort fürs Speichern im Hintergrund, sonst zurück auf die Seite, die den Dialog geöffnet hat. */
    private function saved(Request $request, MailDraft $draft, int $status): JsonResponse|RedirectResponse {
        if (! $request->headers->has(self::AUTOSAVE_HEADER)) {
            return redirect()->back(302, [], route('mailclient.drafts.index'))->with('success', (string) __('mailclient_compose.flash.saved'));
        }

        return $this->savedPayload($draft, [], $status);
    }

    /** @param  array<string, mixed>  $extra */
    private function savedPayload(MailDraft $draft, array $extra = [], int $status = 200): JsonResponse {
        $draft->load('attachments');
        $savedAt = $draft->saved_at ?? now();

        return response()->json([
            'draft' => $draft->sqid,
            'version' => $draft->version,
            'update_url' => route('mailclient.drafts.update', $draft),
            'edit_url' => route('mailclient.drafts.edit', $draft),
            'status' => (string) __('mailclient_compose.status.saved', ['time' => CarbonFmt::ftime($savedAt)]),
            'attachments' => $draft->attachments->map(fn (MailDraftAttachment $a): array => $this->attachmentPayload($draft, $a))->values()->all(),
            ...$extra,
        ], $status);
    }

    /** @return array{id: string, name: string, size: string, download_url: string|null, delete_url: string, from_source: bool} */
    private function attachmentPayload(MailDraft $draft, MailDraftAttachment $attachment): array {
        return [
            'id' => (string) $attachment->sqid,
            'name' => $attachment->filename,
            'size' => NumberHelper::formatBytes((int) $attachment->size_bytes, 1),
            'download_url' => $attachment->storage_path !== null ? route('mailclient.drafts.attachments.download', ['draft' => $draft, 'attachment' => $attachment]) : null,
            'delete_url' => route('mailclient.drafts.attachments.destroy', ['draft' => $draft, 'attachment' => $attachment]),
            'from_source' => $attachment->source_attachment_id !== null,
        ];
    }
}
