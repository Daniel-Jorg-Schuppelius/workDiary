<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDispatchController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\{MailDispatchStatus, MailRight, MailSentCopyStatus};
use App\Http\Controllers\Concerns\ResolvesGlobalDateRange;
use App\Http\Controllers\Controller;
use App\Http\Requests\MailClient\StoreMailDispatchRequest;
use App\Models\MailClient\{MailAccount, MailDispatch, MailDraft};
use App\Models\Platform\User;
use App\Services\MailClient\Compose\Exceptions\MailDraftConflictException;
use App\Services\MailClient\{MailAccountAccess, MailErrorText};
use App\Services\MailClient\Send\Exceptions\{MailSendConfirmationRequiredException, MailSendRefusedException};
use App\Services\MailClient\Send\{MailDispatchPayload, MailDispatchService};
use App\Support\{CarbonFmt, Tz};
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Senden und Postausgang (Feature 209, MVP-2041). Senden beauftragt nur; das
 * Ergebnis steht im Postausgang der Person. „Angenommen“ heißt: Der Anbieter
 * hat die Mail übernommen — nicht, dass sie zugestellt ist. Fremde Aufträge
 * antworten wie unbekannte (404).
 *
 * Später senden und Rückgängig (MVP-2090): Ein Auftrag mit Termin wartet als
 * `queued`; bis zur Übergabe bricht {@see self::cancel()} ihn ab. Eine
 * übergebene Mail holt niemand zurück.
 */
class MailDispatchController extends Controller {
    use ResolvesGlobalDateRange;

    private const int PER_PAGE = 50;

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailDispatchService $dispatches,
    ) {}

    /**
     * Postausgang: Offenes immer (unterwegs, Klärfälle, gescheiterte Ablage),
     * Erledigtes im Zeitraum der Kopfzeile.
     */
    public function index(): View {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();

        $dispatches = MailDispatch::query()->withoutGlobalScopes()
            ->accessibleTo($user, MailRight::Send)
            ->where(fn (Builder $q) => MailDispatchService::whereOpen($q)
                ->orWhereBetween('mail_dispatches.updated_at', Tz::dayBounds(...$this->globalDateRangeBounds())))
            ->with(['account', 'draft'])
            ->orderByDesc('mail_dispatches.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('mailclient.outbox.index', [
            'dispatches' => $dispatches,
            'payloads' => $dispatches->getCollection()->mapWithKeys(static fn (MailDispatch $d): array => [$d->id => MailDispatchPayload::fromArray($d->payload)])->all(),
        ]);
    }

    /** Senden aus dem Dialog. Antwort JSON; der Dialog wertet Konflikt (409) und Hinweis (422) selbst aus. */
    public function store(StoreMailDispatchRequest $request, string $draft): JsonResponse {
        $user = $this->authUser();
        $dispatch = $this->dispatches->existing($user, $request->clientKey());
        if ($dispatch === null) {
            $model = (new MailDraft)->resolveRouteBinding($draft);
            abort_unless($model instanceof MailDraft && $this->access->allowsDraft($user, $model), 404);
            try {
                $dispatch = $this->dispatches->send($user, $model, (int) $request->validated('version'), $request->clientKey(), $request->snapshotToken(), $request->acknowledged(), $request->scheduledAt());
            } catch (MailSendConfirmationRequiredException $e) {
                return response()->json([
                    'message' => __('mailclient_send.dialog.confirm_needed'),
                    'notice' => view('mailclient.outbox._send_notice', ['check' => $e->check])->render(),
                ], 422);
            } catch (MailDraftConflictException $e) {
                return response()->json(['message' => __('mailclient_compose.conflict.message'), 'version' => $e->currentVersion], 409);
            } catch (MailSendRefusedException $e) {
                return response()->json(['message' => MailErrorText::forSend($e->errorCode), 'code' => $e->errorCode], 422);
            }
        }

        $message = $this->outcome($dispatch);
        if ($dispatch->status !== MailDispatchStatus::Rejected) {
            session()->flash($dispatch->status === MailDispatchStatus::Unknown ? 'warning' : 'success', $message);
        }
        $waiting = $dispatch->status === MailDispatchStatus::Queued && $dispatch->scheduled_at?->isFuture() === true;

        return response()->json([
            'dispatch' => $dispatch->sqid,
            'status' => $dispatch->status->value,
            'message' => $message,
            'redirect' => $this->returnTo(),
            // Nach einer Abweisung sendet der Dialog den geänderten Entwurf mit neuem Schlüssel.
            'next_key' => $dispatch->status === MailDispatchStatus::Rejected ? (string) Str::uuid() : null,
            // Rückgängig-Frist: Der Dialog zählt herunter und kann bis dahin abbrechen.
            'undo' => $waiting && $request->validated('scheduled_at') === null ? [
                'cancel_url' => route('mailclient.outbox.cancel', $dispatch),
                'seconds' => max(1, (int) ceil(now()->diffInSeconds($dispatch->scheduled_at, false))),
            ] : null,
        ], $dispatch->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Abbrechen vor der Übergabe. Ist die Mail schon unterwegs oder
     * übergeben, ändert sich nichts — das sagt die Antwort auch so.
     */
    public function cancel(Request $request, MailDispatch $dispatch): JsonResponse|RedirectResponse {
        $this->authorizeDispatch($dispatch);
        $done = $this->dispatches->cancel($dispatch);
        $message = (string) __($done ? 'mailclient_send.flash.cancelled' : 'mailclient_send.flash.not_cancelled');
        // Die Meldung „wird gesendet“ aus dem Senden gilt nicht mehr bzw. wird ersetzt.
        session()->forget(['success', 'warning']);

        if ($request->expectsJson()) {
            if (! $done) {
                session()->flash('warning', $message);
            }

            return response()->json([
                'cancelled' => $done,
                'message' => $message,
                'next_key' => $done ? (string) Str::uuid() : null,
                'redirect' => $done ? null : $this->returnTo(),
            ], $done ? 200 : 409);
        }

        return redirect()->toList('mailclient.outbox.index')->with($done ? 'success' : 'warning', $message);
    }

    public function confirm(MailDispatch $dispatch): RedirectResponse {
        $this->authorizeDispatch($dispatch);
        $done = $this->dispatches->confirm($dispatch);

        return redirect()->toList('mailclient.outbox.index')
            ->with($done ? 'success' : 'warning', (string) __($done ? 'mailclient_send.flash.confirmed' : 'mailclient_send.flash.not_open'));
    }

    public function resend(MailDispatch $dispatch): RedirectResponse {
        $user = $this->authorizeDispatch($dispatch);
        try {
            $fresh = $this->dispatches->resend($user, $dispatch);
        } catch (MailSendRefusedException $e) {
            return redirect()->toList('mailclient.outbox.index')->with('error', MailErrorText::forSend($e->errorCode));
        }

        return redirect()->toList('mailclient.outbox.index')
            ->with($fresh->status === MailDispatchStatus::Rejected ? 'error' : 'success', $this->outcome($fresh));
    }

    public function dismiss(MailDispatch $dispatch): RedirectResponse {
        $this->authorizeDispatch($dispatch);
        $done = $this->dispatches->dismiss($dispatch);

        return redirect()->toList('mailclient.outbox.index')
            ->with($done ? 'success' : 'warning', (string) __($done ? 'mailclient_send.flash.dismissed' : 'mailclient_send.flash.not_open'));
    }

    public function copy(MailDispatch $dispatch): RedirectResponse {
        $this->authorizeDispatch($dispatch);
        if (! $this->dispatches->retryCopy($dispatch)) {
            return redirect()->toList('mailclient.outbox.index')->with('warning', (string) __('mailclient_send.flash.not_open'));
        }
        $dispatch->refresh();
        [$tone, $message] = match ($dispatch->sent_copy_status) {
            MailSentCopyStatus::Filed => ['success', (string) __('mailclient_send.flash.copy_filed')],
            MailSentCopyStatus::Failed => ['error', (string) __('mailclient_send.flash.copy_failed', ['reason' => MailErrorText::forSend($dispatch->sent_copy_error)])],
            default => ['success', (string) __('mailclient_send.flash.copy_queued')],
        };

        return redirect()->toList('mailclient.outbox.index')->with($tone, $message);
    }

    private function authorizeDispatch(MailDispatch $dispatch): User {
        $user = $this->authUser();
        abort_unless(Gate::forUser($user)->allows('view', $dispatch), 404);

        return $user;
    }

    /** Was die Person nach dem Senden liest: angenommen ist nicht zugestellt. */
    private function outcome(MailDispatch $dispatch): string {
        if ($dispatch->status === MailDispatchStatus::Queued && $dispatch->scheduled_at !== null
            && $dispatch->scheduled_at->greaterThan(now()->addSeconds(MailDispatchService::UNDO_SECONDS))) {
            return (string) __('mailclient_send.flash.scheduled', ['time' => CarbonFmt::fdatetime($dispatch->scheduled_at)]);
        }

        return match ($dispatch->status) {
            MailDispatchStatus::Accepted => (string) __('mailclient_send.flash.accepted'),
            MailDispatchStatus::Rejected => (string) __('mailclient_send.flash.rejected', ['reason' => MailErrorText::forSend($dispatch->error_code)]),
            MailDispatchStatus::Unknown => (string) __('mailclient_send.flash.unknown'),
            MailDispatchStatus::Cancelled => (string) __('mailclient_send.flash.cancelled'),
            default => (string) __('mailclient_send.flash.queued'),
        };
    }

    /** Zurück zur Seite mit dem Dialog; war es die Seite des Entwurfs selbst, in den Postausgang. */
    private function returnTo(): string {
        $outbox = route('mailclient.outbox.index');
        $previous = url()->previous($outbox);
        $path = (string) parse_url($previous, PHP_URL_PATH);

        return preg_match('#/mail/drafts/.+|/compose/#', $path) === 1 ? $outbox : $previous;
    }
}
