<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentDistributionController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Communication;

use App\Enums\Diary\DocumentRequestStatus;
use App\Enums\Document\DocumentType;
use App\Http\Controllers\Concerns\{AuthorizesOrganizationManagement, ResolvesCurrentOrganization};
use App\Http\Controllers\Controller;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Platform\User;
use App\Services\Communication\Mail\Distribution\{MailAttachmentDistributor, MailDistributionResult, MailPartSource};
use App\Services\Mail\MailIntakeService;
use App\Support\Sqid;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Dialog „Anhänge verteilen“ (Feature 215, MVP-2063) an einer Mail im
 * Eingang (Org-Administration wie die übrigen Eingangsaktionen) und an einer
 * Kommunikationsnotiz (wer sie sehen darf). Angeboten werden nur Ziele, an
 * denen die Person ablegen darf; der Dienst prüft dasselbe beim Speichern.
 */
class MailAttachmentDistributionController extends Controller {
    use AuthorizesOrganizationManagement;
    use ResolvesCurrentOrganization;

    private const int ORDERS_PER_CUSTOMER = 20;

    public function __construct(private readonly MailAttachmentDistributor $distributor) {}

    public function itemDialog(string $item): View {
        $admin = $this->admin();
        $inbox = $this->inboxItem($item);
        $customerIds = array_values(array_filter(
            array_map(static fn (array $c): int => (int) $c['id'], (array) ($inbox->candidate_ids ?? [])),
            static fn (int $id): bool => $id > 0,
        ));

        return $this->dialog($admin, $this->distributor->itemSource($inbox), $customerIds, null,
            route('admin.mail.inbox.distribute', ['item' => $inbox->sqid]), route('admin.mail.inbox.distribute.dialog', ['item' => $inbox->sqid]));
    }

    public function itemDistribute(Request $request, string $item): RedirectResponse {
        $admin = $this->admin();

        return $this->distribute($request, $admin, $this->distributor->itemSource($this->inboxItem($item)));
    }

    public function noteDialog(CommunicationNote $note): View {
        Gate::authorize('view', $note);
        $notable = $note->notable;
        $order = $notable instanceof DiaryEntry ? $notable : null;
        $customerId = $notable instanceof Customer ? (int) $notable->id : (int) ($order->customer_id ?? 0);

        return $this->dialog($this->authUser(), $this->distributor->noteSource($note), $customerId > 0 ? [$customerId] : [], $order,
            route('communication-notes.distribute', $note), route('communication-notes.distribute.dialog', $note));
    }

    public function noteDistribute(Request $request, CommunicationNote $note): RedirectResponse {
        Gate::authorize('view', $note);

        return $this->distribute($request, $this->authUser(), $this->distributor->noteSource($note));
    }

    /** @param  list<int>  $customerIds */
    private function dialog(User $user, MailPartSource $source, array $customerIds, ?DiaryEntry $order, string $action, string $dialogUrl): View {
        return view('communication.mail-filings._distribute_dialog', [
            'subject' => $source->subject,
            'parts' => $this->distributor->parts($source),
            'targets' => $this->targets($user, $source->organizationId, $customerIds, $order),
            'types' => DocumentType::cases(),
            'action' => $action,
            'dialogUrl' => $dialogUrl,
        ]);
    }

    private function distribute(Request $request, User $user, MailPartSource $source): RedirectResponse {
        $data = $request->validate([
            'assignments' => ['required', 'array', 'max:' . (MailAttachmentDistributor::MAX_ARCHIVE_ENTRIES * 2)],
            'assignments.*.target' => ['nullable', 'string', 'max:80'],
            'assignments.*.type' => ['nullable', Rule::enum(DocumentType::class)],
        ]);
        $result = $this->distributor->distribute($user, $source, (array) $data['assignments']);

        return back()->with($result->filed !== [] ? 'success' : 'warning', $this->summary($result));
    }

    private function summary(MailDistributionResult $result): string {
        $lines = [trans_choice('mail_filing.distribute.flash.filed', count($result->filed), ['count' => count($result->filed)])];
        foreach (['existing', 'denied', 'refused'] as $kind) {
            if ($result->{$kind} !== []) {
                $lines[] = __('mail_filing.distribute.flash.' . $kind, ['names' => implode(', ', $result->{$kind})]);
            }
        }

        return implode(' ', $lines);
    }

    /**
     * Ziele im Umfeld der Mail: die Kunden, ihre offenen Aufträge und deren
     * offene Positionen; nur, was die Person bedienen darf.
     *
     * @param  list<int>  $customerIds
     * @return list<array{value: string, label: string, group: string}>
     */
    private function targets(User $user, int $organizationId, array $customerIds, ?DiaryEntry $order): array {
        $customers = Customer::query()->where('organization_id', $organizationId)->whereKey($customerIds)->orderBy('name')->get();
        $orderId = $order?->id;
        $orders = DiaryEntry::query()->where('organization_id', $organizationId)
            ->where('is_archived', false)
            ->open()
            ->where(static fn ($q) => $q->whereIn('customer_id', $customers->modelKeys())->when($orderId !== null, static fn ($own) => $own->orWhere('id', $orderId)))
            ->orderByDesc('id')
            ->limit(self::ORDERS_PER_CUSTOMER * max(1, $customers->count()))
            ->get();
        $positions = OrderDocumentRequest::query()->where('organization_id', $organizationId)
            ->whereIn('diary_entry_id', $orders->modelKeys())
            ->whereIn('status', DocumentRequestStatus::openValues())
            ->orderBy('sort_order')
            ->get()
            ->groupBy('diary_entry_id');

        $options = [];
        foreach ($customers as $customer) {
            $options[] = ['value' => 'customer:' . $customer->sqid, 'label' => (string) $customer->name, 'group' => (string) __('mail_filing.distribute.group.customers')];
        }
        foreach ($orders as $entry) {
            $title = $entry->title !== null && $entry->title !== '' ? $entry->title : '#' . $entry->id;
            $options[] = ['value' => 'order:' . $entry->sqid, 'label' => $title, 'group' => (string) __('mail_filing.distribute.group.orders')];
            foreach ($positions->get($entry->id, collect()) as $position) {
                $options[] = ['value' => 'position:' . $position->sqid, 'label' => $title . ' › ' . $position->title, 'group' => (string) __('mail_filing.distribute.group.positions')];
            }
        }

        return array_values(array_filter($options, fn (array $option): bool => $this->distributor->target($user, $organizationId, $option['value']) !== null));
    }

    private function inboxItem(string $sqid): IntegrationInboxItem {
        $item = IntegrationInboxItem::query()
            ->where('organization_id', $this->currentOrganization()->id)
            ->where('plugin_id', MailIntakeService::PLUGIN_ID)
            ->find(Sqid::decode(IntegrationInboxItem::class, $sqid));
        abort_unless($item instanceof IntegrationInboxItem, 404);

        return $item;
    }
}
