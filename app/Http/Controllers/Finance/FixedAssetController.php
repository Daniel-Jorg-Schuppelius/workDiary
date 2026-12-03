<?php
/*
 * Created on   : Tue Aug 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FixedAssetController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Enums\Finance\{DepreciationMethod, FixedAssetDisposalKind, FixedAssetStatus};
use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\ResolvesOwnAccount;
use App\Models\Accounting\{AccountingAccount, AccountingProfile, FixedAsset, FixedAssetClass};
use App\Models\Asset\Asset;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Platform\Organization;
use App\Models\Travel\Expense;
use App\Services\Accounting\{DepreciationCalculator, FixedAssetService};
use App\Support\{Sqid, Tz};
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\{Money, Percentage};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Anlagenregister (Feature 133, MVP-698): Voll-Höhe-Liste, Detail mit
 * AfA-Plan, Anlegen/Bearbeiten im Modal, Abgang. Lesen mit
 * `finance.accounting.view`, Pflege mit `finance.accounting.configure`.
 */
class FixedAssetController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesOwnAccount;

    /**
     * Herkunft einer Anlage (MVP-999): Eingangsrechnung oder Auslage derselben Organisation.
     *
     * @var array<string, class-string<IncomingEInvoice|Expense>>
     */
    private const array SOURCES = ['incoming' => IncomingEInvoice::class, 'expense' => Expense::class];

    public function __construct(
        private readonly FixedAssetService $service,
        private readonly DepreciationCalculator $calculator,
    ) {}

    public function index(Request $request): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerView->value), 403);
        $organization = $this->currentOrganizationOrAbort();

        $status = FixedAssetStatus::tryFrom((string) $request->query('status', ''));
        $query = FixedAsset::query()
            ->where('organization_id', $organization->id)
            ->with(['asset:id,name,asset_no', 'assetAccount', 'depreciationAccount'])
            ->orderBy('asset_no');
        if ($status instanceof FixedAssetStatus) {
            $query->where('status', $status->value);
        }

        $assets = $query->get();
        $startMonth = $this->fiscalYearStartMonth($organization);
        $currentYear = $this->calculator->fiscalYearStartFor(Tz::today(), $startMonth)->year;

        $bookValues = [];
        foreach ($assets as $asset) {
            $bookValues[$asset->id] = $this->bookValueAtYearEnd($asset, $currentYear, $startMonth);
        }
        $bookValueTotal = Money::sum(
            array_values(array_filter($bookValues, static fn (?Money $value): bool => $value instanceof Money)),
            $this->journalCurrency($organization),
        );

        return view('finance.accounting.fixed-assets', [
            'assets' => $assets,
            'bookValues' => $bookValues,
            'bookValueTotal' => $bookValueTotal,
            'status' => $status,
            'currentYear' => $currentYear,
            'activeCount' => $assets->filter(fn (FixedAsset $asset): bool => ! $asset->isDisposed())->count(),
            'canConfigure' => Gate::allows(Permission::AccountingLedgerConfigure->value),
        ]);
    }

    public function show(FixedAsset $fixedAsset): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerView->value), 403);
        $organization = $this->assertSameOrganization($fixedAsset);
        $fixedAsset->load(['asset', 'assetClass', 'assetAccount', 'depreciationAccount', 'createdBy:id,name', 'source']);

        $rows = $this->calculator->scheduleFor($fixedAsset, $this->fiscalYearStartMonth($organization));

        return view('finance.accounting.fixed-asset', [
            'fixedAsset' => $fixedAsset,
            'rows' => $rows,
            'specials' => $fixedAsset->specialDepreciations,
            'specialAllowed' => ! $fixedAsset->isDisposed() && ! in_array($fixedAsset->depreciation_method, [DepreciationMethod::Immediate, DepreciationMethod::Pool], true),
            'entries' => $this->service->entriesForSchedule($organization, $fixedAsset, $rows),
            'frozen' => $this->service->hasPostedDepreciation($fixedAsset),
            'canConfigure' => Gate::allows(Permission::AccountingLedgerConfigure->value),
        ]);
    }

    public function form(Request $request, ?FixedAsset $fixedAsset = null): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerConfigure->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        if ($fixedAsset instanceof FixedAsset) {
            $this->assertSameOrganization($fixedAsset);
        }

        return view('finance.accounting._fixed_asset_dialog', [
            'fixedAsset' => $fixedAsset,
            'classes' => FixedAssetClass::query()->where('organization_id', $organization->id)->active()->orderBy('name')->get(),
            'prefill' => $fixedAsset === null ? $this->prefillFromSource($organization, (string) $request->query('source_kind', ''), (string) $request->query('source_ref', '')) : null,
            'frozen' => $fixedAsset instanceof FixedAsset && $this->service->hasPostedDepreciation($fixedAsset),
            'methods' => DepreciationMethod::cases(),
            'accounts' => AccountingAccount::query()
                ->where('organization_id', $organization->id)
                ->active()
                ->orderBy('number')
                ->get(),
            'devices' => Asset::query()
                ->where('organization_id', $organization->id)
                ->orderBy('name')
                ->get(['id', 'name', 'asset_no']),
        ]);
    }

    public function store(Request $request): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerConfigure->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        $actor = $request->user();
        abort_if($actor === null, 403);

        $asset = $this->service->create($organization, $actor, $this->validated($request, $organization, create: true));

        return redirect()
            ->route('finance.accounting.fixed-assets.show', $asset)
            ->with('status', __('accounting.fixed_assets.flash.created', ['no' => $asset->displayNo()]));
    }

    public function update(Request $request, FixedAsset $fixedAsset): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerConfigure->value), 403);
        $organization = $this->assertSameOrganization($fixedAsset);

        $this->service->update($fixedAsset, $this->validated($request, $organization));

        return back()->with('status', __('accounting.fixed_assets.flash.updated'));
    }

    public function disposeForm(FixedAsset $fixedAsset): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerConfigure->value), 403);
        $this->assertSameOrganization($fixedAsset);

        return view('finance.accounting._fixed_asset_dispose_dialog', ['fixedAsset' => $fixedAsset]);
    }

    public function dispose(Request $request, FixedAsset $fixedAsset): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerConfigure->value), 403);
        $this->assertSameOrganization($fixedAsset);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $data = $request->validate([
            'disposed_on' => ['required', 'date'],
            'disposal_kind' => ['required', Rule::enum(FixedAssetDisposalKind::class)],
            'disposal_proceeds_amount' => ['nullable', 'required_if:disposal_kind,' . FixedAssetDisposalKind::Sale->value, 'numeric', 'gte:0'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->service->dispose(
            $fixedAsset,
            CarbonImmutable::parse((string) $data['disposed_on']),
            $actor,
            $data['note'] ?? null,
            FixedAssetDisposalKind::from((string) $data['disposal_kind']),
            isset($data['disposal_proceeds_amount']) ? (string) $data['disposal_proceeds_amount'] : null,
        );

        return back()->with('status', __('accounting.fixed_assets.flash.disposed'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Organization $organization, bool $create = false): array {
        $data = $request->validate([
            'fixed_asset_class' => ['nullable', 'string'],
            'source_kind' => ['nullable', Rule::in(array_keys(self::SOURCES))],
            'source_ref' => ['nullable', 'required_with:source_kind', 'string'],
            'name' => ['required', 'string', 'min:2', 'max:180'],
            'device' => ['nullable', 'string'],
            'acquired_on' => ['required', 'date'],
            'acquisition_cost' => ['required', 'numeric', 'gt:0'],
            'residual_value' => ['nullable', 'numeric', 'gte:0'],
            // Beim Anlegen darf die Anlagenklasse Nutzungsdauer und Methode vorgeben (MVP-999).
            'useful_life_months' => [$create ? 'required_without:fixed_asset_class' : 'required', 'nullable', 'integer', 'between:1,1200'],
            'depreciation_method' => [$create ? 'nullable' : 'required', 'string', Rule::enum(DepreciationMethod::class)],
            'declining_rate' => ['nullable', 'required_if:depreciation_method,declining', 'numeric', 'gt:0', 'max:100'],
            'asset_account' => ['nullable', 'string'],
            'depreciation_account' => ['nullable', 'string'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $deviceId = null;
        if (! empty($data['device'])) {
            $deviceId = (int) Sqid::decodeOrNumeric(Asset::class, (string) $data['device']);
            abort_unless(Asset::query()->where('organization_id', $organization->id)->whereKey($deviceId)->exists(), 422);
        }

        $classId = null;
        if (! empty($data['fixed_asset_class'])) {
            $classId = (int) Sqid::decodeOrNumeric(FixedAssetClass::class, (string) $data['fixed_asset_class']);
            abort_unless(FixedAssetClass::query()->where('organization_id', $organization->id)->whereKey($classId)->exists(), 422);
        }
        $source = $create && ! empty($data['source_kind']) ? $this->sourceModel($organization, (string) $data['source_kind'], (string) $data['source_ref']) : null;
        abort_if($create && ! empty($data['source_kind']) && $source === null, 422);

        return [
            'name' => (string) $data['name'],
            'asset_id' => $deviceId,
            'fixed_asset_class_id' => $classId,
            ...($source === null ? [] : ['source_type' => $source->getMorphClass(), 'source_id' => (int) $source->getKey()]),
            'acquired_on' => CarbonImmutable::parse((string) $data['acquired_on'])->toDateString(),
            'acquisition_cost' => NumberHelper::roundPrecise(NumberHelper::normalizeDecimalString((string) $data['acquisition_cost']), 2),
            'residual_value' => NumberHelper::roundPrecise(NumberHelper::normalizeDecimalString((string) ($data['residual_value'] ?? '0')), 2),
            'useful_life_months' => isset($data['useful_life_months']) ? (int) $data['useful_life_months'] : null,
            'depreciation_method' => isset($data['depreciation_method']) ? DepreciationMethod::from((string) $data['depreciation_method']) : null,
            'declining_rate' => isset($data['declining_rate']) ? Percentage::of((string) $data['declining_rate'], 2) : null,
            'asset_account_id' => $this->ownAccountId($organization, $data['asset_account'] ?? null),
            'depreciation_account_id' => $this->ownAccountId($organization, $data['depreciation_account'] ?? null),
            'note' => $data['note'] ?? null,
        ];
    }

    private function sourceModel(Organization $organization, string $kind, string $ref): IncomingEInvoice|Expense|null {
        $class = self::SOURCES[$kind] ?? null;
        if ($class === null || $ref === '') {
            return null;
        }

        $id = (int) Sqid::decodeOrNumeric($class, $ref);
        if ($class === Expense::class) {
            return Expense::query()->where('organization_id', $organization->id)->find($id);
        }

        // Aus einem Ausgangsbeleg des Postfachs entsteht keine Anlage (MVP-1107).
        return IncomingEInvoice::query()->purchases()->where('organization_id', $organization->id)->find($id);
    }

    /**
     * Vorbelegung aus Eingangsrechnung bzw. Auslage: Bezeichnung, Datum, Nettobetrag.
     *
     * @return array{name: string, acquired_on: string|null, acquisition_cost: string|null, source_kind: string, source_ref: string, label: string}|null
     */
    private function prefillFromSource(Organization $organization, string $kind, string $ref): ?array {
        $source = $this->sourceModel($organization, $kind, $ref);
        if ($source instanceof IncomingEInvoice) {
            return [
                'name' => trim(implode(' · ', array_filter([$source->seller_name, $source->invoice_number]))),
                'acquired_on' => ($source->issue_date ?? Tz::day($source->received_at, $organization))->toDateString(),
                'acquisition_cost' => ($source->amount_net ?? $source->amount_gross)?->getAmount(),
                'source_kind' => $kind, 'source_ref' => $source->sqid,
                'label' => (string) __('accounting.fixed_assets.source.incoming', ['number' => $source->invoice_number ?? $source->sqid]),
            ];
        }
        if ($source instanceof Expense) {
            return [
                'name' => trim(implode(' · ', array_filter([$source->vendor, $source->description]))),
                'acquired_on' => $source->date->toDateString(),
                'acquisition_cost' => ($source->amount_net ?? $source->amount_gross)?->getAmount(),
                'source_kind' => $kind, 'source_ref' => $source->sqid,
                'label' => (string) __('accounting.fixed_assets.source.expense', ['description' => $source->description]),
            ];
        }

        return null;
    }

    private function fiscalYearStartMonth(Organization $organization): int {
        $profile = AccountingProfile::query()->where('organization_id', $organization->id)->first();

        return $profile instanceof AccountingProfile ? max(1, (int) $profile->fiscal_year_start_month) : 1;
    }

    private function journalCurrency(Organization $organization): CurrencyCode {
        $profile = AccountingProfile::query()->where('organization_id', $organization->id)->first();

        return $profile instanceof AccountingProfile ? $profile->base_currency : CurrencyCode::Euro;
    }

    /** Restbuchwert am Ende des Geschäftsjahres (vor dem Plan: AK, nach dem Plan: letzte Zeile). */
    private function bookValueAtYearEnd(FixedAsset $asset, int $fiscalYear, int $startMonth): ?Money {
        $value = $asset->acquisition_cost;
        foreach ($this->calculator->scheduleFor($asset, $startMonth) as $row) {
            if ($row->fiscalYear > $fiscalYear) {
                break;
            }
            $value = $row->bookValueEnd;
        }

        return $value;
    }

    private function assertSameOrganization(FixedAsset $asset): Organization {
        $organization = $this->currentOrganizationOrAbort();
        abort_unless((int) $asset->organization_id === (int) $organization->id, 404);

        return $organization;
    }

    /** Sonder-AfA § 7g erfassen (MVP-981). */
    public function specialForm(FixedAsset $fixedAsset): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerConfigure->value), 403);
        $this->assertSameOrganization($fixedAsset);
        $start = $this->service->acquisitionFiscalYear($fixedAsset);

        return view('finance.accounting._fixed_asset_special_dialog', [
            'fixedAsset' => $fixedAsset,
            'years' => range($start, $start + 4),
        ]);
    }

    public function storeSpecial(Request $request, FixedAsset $fixedAsset): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerConfigure->value), 403);
        $this->assertSameOrganization($fixedAsset);
        $data = $request->validate([
            'fiscal_year' => ['required', 'integer', 'between:1990,2100'],
            'depreciation_amount' => ['required', 'numeric', 'gt:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        /** @var \App\Models\Platform\User $user */
        $user = $request->user();
        $this->service->saveSpecialDepreciation($fixedAsset, (int) $data['fiscal_year'], (string) $data['depreciation_amount'], $data['note'] ?? null, $user);

        return back()->with('status', __('accounting.fixed_assets.flash.special_saved'));
    }

    public function destroySpecial(FixedAsset $fixedAsset, \App\Models\Accounting\FixedAssetSpecialDepreciation $special): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerConfigure->value), 403);
        $this->assertSameOrganization($fixedAsset);
        abort_unless($special->fixed_asset_id === $fixedAsset->id, 404);
        $this->service->removeSpecialDepreciation($special);

        return back()->with('status', __('accounting.fixed_assets.flash.special_removed'));
    }
}
