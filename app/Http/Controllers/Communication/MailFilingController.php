<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Communication;

use App\Enums\Communication\{MailFilingReason, MailFilingStatus};
use App\Enums\Mail\MailAutoFilingMode;
use App\Enums\User\Permission as P;
use App\Exceptions\MailFilingException;
use App\Http\Controllers\Concerns\{AuthorizesOrganizationManagement, ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Models\Communication\MailFiling;
use App\Models\Customer\Customer;
use App\Models\Mail\EmailConnection;
use App\Models\Platform\User;
use App\Services\Communication\Mail\AutoFiling\{MailAutoFiler, MailFilingActions};
use App\Settings\SettingScope;
use App\Support\{ErrorText, Setting, Sqid};
use App\Support\Query\DateRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Protokoll „Automatisch abgelegt“ (Feature 215, MVP-2061): offene Ablagen
 * immer, gesehene und zurückgenommene im Zeitraum der Kopfzeile. Die
 * zuständige Person sieht ihre eigenen, mit `mail.auto_filing.undo` alle.
 * Stufe und Schwelle stellt die Org-Administration ein.
 */
class MailFilingController extends Controller {
    use AuthorizesOrganizationManagement;
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    private const int PER_PAGE = 50;

    public function index(Request $request, MailAutoFiler $filer): View {
        Gate::authorize('viewAny', MailFiling::class);
        $organization = $this->currentOrganization();
        $user = $this->authUser();
        $all = Gate::allows(P::MailAutoFilingUndo->value);
        $status = MailFilingStatus::tryFrom((string) $request->query('status', ''));
        $reason = MailFilingReason::tryFrom((string) $request->query('reason', ''));
        $recipientId = $all ? Sqid::decodeOrNumeric(User::class, (string) $request->query('recipient', ''), 0) ?? 0 : 0;
        [$from, $to] = $this->resolveRange($request);

        $filings = MailFiling::query()
            ->where('organization_id', $organization->id)
            ->when(! $all, static fn (Builder $q) => $q->where('recipient_user_id', $user->id))
            ->when($recipientId > 0, static fn (Builder $q) => $q->where('recipient_user_id', $recipientId))
            ->when($status, static fn (Builder $q, MailFilingStatus $value) => $q->where('status', $value->value))
            ->when($reason, static fn (Builder $q, MailFilingReason $value) => $q->where('reason', $value->value))
            // Offenes immer, Erledigtes im Zeitraum.
            ->where(static fn (Builder $q) => $q->where('status', MailFilingStatus::Filed->value)
                ->orWhere(static fn (Builder $range) => DateRange::whereTimestampBetween($range, 'filed_at', $from, $to, $organization)))
            ->with(['customer:id,name', 'order', 'recipient:id,name', 'connection:id,name', 'journal'])
            ->orderByDesc('filed_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('communication.mail-filings.index', [
            'filings' => $filings,
            'filters' => [
                'status' => $status?->value,
                'reason' => $reason?->value,
                'recipient' => $recipientId > 0 ? (string) $request->query('recipient') : null,
            ],
            'highlight' => Sqid::decodeOrNumeric(MailFiling::class, (string) $request->query('filing', ''), 0) ?? 0,
            'recipients' => $all
                ? User::query()->where('organization_id', $organization->id)->whereNull('deactivated_at')->orderBy('name')->get(['id', 'name'])
                : collect(),
            'mode' => $filer->mode($organization),
            'threshold' => $filer->threshold($organization),
            'canConfigure' => $user->isAdmin(),
            // Phase 206: Kundenfristen (Feature 197, MVP-2070) — „Bescheid erfassen“ vorschlagen, nie selbst erfassen.
            'taxNotices' => Gate::allows('manage', \App\Models\Customer\CustomerDeadline::class)
                ? app(\App\Services\Customer\Deadlines\TaxNoticeRecognizer::class)->forFilings($organization, $filings->getCollection())
                : [],
        ]);
    }

    public function undoDialog(MailFiling $filing, MailFilingActions $actions): View {
        Gate::authorize('undo', $filing);
        $filing->loadMissing(['customer:id,name', 'order', 'recipient:id,name', 'inboxItem']);
        $candidates = collect((array) ($filing->inboxItem->candidate_ids ?? []))
            ->map(static fn (array $c): int => (int) $c['id'])
            ->filter(static fn (int $id): bool => $id > 0 && $id !== (int) $filing->customer_id)
            ->values()
            ->all();
        // Kandidaten des Eingangs zuerst, dann alle übrigen nach Namen.
        $customers = Customer::query()->where('organization_id', $filing->organization_id)
            ->orderBy('name')
            ->limit(1000)
            ->get(['id', 'organization_id', 'name'])
            ->filter(static fn (Customer $customer): bool => Gate::allows('view', $customer))
            ->sortBy(static fn (Customer $customer): int => in_array((int) $customer->id, $candidates, true) ? 0 : 1)
            ->values();

        return view('communication.mail-filings._undo_dialog', [
            'filing' => $filing,
            'customers' => $customers,
            'candidates' => $candidates,
            // Phase 209 (MVP-2107): seither Ergänztes bleibt stehen.
            'kept' => $actions->supplemented($filing),
        ]);
    }

    public function undo(Request $request, MailFiling $filing, MailFilingActions $actions): RedirectResponse {
        Gate::authorize('undo', $filing);
        $data = $request->validate([
            'customer' => ['nullable', 'string', 'max:64'],
            'remember_sender' => ['nullable', 'boolean'],
        ]);
        $customer = null;
        if (filled($data['customer'] ?? null)) {
            $customerId = Sqid::decode(Customer::class, (string) $data['customer']);
            $customer = $customerId === null ? null : Customer::query()->where('organization_id', $filing->organization_id)->find($customerId);
            if (! $customer instanceof Customer || ! Gate::allows('view', $customer)) {
                return back()->withErrors(['customer' => __('mail_filing.error.customer_unknown')]);
            }
        }

        try {
            $actions->undo($filing, $this->authUser(), $customer, $customer !== null && $request->boolean('remember_sender'));
        } catch (MailFilingException $e) {
            return back()->withErrors(['undo' => ErrorText::for($e)]);
        }

        return back()->with('success', __($customer !== null ? 'mail_filing.flash.undone_corrected' : 'mail_filing.flash.undone'));
    }

    public function acknowledge(MailFiling $filing, MailFilingActions $actions): RedirectResponse {
        Gate::authorize('acknowledge', $filing);
        try {
            $actions->acknowledge($filing, $this->authUser());
        } catch (MailFilingException $e) {
            return back()->withErrors(['undo' => ErrorText::for($e)]);
        }

        return back()->with('success', __('mail_filing.flash.acknowledged'));
    }

    public function settingsDialog(MailAutoFiler $filer): View {
        $this->admin();
        $organization = $this->currentOrganization();

        return view('communication.mail-filings._settings_dialog', [
            'mode' => $filer->mode($organization),
            'threshold' => $filer->threshold($organization),
            'connections' => EmailConnection::query()->where('organization_id', $organization->id)->orderBy('name')->get(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse {
        $admin = $this->admin();
        $organization = $this->currentOrganization();
        $data = $request->validate([
            'mode' => ['required', Rule::enum(MailAutoFilingMode::class)],
            'threshold' => ['required', 'integer', 'min:' . MailAutoFiler::SCORE_SENDER_WAITING_ORDER, 'max:' . MailAutoFiler::SCORE_ORDER_TAG],
            'connections' => ['nullable', 'array', 'max:200'],
            'connections.*' => ['nullable', Rule::enum(MailAutoFilingMode::class)],
        ]);

        DB::transaction(function () use ($data, $organization, $admin): void {
            Setting::set(MailAutoFiler::SETTING_MODE, (string) $data['mode'], SettingScope::Organization, $organization, (int) $admin->id);
            Setting::set(MailAutoFiler::SETTING_THRESHOLD, (int) $data['threshold'], SettingScope::Organization, $organization, (int) $admin->id);
            foreach ((array) ($data['connections'] ?? []) as $sqid => $mode) {
                $id = Sqid::decode(EmailConnection::class, (string) $sqid);
                $connection = $id === null ? null : EmailConnection::query()->where('organization_id', $organization->id)->find($id);
                $connection?->forceFill(['auto_filing' => MailAutoFilingMode::tryFrom((string) $mode)])->save();
            }
        });

        return back()->with('success', __('mail_filing.flash.settings_saved'));
    }
}
