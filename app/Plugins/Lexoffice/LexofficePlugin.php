<?php
/*
 * Created on   : Fri May 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficePlugin.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\Lexoffice;

use APIToolkit\Exceptions\ApiException;
use App\Enums\Invoicing\InvoiceStatus;
use App\Enums\Numbering\NumberScope;
use App\Enums\User\Permission;
use App\Exceptions\UnmappableTaxCaseException;
use App\Models\Customer\Customer;
use App\Models\Integration\ExternalReference;
use App\Models\Inventory\StockDelivery;
use App\Models\Invoicing\Invoice;
use App\Models\Manufacturing\ManufacturingOrder;
use App\Models\Platform\{Organization, PluginSetting, User};
use App\Models\Project\ProjectTimeShortfall;
use App\Models\Supplier\Supplier;
use App\Models\Time\TimeEntry;
use App\Plugins\{AbstractPlugin, PluginHealth, PluginManager};
use App\Plugins\Contracts\{ContactNumberIssuer, ContactSyncer, ContributesWhileInactive, NavigationContributor, Plugin, PluginCapability, SlotRenderer, TimeExporter};
use App\Plugins\Lexoffice\Api\LexofficeClientFactory;
use App\Plugins\Lexoffice\Enums\LexwareFeature;
use App\Plugins\Lexoffice\Exceptions\{LexofficeApiBusyException, LexofficeNotConfiguredException};
use App\Plugins\Lexoffice\Models\{LexofficePostingCategory, LexofficeTimeVoucher};
use App\Plugins\Lexoffice\Services\{LexofficeIncomingInvoiceTarget, LexofficeService, LexofficeTaxConditions, LexofficeWebhookService};
use App\Plugins\Lexoffice\Tariff\LexwareTariffService;
use App\Plugins\Support\{ApiHealthProbe, PluginOrgContext};
use App\Services\Invoicing\{BillableTimeAggregator, FlatRateRepeats, OutgoingTaxCaseResolver, PlaceOfSupplyResolver, TargetTopUps};
use App\Services\Invoicing\Dto\{OutgoingTaxCase, TargetTopUpLine};
use App\Services\Stammdaten\ContactNumberAdopter;
use App\Support\Query\DateRange;
use App\Support\Sqid;
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\Enums\CurrencyCode;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB, Log};
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Lexoffice integration plugin.
 *
 * - Pushes workDiary customers as Lexoffice contacts (ContactSyncer)
 * - Aggregates billable time per customer + period and creates a Lexoffice
 *   sales invoice voucher representing the service transaction (TimeExporter)
 *
 * Mappings between local entities and Lexoffice ids are persisted in the
 * external_references table. The plugin id is "lexoffice".
 */
class LexofficePlugin extends AbstractPlugin implements \App\Plugins\Contracts\SupplierContactSyncer, \App\Plugins\Contracts\WritesDataDomains, ContactNumberIssuer, ContactSyncer, ContributesWhileInactive, NavigationContributor, SlotRenderer, TimeExporter {
    public const string ID = 'lexoffice';

    public const string SERVICE_PROVIDER = LexofficeServiceProvider::class;

    public const string EXT_TYPE_CONTACT = 'contact';

    public const string EXT_TYPE_VOUCHER = 'voucher';

    /** Gegenbeleg zu einer gepushten Auslage (MVP-802). */
    public const string EXT_TYPE_COUNTER_VOUCHER = 'counter_voucher';

    /** So lange weicht ein Lauf nach einer belegten API-Sperre aus, ohne je Kontakt erneut zu warten. */
    private const int API_BUSY_BACKOFF_SECONDS = 60;

    /** So lange kann ein Zeitbeleg ohne Antwort drüben noch entstehen; vorher fragt kein Lauf nach ihm. */
    private const int TIME_VOUCHER_OUTCOME_GRACE_SECONDS = 120;

    /** @var array<int, CarbonImmutable> Organisation → bis wann die API-Sperre als belegt gilt */
    private array $apiBusyUntil = [];

    public function name(): string {
        return 'Lexoffice';
    }

    public function version(): string {
        return '0.1.0';
    }

    public function schemaVersion(): string {
        // Noch keine Plugin-eigenen Migrations; wird beim ersten Schema-Wechsel hochgezogen.
        return '1.0.0';
    }

    public function healthCheck(): PluginHealth {
        // Per-Org-Plugin: der Healthcheck bindet je Organisation den Kontext; ohne Organisation gilt die Einzelplatz-Konfiguration.
        $organizationId = PluginOrgContext::currentId();

        return $this->withWebhookState($this->checkService(new LexofficeService($organizationId)), $organizationId);
    }

    /**
     * Webhook-Zustand (Welle 1.3): Ist ein URL-Token hinterlegt, müssen
     * drüben auch Subscriptions existieren — sonst laufen die Events ins
     * Leere und der geplante Sync ist die einzige Quelle.
     */
    private function withWebhookState(PluginHealth $health, ?int $organizationId): PluginHealth {
        $secret = LexofficeConfig::resolve($organizationId)['webhook_secret'];
        if (! $health->isOk() || ! is_string($secret) || $secret === '') {
            return $health;
        }

        try {
            $subscriptions = (new LexofficeWebhookService($organizationId))->subscriptions();
        } catch (Throwable) {
            // Zustand nicht ermittelbar (transient) — Ping war ok, kein Downgrade.
            return $health;
        }

        return $subscriptions === []
            ? PluginHealth::degraded(__('Lexoffice-Webhooks eingerichtet, aber keine aktiven Event-Subscriptions — lexoffice:webhooks ausführen.'), 'webhooks_missing')
            : $health;
    }

    /** Klassifiziert einen einzelnen /profile-Ping eines konkreten Service. */
    private function checkService(LexofficeService $service): PluginHealth {
        if (! $service->isConfigured()) {
            return PluginHealth::degraded(__('Lexoffice ist nicht konfiguriert.'));
        }

        return ApiHealthProbe::probe($this->name(), static fn () => $service->probe());
    }

    public function description(): string {
        return __('Synchronisiert Kunden mit Lexoffice und überträgt erfasste Zeiten als Beleg.');
    }

    public function isEnabled(): bool {
        // Wenn eine Organisation gebunden ist, entscheidet die DB; sonst Fallback auf config (Tests + Konsolen-Kontexte ohne Org).
        if (app()->bound('currentOrganization')) {
            $org = app('currentOrganization');
            if ($org instanceof Organization) {
                $row = PluginSetting::forOrganization($org->id, self::ID);
                if ($row->exists || ($row->enabled || ($row->settings['api_key'] ?? null) !== null)) {
                    return $row->enabled && app(LexofficeClientFactory::class)->isConfigured($org->id);
                }
            }
        }

        return (bool) config('plugins.lexoffice.enabled') && app(LexofficeClientFactory::class)->isConfigured(null);
    }

    public function capabilities(): array {
        return [
            PluginCapability::ContactSync,
            PluginCapability::TimeExport,
        ];
    }

    public function adminPanel(): ?array {
        return [
            'route' => 'admin.plugins.edit',
            'label' => __('Lexoffice-Einstellungen'),
            'icon' => 'cloud_sync',
        ];
    }

    public function settingsSchema(): array {
        return [
            ['key' => 'api_key', 'label' => __('API-Key'), 'type' => 'password', 'required' => true, 'help' => __('Public API-Token aus dem Lexoffice-Account.')],
            ['key' => 'base_url', 'label' => __('API-Basis-URL'), 'type' => 'text', 'default' => 'https://api.lexware.io/v1'],
            ['key' => 'default_currency', 'label' => __('Standardwährung'), 'type' => 'text', 'default' => 'EUR'],
            ['key' => 'default_tax_type', 'label' => __('Steuerart'), 'type' => 'select', 'options' => ['net' => 'net', 'gross' => 'gross'], 'default' => 'net'],
            ['key' => 'default_vat_rate', 'label' => __('Standard-USt %'), 'type' => 'text', 'default' => '19'],
            ['key' => 'match_policy', 'label' => __('Konflikt-Strategie'), 'type' => 'select', 'options' => [
                'lexoffice_wins' => __('Lexoffice gewinnt'),
                'local_wins' => __('Lokal gewinnt'),
                'manual_review' => __('Manuelle Prüfung'),
            ], 'default' => 'manual_review'],
            ['key' => 'create_missing_local', 'label' => __('Fehlende Kunden aus Lexoffice neu anlegen'), 'type' => 'boolean', 'default' => false],
            ['key' => 'request_interval', 'label' => __('Mindestabstand zwischen API-Anfragen in Sekunden (Lexoffice erlaubt 2 je Sekunde)'), 'type' => 'text', 'default' => '0.5'],
            ['key' => 'incoming_transfer', 'label' => __('lexoffice::incoming.settings.transfer'), 'type' => 'boolean', 'default' => false, 'help' => __('lexoffice::incoming.settings.transfer_help')],
            ['key' => 'incoming_default_category', 'label' => __('lexoffice::incoming.settings.incoming_category'), 'type' => 'select', 'options' => $this->postingCategoryOptions('outgo'), 'help' => __('lexoffice::incoming.settings.category_help')],
            ['key' => 'outgoing_default_category', 'label' => __('lexoffice::incoming.settings.outgoing_category'), 'type' => 'select', 'options' => $this->postingCategoryOptions('income')],
        ];
    }

    public function issuableNumberScopes(): array {
        return [NumberScope::Customer, NumberScope::Supplier];
    }

    /**
     * Kategorien aus dem Spiegel der gebundenen Organisation; ohne Organisation
     * (Konsole, Doctor) nur der leere Eintrag, sonst fiele der Bereich weg.
     *
     * @return array<string, string>
     */
    private function postingCategoryOptions(string $kind): array {
        $options = ['' => (string) __('lexoffice::incoming.settings.no_category')];
        if (! app()->bound('currentOrganization')) {
            return $options;
        }

        return $options + LexofficePostingCategory::query()
            ->where('kind', $kind)
            ->orderBy('group_name')
            ->orderBy('name')
            ->get(['external_id', 'name', 'group_name'])
            ->mapWithKeys(static fn (LexofficePostingCategory $c): array => [$c->external_id => $c->group_name !== null && $c->group_name !== '' ? $c->group_name . ' › ' . $c->name : $c->name])
            ->all();
    }

    public function pushContact(Customer $customer): string {
        \App\Services\Stammdaten\CollectiveContacts::assertPushable($customer);

        return $this->pushParty($customer);
    }

    /**
     * Pusht einen Lieferanten als Lexoffice-Kontakt (role=vendor). Gegenstück
     * zu {@see pushContact()} für {@see Supplier}, ohne den
     * ContactSyncer-Vertrag zu erweitern.
     */
    public function pushSupplierContact(Supplier $supplier): string {
        \App\Services\Stammdaten\CollectiveContacts::assertPushable($supplier);

        return $this->pushParty($supplier);
    }

    /**
     * Verknüpfter Kontakt über seine ID (MVP-1133); Referenz und Nummer
     * schreibt der Übernehmer, die Kundennummer nur bei Lexoffice-Vergabe.
     */
    private function pushParty(Customer|Supplier $party): string {
        $organizationId = (int) $party->organization_id;
        if (isset($this->apiBusyUntil[$organizationId]) && $this->apiBusyUntil[$organizationId]->isFuture()) {
            throw new LexofficeApiBusyException;
        }

        try {
            // Unter der API-Sperre der Organisation wie Sync-Läufe und Jobs: parallel zum stündlichen
            // Abgleich rissen beide zusammen das Anfragelimit (Befund 2026-10-17). Oberfläche und
            // Nachlauf warten nur kurz und weichen aus; der Nachlauf holt den Kontakt später nach.
            return Cache::lock(LexofficeConfig::apiLockKey($organizationId), 60)
                ->block(LexofficeConfig::API_LOCK_WAIT_SHORT, fn (): string => $this->transferParty($party));
        } catch (LockTimeoutException) {
            $this->apiBusyUntil[$organizationId] = CarbonImmutable::now()->addSeconds(self::API_BUSY_BACKOFF_SECONDS);

            throw new LexofficeApiBusyException;
        }
    }

    private function transferParty(Customer|Supplier $party): string {
        $linkedId = ExternalReference::query()
            ->forPlugin($party->organization_id, self::ID, self::EXT_TYPE_CONTACT)
            ->forReferenceable($party)
            ->value('external_id');

        $result = (new LexofficeService((int) $party->organization_id))->pushContact($party, $linkedId !== null ? (string) $linkedId : null);
        app(ContactNumberAdopter::class)->linked($party, self::ID, $result['id'], $result['number']);

        return $result['id'];
    }

    public function navigationItems(User $user): array {
        $connected = app(PluginManager::class)->enabled()->has(self::ID);
        $sales = [];
        if ($connected) {
            $sales[] = ['route' => 'lexoffice.articles.index', 'label' => __('Produkte & Leistungen'), 'icon' => 'inventory_2', 'modal' => false, 'matches' => ['lexoffice.articles.*']];
        }
        // Lexware-Ergänzungen (Feature 158) laufen auch ohne API-Schlüssel (Tarife S/M/L).
        if ($connected || app(LexwareTariffService::class)->profile()->localFeatures !== []) {
            $sales[] = ['route' => 'lexoffice.handover.index', 'label' => __('lexoffice::lexware.handover.title'), 'icon' => 'outbox', 'modal' => false, 'matches' => ['lexoffice.handover.*']];
        }
        $items = ['sales-billing' => $sales];
        // Tarifprofil: Einstieg in die Ergänzungen, deshalb ohne Verbindung sichtbar.
        if (\Illuminate\Support\Facades\Gate::forUser($user)->allows(Permission::FinanceConfig->value)) {
            $items['admin'] = [['route' => 'lexoffice.plan.index', 'label' => __('lexoffice::lexware.menu'), 'hint' => __('lexoffice::lexware.menu_hint'), 'icon' => 'tune', 'modal' => false, 'matches' => ['lexoffice.plan.*'], 'folder' => 'finance']];
        }

        return $items;
    }

    public function navigationMatches(): array {
        // Belegansichten gehören zum Belegfluss.
        return ['billing.feed' => ['lexoffice.vouchers.*']];
    }

    /**
     * View-Slot-Renderer. Wird vom Core über {@see \App\Plugins\PluginManager::renderSlot()}
     * aufgerufen; das Plugin entscheidet selbst, ob und welcher Button erscheinen soll.
     */
    public function renderActions(string $slot, mixed $context = null): ?string {
        $lexware = $this->renderLexwareSlot($slot, $context);
        if ($lexware !== null || ! app(PluginManager::class)->enabled()->has(self::ID)) {
            return $lexware;
        }

        if ($slot === 'customer-index.actions') {
            return view('lexoffice::customers._push_all')->render();
        }

        // Einstellungsdialog (gap-12): Beleg-Sync von Hand anstoßen — nur mit Recht und Zugangsdaten.
        if ($slot === 'plugin-settings.actions' && $context instanceof self) {
            $user = auth()->user();

            return $user instanceof User
                && $user->can(Permission::VoucherLexofficeSync->value)
                && app(LexofficeClientFactory::class)->isConfigured($user->organization_id)
                ? view('lexoffice::admin._voucher_sync')->render()
                : null;
        }

        if (($slot === 'customer-show.panels' && $context instanceof Customer) || ($slot === 'supplier-show.panels' && $context instanceof Supplier)) {
            $contactRef = ExternalReference::query()
                ->forPlugin((int) $context->organization_id, self::ID, self::EXT_TYPE_CONTACT)
                ->forReferenceable($context)
                ->first();

            $categoryRef = ExternalReference::query()
                ->forPlugin((int) $context->organization_id, self::ID, LexofficeIncomingInvoiceTarget::EXT_TYPE_POSTING_CATEGORY)
                ->forReferenceable($context)
                ->first();
            $categories = LexofficePostingCategory::query()
                ->where('kind', $context instanceof Customer ? 'income' : 'outgo')
                ->orderBy('group_name')
                ->orderBy('name')
                ->get(['external_id', 'name', 'group_name']);

            return $context instanceof Customer
                ? view('lexoffice::customers._panel', [
                    'customer' => $context,
                    'contactRef' => $contactRef,
                    'categoryRef' => $categoryRef,
                    'categories' => $categories,
                    // Zeitbelege hängen an ihrem Belegdatensatz (MVP-1856), der Kunde steht dort.
                    'voucherRefs' => ExternalReference::query()
                        ->forPlugin((int) $context->organization_id, self::ID, self::EXT_TYPE_VOUCHER)
                        ->forReferenceableType(LexofficeTimeVoucher::class)
                        ->whereIn('referenceable_id', LexofficeTimeVoucher::query()->forCustomer($context)->select('id'))
                        ->orderByDesc('synced_at')
                        ->orderByDesc('id')
                        ->limit(10)
                        ->get(),
                    'openVouchers' => LexofficeTimeVoucher::query()->forCustomer($context)->whereNull('completed_at')->orderBy('id')->get(),
                ])->render()
                : view('lexoffice::suppliers._panel', ['supplier' => $context, 'contactRef' => $contactRef, 'categoryRef' => $categoryRef, 'categories' => $categories])->render();
        }

        // Fertigung (MVP-1040): Angebot/AB am Auftrag mit Kunde, Lieferschein je Auslieferung.
        if ($slot === 'manufacturing-show.actions' && $context instanceof ManufacturingOrder) {
            return $context->customer_id !== null ? view('lexoffice::manufacturing._actions', ['order' => $context])->render() : null;
        }
        if ($slot === 'manufacturing-delivery.actions' && $context instanceof StockDelivery && $context->facturation_target === self::ID) {
            return trim(view('lexoffice::manufacturing._delivery', [
                'delivery' => $context,
                'orderKey' => Sqid::encode(ManufacturingOrder::class, (int) $context->manufacturing_order_id),
                'canPush' => auth()->user()?->can(Permission::InventoryPost->value) ?? false,
            ])->render()) ?: null;
        }

        return null;
    }

    /** Lexware-Ergänzungen (Feature 158) gelten auch ohne API-Schlüssel. */
    private function renderLexwareSlot(string $slot, mixed $context): ?string {
        if (! $context instanceof Invoice && $slot !== 'invoice-schedule-index.notice') {
            return null;
        }
        $profile = app(LexwareTariffService::class)->profile();

        return match (true) {
            $slot === 'invoice-show.badges', $slot === 'invoice-schedule-run.badges' => trim(view('lexoffice::handover._badge', ['invoice' => $context])->render()) ?: null,
            $slot === 'invoice-show.exports' => $profile->localFeatures !== [] && $context instanceof Invoice && $context->status !== InvoiceStatus::Draft
                && (auth()->user()?->can(Permission::InvoiceExport->value) ?? false)
                ? view('lexoffice::handover._export_one', ['invoice' => $context])->render()
                : null,
            $slot === 'invoice-schedule-index.notice' => $profile->isLocallyActive(LexwareFeature::RecurringInvoices)
                ? view('lexoffice::handover._schedules_notice', ['plan' => $profile->effectivePlan()->label()])->render()
                : null,
            default => null,
        };
    }

    public function exportCustomerTime(Customer $customer, CarbonImmutable $from, CarbonImmutable $to): array {
        // Ein Beleg je Kunde zur Zeit: Zwei Läufe sendeten sonst dieselben Zeiten und Auffüllungen zweimal.
        return Cache::lock('lexoffice:time-voucher:' . $customer->getKey(), 300)
            ->block(LexofficeConfig::API_LOCK_WAIT_SHORT, fn (): array => $this->exportCustomerTimeLocked($customer, $from, $to));
    }

    /** @return array{external_id: string, external_type: string, payload?: array<string, mixed>, warnings?: list<string>} */
    private function exportCustomerTimeLocked(Customer $customer, CarbonImmutable $from, CarbonImmutable $to): array {
        $service = new LexofficeService((int) $customer->organization_id);
        // Zuerst der offene Beleg: Seine Zeiten gelten sonst als nicht übertragen und gingen erneut hinaus (MVP-1856).
        $finished = $this->finishOpenTimeVouchers($customer, $service);

        $period = ['from' => $from, 'to' => $to];
        [$entries, $topUpLines] = $this->openTimeVoucherWork($customer, $from, $to);

        if ($entries->isEmpty() && $topUpLines->isEmpty()) {
            return $finished ?? [
                'external_id' => '',
                'external_type' => self::EXT_TYPE_VOUCHER,
                'payload' => ['skipped' => true, 'reason' => 'no billable entries'],
            ];
        }
        $taxCase = $this->timeVoucherTaxCase($customer, $entries, $topUpLines, $to);
        // Vor dem Verbrauch der Zeiten: Aufträge, die erneut eine Pauschale erhalten (MVP-1850).
        $flatRepeats = app(FlatRateRepeats::class)->orderTitles(app(BillableTimeAggregator::class)->aggregate($entries, $customer->organization));

        $contactRef = ExternalReference::query()
            ->forPlugin($customer->organization_id, self::ID, self::EXT_TYPE_CONTACT)
            ->forReferenceable($customer)
            ->first();

        $contactExternalId = $contactRef !== null ? $contactRef->external_id : $this->pushContact($customer);

        // Lexware verlangt eine Belegnummer (MVP-1723): Kunde, Leistungsende und laufende Nummer der Zeitbelege des Kunden.
        $previous = LexofficeTimeVoucher::query()->forCustomer($customer)->count();
        $voucherNumber = sprintf('ZE-%s-%s-%d', trim((string) $customer->number) !== '' ? trim((string) $customer->number) : $customer->sqid, $to->format('Ymd'), $previous + 1);
        $payload = $service->timeVoucherPayload($customer, $entries, $from, $to, $contactExternalId, $taxCase, $voucherNumber, $topUpLines);

        // Vor dem Aufruf festgehalten (MVP-1856): Scheitert danach etwas, bleibt sichtbar, welche Zeiten unterwegs waren.
        $voucher = LexofficeTimeVoucher::create([
            'organization_id' => $customer->organization_id,
            'customer_id' => $customer->getKey(),
            'voucher_number' => $voucherNumber,
            'service_starts_on' => $from->toDateString(),
            'service_ends_on' => $to->toDateString(),
            'time_entry_ids' => array_map(intval(...), $entries->modelKeys()),
            'shortfall_ids' => $topUpLines->map(static fn (TargetTopUpLine $line): int => (int) $line->shortfall->id)->values()->all(),
        ]);

        try {
            $externalId = $service->sendTimeVoucher($payload);
        } catch (Throwable $e) {
            if (self::timeVoucherNotCreated($e)) {
                $voucher->delete();

                throw $e;
            }

            throw new RuntimeException((string) __('lexoffice::finance.time_voucher.outcome_unclear', ['number' => $voucherNumber]), 0, $e);
        }

        // Allein und zuerst: Mit der Beleg-ID schließt der nächste Lauf ab, ohne Lexoffice zu fragen.
        $voucher->update(['external_id' => $externalId]);
        $voucherRef = $this->completeTimeVoucher($customer, $voucher, $entries, $topUpLines, $period, $payload);

        return [
            'external_id' => $voucherRef->external_id,
            'external_type' => self::EXT_TYPE_VOUCHER,
            'payload' => $payload,
            'warnings' => $flatRepeats === [] ? [] : [trans_choice('lexoffice::finance.time_voucher.flat_repeat', count($flatRepeats), ['count' => count($flatRepeats), 'orders' => implode(', ', $flatRepeats)])],
        ];
    }

    /**
     * Was der nächste Zeitbeleg des Zeitraums trüge: offene abrechenbare Zeiten und die Auffüllung auf das
     * Projekt-Soll wie Rechnungslauf und Übergabe (MVP-1733) — dieselben Befunde, derselbe Preis.
     *
     * @param  list<int>  $exceptEntryIds  Zeiten eines noch offenen Belegs (nur Vorschau)
     * @param  list<int>  $exceptShortfallIds
     * @return array{0: EloquentCollection<int, TimeEntry>, 1: Collection<int, TargetTopUpLine>}
     */
    private function openTimeVoucherWork(Customer $customer, CarbonImmutable $from, CarbonImmutable $to, array $exceptEntryIds = [], array $exceptShortfallIds = []): array {
        $entries = TimeEntry::query()
            ->whereHas('project', fn($q) => $q->where('customer_id', $customer->id))
            ->whereBetween('date', DateRange::days($from, $to))
            ->where('billable', true)
            ->where('exported', false)
            ->when($exceptEntryIds !== [], fn($q) => $q->whereNotIn('id', $exceptEntryIds))
            ->with('project')
            ->get();

        $topUps = app(TargetTopUps::class);
        $shortfalls = $topUps->openQuery($customer, ['from' => $from, 'to' => $to])
            ->when($exceptShortfallIds !== [], fn($q) => $q->whereNotIn('id', $exceptShortfallIds))
            ->orderBy('date')->orderBy('user_id')->get();

        return [$entries, $topUps->lines($shortfalls, $customer, $customer->organization)];
    }

    /**
     * Vorschau des Zeitbelegs (MVP-1864): dieselbe Auswahl und dieselbe Rechnung wie {@see exportCustomerTime()},
     * ohne Aufruf und ohne zu schreiben. Zeiten eines noch offenen Belegs stehen nicht darin — die Übertragung
     * schließt ihn zuerst ab.
     *
     * @return array{
     *   lines: list<array{project_id: int|null, project: string|null, kind: string|null, order: string|null, top_up: string|null, flat: bool, quantity: float, minutes: int, unit_price: float, net: \CommonToolkit\ValueObjects\Money, vat_rate: float}>,
     *   totals: array{entries: int, minutes: int, net: float, tax: float, gross: float},
     *   flat_repeats: list<string>,
     *   blocked: string|null,
     *   open: EloquentCollection<int, LexofficeTimeVoucher>
     * }
     */
    public function previewCustomerTime(Customer $customer, CarbonImmutable $from, CarbonImmutable $to): array {
        $open = LexofficeTimeVoucher::query()->forCustomer($customer)->whereNull('completed_at')->orderBy('id')->get();
        [$entries, $topUpLines] = $this->openTimeVoucherWork(
            $customer,
            $from,
            $to,
            array_values(array_map(intval(...), $open->flatMap(static fn (LexofficeTimeVoucher $voucher): array => $voucher->time_entry_ids ?? [])->all())),
            array_values(array_map(intval(...), $open->flatMap(static fn (LexofficeTimeVoucher $voucher): array => $voucher->shortfall_ids ?? [])->all())),
        );
        $preview = [
            'lines' => [],
            'totals' => ['entries' => $entries->count(), 'minutes' => 0, 'net' => 0.0, 'tax' => 0.0, 'gross' => 0.0],
            'flat_repeats' => [],
            'blocked' => null,
            'open' => $open,
        ];
        if ($entries->isEmpty() && $topUpLines->isEmpty()) {
            return $preview;
        }

        try {
            $taxCase = $this->timeVoucherTaxCase($customer, $entries, $topUpLines, $to);
        } catch (UnmappableTaxCaseException $e) {
            return ['blocked' => $e->getMessage()] + $preview;
        }
        $service = new LexofficeService((int) $customer->organization_id);
        // Die Summen kommen aus der Nutzlast selbst: Was hier steht, geht hinaus.
        $payload = $service->timeVoucherPayload($customer, $entries, $from, $to, null, $taxCase, '', $topUpLines);
        $preview['lines'] = $service->timeVoucherLines($customer, $entries, $taxCase, $topUpLines);
        $preview['totals'] = [
            'entries' => $entries->count(),
            'minutes' => (int) array_sum(array_map(static fn (array $line): int => $line['flat'] ? 0 : $line['minutes'], $preview['lines'])),
            'net' => round((float) $payload['totalGrossAmount'] - (float) $payload['totalTaxAmount'], 2),
            'tax' => (float) $payload['totalTaxAmount'],
            'gross' => (float) $payload['totalGrossAmount'],
        ];
        $preview['flat_repeats'] = app(FlatRateRepeats::class)->orderTitles(app(BillableTimeAggregator::class)->aggregate($entries, $customer->organization));

        return $preview;
    }

    /**
     * Offene Zeitbelege des Kunden abschließen (MVP-1856). Mit Beleg-ID fehlt
     * nur die Übernahme; ohne sie entscheidet Lexoffice über die Belegnummer:
     * gefunden wird übernommen, unbekannt verworfen — die Zeiten gehen dann
     * mit dem nächsten Beleg.
     *
     * @return array{external_id: string, external_type: string, payload: array<string, mixed>}|null zuletzt abgeschlossener Beleg
     */
    private function finishOpenTimeVouchers(Customer $customer, LexofficeService $service): ?array {
        $finished = null;
        $open = LexofficeTimeVoucher::query()->forCustomer($customer)->whereNull('completed_at')->orderBy('id')->get();
        foreach ($open as $voucher) {
            if ($voucher->external_id === null) {
                // Eine Anfrage ohne Antwort kann drüben noch laufen: erst nach der Frist nachsehen.
                if ($voucher->created_at === null || $voucher->created_at->gt(now()->subSeconds(self::TIME_VOUCHER_OUTCOME_GRACE_SECONDS))) {
                    throw new RuntimeException((string) __('lexoffice::finance.time_voucher.outcome_unclear', ['number' => $voucher->voucher_number]));
                }
                $externalId = $service->findVoucherIdByNumber((string) $voucher->voucher_number);
                if ($externalId === null) {
                    $voucher->delete();

                    continue;
                }
                $voucher->update(['external_id' => $externalId]);
            }

            $entries = TimeEntry::query()->whereIn('id', $voucher->time_entry_ids ?? [])->with('project')->get();
            $topUps = app(TargetTopUps::class);
            $topUpLines = $topUps->lines(
                ProjectTimeShortfall::query()->whereIn('id', $voucher->shortfall_ids ?? [])->orderBy('date')->orderBy('user_id')->get(),
                $customer,
                $customer->organization,
            );
            $payload = ['voucherNumber' => $voucher->voucher_number, 'resumed' => true];
            $reference = $this->completeTimeVoucher($customer, $voucher, $entries, $topUpLines, ['from' => $voucher->service_starts_on, 'to' => $voucher->service_ends_on], $payload);
            $finished = ['external_id' => $reference->external_id, 'external_type' => self::EXT_TYPE_VOUCHER, 'payload' => $payload];
        }

        return $finished;
    }

    /**
     * Übernahme eines in Lexoffice angelegten Belegs in einem Zug: Referenz am
     * Belegdatensatz, Zeiten als übertragen, Auffüllungen und Pauschal-Befunde.
     * Bricht etwas ab, bleibt der Beleg offen und der nächste Lauf wiederholt alles.
     *
     * @param  EloquentCollection<int, TimeEntry>  $entries
     * @param  Collection<int, TargetTopUpLine>  $topUpLines
     * @param  array{from?: string|CarbonInterface|null, to?: string|CarbonInterface|null}  $period
     * @param  array<string, mixed>  $payload
     */
    private function completeTimeVoucher(Customer $customer, LexofficeTimeVoucher $voucher, EloquentCollection $entries, Collection $topUpLines, array $period, array $payload): ExternalReference {
        return DB::transaction(function () use ($customer, $voucher, $entries, $topUpLines, $period, $payload): ExternalReference {
            $voucherRef = ExternalReference::create([
                'organization_id' => $customer->organization_id,
                'plugin_id' => self::ID,
                'external_type' => self::EXT_TYPE_VOUCHER,
                'referenceable_type' => $voucher->getMorphClass(),
                'referenceable_id' => $voucher->getKey(),
                'external_id' => $voucher->external_id,
                'payload' => $payload,
                'synced_at' => now(),
            ]);

            // Mark exported so the same entries are not transmitted twice.
            TimeEntry::query()
                ->whereIn('id', $entries->pluck('id'))
                ->update(['exported' => true]);

            $topUps = app(TargetTopUps::class);
            $conflicts = $topUps->markBilledByVoucher($topUpLines, $voucherRef);
            if ($conflicts !== []) {
                // Der Beleg ist schon in Lexoffice: Die Auffüllung dort prüfen, sie ist anderweitig berechnet oder erledigt.
                Log::warning('Lexoffice time voucher: top-up meanwhile billed or resolved elsewhere', ['external_reference_id' => $voucherRef->id, 'shortfall_ids' => $conflicts]);
            }

            // Pauschal abgerechnete Projekte: Der Beleg schließt ihren Soll-Befund wie der Rechnungslauf (MVP-1716).
            $topUps->settleFlatRateByVoucher($customer, $period, $entries, $voucherRef);
            $voucher->update(['completed_at' => now()]);

            return $voucherRef;
        });
    }

    /** Lexoffice hat den Beleg sicher nicht angelegt: nichts gesendet oder mit 4xx abgelehnt. */
    private static function timeVoucherNotCreated(Throwable $e): bool {
        return $e instanceof InvalidArgumentException
            || $e instanceof LexofficeNotConfiguredException
            || ($e instanceof ApiException && $e->getCode() >= 400 && $e->getCode() < 500 && $e->getCode() !== 408);
    }

    /**
     * Steuerfall des Belegs aus Zeiten (MVP-1712, MVP-1723): wie die übrigen
     * Wege aus Kunde und Leistungsort der Zeiten, Auffüllungen über die
     * Leistung ihres Projekts (wie `TransferTaxCases`). Der Beleg trägt ihn als
     * Buchungskategorie; ein Fall ohne Kategorie, mehrere Fälle oder eine
     * Fremdwährung sperren vor dem ersten Aufruf.
     *
     * @param  EloquentCollection<int, TimeEntry>  $entries
     * @param  iterable<TargetTopUpLine>  $topUpLines
     *
     * @throws UnmappableTaxCaseException
     */
    private function timeVoucherTaxCase(Customer $customer, EloquentCollection $entries, iterable $topUpLines, CarbonImmutable $to): OutgoingTaxCase {
        $organization = $customer->organization ?? throw new \LogicException('Kunde ohne Organisation.');
        if ($customer->currency !== CurrencyCode::Euro) {
            throw new UnmappableTaxCaseException((string) __('lexoffice::finance.tax_case.time_voucher_currency', ['currency' => $customer->currency->value]));
        }
        $places = [];
        foreach ($entries as $entry) {
            $place = app(PlaceOfSupplyResolver::class)->forTimeEntry($organization, $entry);
            $places[$place->key()] = $place;
        }
        foreach ($topUpLines as $line) {
            $place = app(PlaceOfSupplyResolver::class)->forProject($organization, $line->shortfall->project);
            $places[$place->key()] = $place;
        }
        $cases = app(OutgoingTaxCaseResolver::class)->forPlaces($organization, $customer, $to, false, array_values($places));
        if (count($cases) !== 1) {
            throw new UnmappableTaxCaseException((string) __('lexoffice::finance.tax_case.time_voucher_mixed', [
                'case' => implode(', ', array_map(static fn (OutgoingTaxCase $case): string => $case->case->label(), $cases)),
            ]));
        }
        LexofficeTaxConditions::voucherCategory($cases[0]);

        return $cases[0];
    }

    /** Datenführerschaft (MVP-1592): Kontakt-Rückweg schreibt Kunden und Lieferanten. */
    public function dataDomains(): array {
        return [\App\Enums\Integration\DataDomain::Customers];
    }
}
