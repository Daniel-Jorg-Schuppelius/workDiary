<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderWaitingController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Diary;

use App\Enums\Invoicing\TextBlockDocument;
use App\Enums\User\Permission as P;
use App\Exceptions\OrderFlowException;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Services\Diary\Documents\{DocumentRequestMailer, WaitingForCustomer};
use App\Services\Diary\WorkQueue\DocumentReminderWorkItemSource;
use App\Settings\{SettingScope, SettingsRegistry};
use App\Support\{ErrorText, Setting, Sqid};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Liste „Wartet auf Kunde“ (Feature 211, MVP-2050/2051): Offenes immer,
 * Erledigtes (eingegangen) im gewählten Zeitraum. Erinnern einzeln oder
 * gesammelt je Kunde, nur per Klick.
 */
class OrderWaitingController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    public function __construct(private readonly WaitingForCustomer $waiting) {}

    public function index(Request $request, SettingsRegistry $settings): View {
        Gate::authorize(P::DiaryViewOwn->value);
        $organization = $this->currentOrganization();
        $customerId = Sqid::decodeOrNumeric(Customer::class, (string) $request->query('customer', ''), 0) ?? 0;
        $mine = $request->boolean('mine') || ! Gate::allows(P::DiaryViewAny->value);

        $orders = $this->visible($this->waiting->query((int) $organization->id, $mine ? (int) $this->authUser()->id : null), $customerId)
            ->with(['customer:id,name', 'assignedUser:id,name', 'user:id,name'])
            ->get()
            ->filter(fn (DiaryEntry $entry): bool => Gate::allows('view', $entry));
        [$from, $to] = $this->resolveRange($request);
        $settled = $this->visible($this->waiting->settledIn((int) $organization->id, $from, $to, $organization), $customerId)
            ->when($mine, fn (Builder $q) => $q->where(fn (Builder $own) => $own->where('assigned_user_id', $this->authUser()->id)->orWhere('user_id', $this->authUser()->id)))
            ->with('customer:id,name')
            ->limit(200)
            ->get()
            ->filter(fn (DiaryEntry $entry): bool => Gate::allows('view', $entry));

        return view('diary.waiting', [
            'rows' => $this->waiting->rows($orders, $organization),
            'settled' => $settled,
            'filters' => ['customer' => $customerId > 0 ? (string) $request->query('customer') : null, 'mine' => $request->boolean('mine')],
            'reminderAfterDays' => (int) $settings->effective(DocumentReminderWorkItemSource::SETTING, $organization)->value,
            'canConfigure' => Gate::allows(P::DiaryDocumentChecklistManage->value),
        ]);
    }

    public function remindDialog(Request $request, DocumentRequestMailer $mailer): View {
        [$customer, $orders] = $this->reminderTarget($request);

        // Feature 217: Empfänger nach Bereich, ohne Wahl Buchhaltung.
        $areas = $mailer->areaChoices($customer, $request->has('area') ? $request->string('area')->toString() : null);

        return view('diary.flow._remind_dialog', [
            'customer' => $customer,
            'orders' => $orders,
            'draft' => $mailer->draft(TextBlockDocument::DocumentReminder, $customer, $orders, $areas['selected']),
            'areas' => $areas,
        ]);
    }

    public function remind(Request $request, DocumentRequestMailer $mailer): RedirectResponse {
        [$customer, $orders] = $this->reminderTarget($request);
        $data = $request->validate([
            'to' => ['required', 'email:rfc', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
        ]);
        try {
            $mailer->remind($customer, $orders, $this->authUser(), (string) $data['to'], (string) $data['subject'], (string) $data['body']);
        } catch (OrderFlowException $e) {
            return back()->withErrors(['remind' => ErrorText::for($e)]);
        }

        return back()->with('success', trans_choice('order_flow.flash.reminded', $orders->count(), ['count' => $orders->count()]));
    }

    public function settingsDialog(SettingsRegistry $settings): View {
        Gate::authorize(P::DiaryDocumentChecklistManage->value);

        return view('diary.flow._settings_dialog', [
            'reminderAfterDays' => (int) $settings->effective(DocumentReminderWorkItemSource::SETTING, $this->currentOrganization())->value,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse {
        Gate::authorize(P::DiaryDocumentChecklistManage->value);
        $data = $request->validate(['reminder_after_days' => ['required', 'integer', 'min:1', 'max:365']]);
        Setting::set(DocumentReminderWorkItemSource::SETTING, (int) $data['reminder_after_days'], SettingScope::Organization, $this->currentOrganization());

        return back()->with('success', __('order_flow.flash.settings_saved'));
    }

    /**
     * Kunde und seine wartenden Aufträge, die die Person bearbeiten darf;
     * `orders[]` grenzt auf einzelne ein.
     *
     * @return array{0: Customer, 1: Collection<int, DiaryEntry>}
     */
    private function reminderTarget(Request $request): array {
        $data = $request->validate([
            'customer' => ['required', 'string', 'max:64'],
            'orders' => ['nullable', 'array', 'max:100'],
            'orders.*' => ['string', 'max:64'],
        ]);
        $customer = Customer::query()->find(Sqid::decodeOrNumeric(Customer::class, (string) $data['customer'], 0));
        abort_unless($customer instanceof Customer && Gate::allows('view', $customer), 404);
        $ids = array_values(array_filter(array_map(static fn (string $value): int => (int) Sqid::decodeOrNumeric(DiaryEntry::class, $value, 0), (array) ($data['orders'] ?? []))));
        $orders = $this->waiting->query((int) $customer->organization_id)
            ->where('diary_entries.customer_id', $customer->id)
            ->when($ids !== [], static fn (Builder $q) => $q->whereIn('diary_entries.id', $ids))
            ->get()
            ->filter(static fn (DiaryEntry $entry): bool => Gate::allows('pause', $entry))
            ->values();
        abort_if($orders->isEmpty(), 404);

        return [$customer, $orders];
    }

    /**
     * @param Builder<DiaryEntry> $query
     *
     * @return Builder<DiaryEntry>
     */
    private function visible(Builder $query, int $customerId): Builder {
        return $query->when($customerId > 0, static fn (Builder $q) => $q->where('diary_entries.customer_id', $customerId));
    }
}
