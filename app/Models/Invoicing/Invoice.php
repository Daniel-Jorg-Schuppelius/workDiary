<?php
/*
 * Created on   : Fri May 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Invoice.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Invoicing;

use App\Casts\{MoneyCast, PercentageCast};
use App\Enums\Invoicing\{DunningBlockKind, InvoiceDeliveryFormat, InvoiceStatus, TextBlockDocument};
use App\Enums\Numbering\NumberScope;
use App\Models\Accounting\AccountingProfile;
use App\Models\Classification\Tag;
use App\Models\Concerns\{Auditable, BelongsToOrganization, DisclosesLabourCosts, HasDocumentTexts, HasSqid};
use App\Models\Contracts\{DocumentTextHolder, HasDocumentLines, SupportingDocumentCarrier};
use App\Models\Customer\{Customer, ForeignCustomer};
use App\Models\Document\{Document, DocumentDispatch};
use App\Models\Gaeb\BillOfQuantity;
use App\Models\Material\Material;
use App\Models\Platform\{Organization, User};
use App\Models\Project\Project;
use App\Models\Sales\Lead;
use App\Models\Scopes\OrganizationScope;
use App\Services\Billing\DocumentTotalsCalculator;
use App\Services\Billing\Dto\DocumentTotalsContext;
use App\Settings\SettingsRegistry;
use App\Support\Tz;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Database\Eloquent\{Collection, Model};
use Illuminate\Database\Eloquent\Factories\{Factory, HasFactory};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, MorphMany};
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $organization_id
 * @property int $customer_id
 * @property int|null $project_id
 * @property int|null $bill_of_quantity_id
 * @property bool|null $is_labour_cost_disclosed
 * @property int|null $foreign_customer_id
 * @property string $number
 * @property string|null $external_number
 * @property string $number_source
 * @property InvoiceDeliveryFormat $delivery_format
 * @property string|null $buyer_reference
 * @property array<string, mixed>|null $import_metadata
 * @property InvoiceStatus $status
 * @property string $type
 * @property string $category
 * @property int|null $parent_invoice_id
 * @property Carbon|null $issued_on
 * @property string|null $reason_kind
 * @property Carbon|null $due_on
 * @property Carbon|null $paid_on
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property Carbon|null $sent_at
 * @property int $sent_count
 * @property int $dunning_level
 * @property Carbon|null $dunned_at
 * @property Carbon|null $dunning_blocked_at
 * @property string|null $dunning_block_reason
 * @property DunningBlockKind|null $dunning_block_kind
 * @property CurrencyCode $currency
 * @property Money|null $subtotal
 * @property \CommonToolkit\ValueObjects\Percentage|null $tax_rate
 * @property string|null $property_country Land des Grundstücks (MVP-1706); leer = Einsatzort des Auftrags bzw. Inland
 * @property Money|null $tax_amount
 * @property Money|null $total
 * @property \CommonToolkit\ValueObjects\Percentage|null $discount_percent
 * @property Money|null $discount_amount
 * @property \CommonToolkit\ValueObjects\Percentage|null $skonto_percent
 * @property int|null $skonto_days
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $sales_user_id
 * @property int|null $sales_agent_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, InvoiceItem> $items
 * @property-read Customer $customer
 * @property-read Project|null $project
 * @property-read Invoice|null $parent
 * @property-read Collection<int, Invoice> $creditNotes
 *
 * @phpstan-import-type Totals from \App\Services\Billing\DocumentTotalsCalculator
 * @phpstan-import-type Buyer from \App\Services\Invoicing\InvoicePartySnapshot
 */
class Invoice extends Model implements DocumentTextHolder, HasDocumentLines, SupportingDocumentCarrier {
    use Auditable;
    use BelongsToOrganization;
    use DisclosesLabourCosts;
    use HasDocumentTexts;

    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasSqid;

    public const string TYPE_INVOICE = 'invoice';

    public const string TYPE_CREDIT_NOTE = 'credit_note';

    public const string TYPE_CANCELLATION = 'cancellation';

    public const string TYPE_DOWN_PAYMENT = 'down_payment';

    public const string TYPE_PARTIAL = 'partial';

    public const string TYPE_FINAL = 'final';

    public const string TYPE_PROFORMA = 'proforma';

    // Feature 098: monatliche Pauschale eines Retainer-Kunden, die an das
    // führende Buchhaltungsprogramm (Lexoffice) übergeben wird. Bewusst KEIN
    // TYPE_DOWN_PAYMENT: keine §14-Abs.-5-Anrechnung, kein lokaler Nummernkreis
    // (Lexoffice finalisiert), aus Bank-Reko/DATEV/Umsatzreport ausgeschlossen.
    public const string TYPE_RETAINER = 'retainer';

    /** Zahlungsziel, wenn weder Beleg, Kunde noch Organisation eines nennen. */
    public const int DEFAULT_PAYMENT_TERMS_DAYS = 14;

    public const string CATEGORY_SERVICE = 'service';

    public const string CATEGORY_MATERIAL = 'material';

    /** @var array<int, string> */
    public const array CATEGORIES = [self::CATEGORY_SERVICE, self::CATEGORY_MATERIAL];

    /** @var array<int, string> */
    public const array TYPES = [self::TYPE_INVOICE, self::TYPE_CREDIT_NOTE, self::TYPE_CANCELLATION, self::TYPE_DOWN_PAYMENT, self::TYPE_PARTIAL, self::TYPE_FINAL, self::TYPE_PROFORMA, self::TYPE_RETAINER];

    /**
     * Belege, auf die der Kunde zahlt. Die Pauschale eines Retainer-Kunden
     * rechnet das führende Programm ab, sie gehört nicht in den Bankabgleich.
     *
     * @var list<string>
     */
    public const array RECEIVABLE_TYPES = [self::TYPE_INVOICE, self::TYPE_DOWN_PAYMENT, self::TYPE_PARTIAL, self::TYPE_FINAL];

    /** Ausgestellt und nicht storniert. */
    public const array ISSUED_STATUSES = [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid, InvoiceStatus::Paid];

    /**
     * Ohne Umsatz (MVP-1114). Alle übrigen ausgestellten Belege zählen als
     * fakturiert: Gutschrift und Storno mit negativen Summen, die
     * Schlussrechnung zieht Abschläge als Minusposition ab.
     *
     * @var list<string>
     */
    public const array NON_REVENUE_TYPES = [self::TYPE_PROFORMA];

    /**
     * Nach der Ausstellung fachlich unveränderlich (MVP-162) — nur diese
     * Felder dürfen sich über normale save()-Wege noch ändern.
     * (saveQuietly interner Abgleichspfade umgeht den Guard bewusst.)
     */
    /**
     * Inhalt, den eine Freigabe (`invoicing.require_approval`) prüft: Ändert
     * sich eines dieser Felder am freigegebenen Entwurf, ist die Freigabe
     * hinfällig (MVP-1624). Positionen meldet {@see InvoiceItem} selbst.
     */
    public const array APPROVED_CONTENT = [
        'customer_id', 'foreign_customer_id', 'project_id', 'type', 'category', 'currency',
        'issued_on', 'due_on', 'payment_terms_days', 'tax_rate', 'is_reverse_charge', 'property_country', 'is_labour_cost_disclosed',
        'subtotal', 'tax_amount', 'total', 'tax_breakdown', 'discount_percent', 'discount_amount',
        'skonto_percent', 'skonto_days', 'notes', 'intro_text', 'closing_text', 'terms', 'buyer_reference',
    ];

    public const array MUTABLE_AFTER_ISSUE = [
        'status',
        'paid_on',
        'sent_at',
        'sent_count',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'external_number',
        'number_source',
        'updated_at',
        'dunning_level',
        'dunned_at', // Mahnstatus ist Lifecycle, kein Beleginhalt
        'dunning_blocked_at', // Mahnsperre ist Lifecycle (MVP-691)
        'dunning_block_reason', // Grund der Mahnsperre (MVP-874)
        'dunning_block_kind', // Herkunft der Mahnsperre (MVP-2031)
        'objection_at',
        'objection_note', // Widerspruch (§ 14 Abs. 2 UStG) ist Lifecycle
        // Vertriebszuordnung (Feature 146) ist kein Beleginhalt: sie steht in
        // keiner Belegdarstellung und darf auch nachträglich korrigiert werden.
        'sales_user_id',
        'sales_agent_id',
    ];

    protected $fillable = [
        'organization_id',
        'customer_id',
        'project_id',
        'foreign_customer_id',
        'bill_of_quantity_id',
        'number',
        'external_number',
        'number_source',
        'delivery_format',
        'buyer_reference',
        'import_metadata',
        'status',
        'type',
        'category',
        'parent_invoice_id',
        'issued_on',
        'reason_kind',
        'due_on',
        'paid_on',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'sent_at',
        'sent_count',
        'currency',
        'subtotal',
        'discount_percent',
        'discount_amount',
        'tax_rate',
        'is_reverse_charge',
        'property_country',
        'is_labour_cost_disclosed',
        'tax_amount',
        'total',
        'tax_context',
        'notes',
        'created_by',
        'party_snapshot',
        'tax_breakdown',
        'payment_terms_days',
        'skonto_percent',
        'skonto_days',
        'approved_at',
        'approved_by',
        'dunning_level',
        'dunned_at',
        'dunning_blocked_at',
        'dunning_block_reason',
        'dunning_block_kind',
        'objection_at',
        'objection_note',
        'quote_id',
        // Vertriebszuordnung fuer die Provisionsabrechnung (Feature 146).
        'sales_user_id',
        'sales_agent_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'currency' => CurrencyCode::class,
        'status' => InvoiceStatus::class,
        'delivery_format' => InvoiceDeliveryFormat::class,
        'import_metadata' => 'array',
        'is_reverse_charge' => 'boolean',
        'is_labour_cost_disclosed' => 'boolean',
        'party_snapshot' => 'array',
        'tax_breakdown' => 'array',
        'approved_at' => 'datetime',
        'dunned_at' => 'datetime',
        'dunning_blocked_at' => 'datetime',
        'dunning_block_kind' => DunningBlockKind::class,
        'objection_at' => 'datetime',
        'issued_on' => 'date',
        'due_on' => 'date',
        'paid_on' => 'date',
        'cancelled_at' => 'datetime',
        'sent_at' => 'datetime',
        'sent_count' => 'integer',
        'subtotal' => MoneyCast::class . ':currency',
        'discount_percent' => PercentageCast::class . ':2',
        'discount_amount' => MoneyCast::class . ':currency',
        'tax_rate' => PercentageCast::class . ':2',
        'tax_amount' => MoneyCast::class . ':currency',
        'total' => MoneyCast::class . ':currency',
        'tax_context' => 'array',
        'skonto_percent' => PercentageCast::class . ':2',
        'skonto_days' => 'integer',
    ];

    /**
     * Sicherheitseinbehalte (Feature 113, MVP-602).
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\Invoicing\InvoiceRetention, $this>
     */
    public function retentions(): \Illuminate\Database\Eloquent\Relations\HasMany {
        return $this->hasMany(\App\Models\Invoicing\InvoiceRetention::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<BillOfQuantity, $this> */
    public function billOfQuantity(): BelongsTo {
        return $this->belongsTo(BillOfQuantity::class);
    }

    /** @return BelongsTo<ForeignCustomer, $this> */
    public function foreignCustomer(): BelongsTo {
        return $this->belongsTo(ForeignCustomer::class);
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * Rechnungsbegründende Unterlagen (BG-24, Feature 196) in Ausgabereihenfolge.
     *
     * @return HasMany<InvoiceSupportingDocument, $this>
     */
    public function supportingDocuments(): HasMany {
        return $this->hasMany(InvoiceSupportingDocument::class)->orderBy('position')->orderBy('id');
    }

    public function supportingReferenceNumber(): string {
        return (string) $this->number;
    }

    /** Unterlagen entstehen nur am Entwurf; die Ausstellung friert sie ein. */
    public function supportingDocumentsLockedReason(): ?string {
        return $this->status === InvoiceStatus::Draft ? null : (string) __('invoicing.supporting_documents.error.not_draft');
    }

    public function carrierOrganizationId(): int {
        return (int) $this->organization_id;
    }

    public function carrierCustomer(): ?\App\Models\Customer\Customer {
        return $this->customer;
    }

    public function carrierOrganization(): ?\App\Models\Platform\Organization {
        return $this->organization;
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function items(): HasMany {
        return $this->hasMany(InvoiceItem::class)->orderBy('position');
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function lines(): HasMany {
        return $this->items();
    }

    /**
     * Positionen mit Betrag, ohne Titel und Text (MVP-1054) — für alles, was
     * Zeilen einzeln weitergibt (E-Rechnung, Übergaben, Leerprüfung).
     *
     * @return Collection<int, InvoiceItem>
     */
    public function pricedItems(): Collection {
        return $this->items->filter(fn (InvoiceItem $item): bool => $item->lineKind()->isPriced())->values();
    }

    /** @return BelongsTo<Invoice, $this> */
    public function parent(): BelongsTo {
        return $this->belongsTo(Invoice::class, 'parent_invoice_id');
    }

    /** @return HasMany<Invoice, $this> */
    public function creditNotes(): HasMany {
        return $this->hasMany(Invoice::class, 'parent_invoice_id')
            ->where('type', self::TYPE_CREDIT_NOTE);
    }

    /** @return HasMany<DocumentDispatch, $this> */
    public function dispatches(): HasMany {
        return $this->hasMany(DocumentDispatch::class)->orderByDesc('created_at');
    }

    /**
     * Nachfragen des Kunden aus E-Mails (Feature 166, MVP-1202).
     *
     * @return HasMany<InvoiceInquiry, $this>
     */
    public function inquiries(): HasMany {
        return $this->hasMany(InvoiceInquiry::class)->orderByDesc('received_at');
    }

    /**
     * Manuell zugeordnete Vertriebsperson (Feature 146). `null` = die
     * Zuordnung kommt aus der Lead-Pipeline oder es gibt keine.
     *
     * @return BelongsTo<User, $this>
     */
    public function salesUser(): BelongsTo {
        return $this->belongsTo(User::class, 'sales_user_id');
    }

    /** @return BelongsTo<\App\Models\Sales\CommissionAgent, $this> */
    public function salesAgent(): BelongsTo {
        return $this->belongsTo(\App\Models\Sales\CommissionAgent::class, 'sales_agent_id');
    }

    /** @return HasMany<\App\Models\Sales\InvoiceCommission, $this> */
    public function commissions(): HasMany {
        return $this->hasMany(\App\Models\Sales\InvoiceCommission::class, 'invoice_id');
    }

    /**
     * Summen inkl. Steueraufriss (MVP-162) und Rabatten (MVP-416): Positionen
     * MIT eigenem tax_rate werden je Satz gruppiert; ein Belegrabatt wird
     * anteilig je Satz zugeordnet (größter Rest), Steuer auf die rabattierte
     * Basis, Rundung PRO SATZ (§ 14 UStG-üblich). `subtotal` ist das Netto
     * NACH allen Rabatten (total = subtotal + tax bleibt für alle Konsumenten
     * gültig); die Positionssumme davor liefert {@see lineSubtotal()}.
     */
    public function recalculate(): void {
        $totals = $this->documentTotals();

        $breakdown = [];
        foreach ($totals['by_rate'] as $group) {
            $breakdown[] = [
                'rate' => $group['rate'],
                'net' => $group['taxable']->getAmount(),
                'tax' => $group['tax']->getAmount(),
            ];
        }

        $this->subtotal = $totals['subtotal'];
        $this->tax_amount = $totals['tax_amount'];
        $this->total = $totals['total'];
        $this->tax_breakdown = $breakdown;
    }

    /** Belegwährung, mit Euro als Rückfall für Altbestand ohne gesetzte Währung. */
    public function documentCurrency(): CurrencyCode {
        return $this->currency ?? CurrencyCode::Euro;
    }

    public function documentTotals(): array {
        return app(DocumentTotalsCalculator::class)->totals($this->items, $this->totalsContext());
    }

    /**
     * Gesamtleistung: Belegsummen ohne die Absetzungen angerechneter Abschläge
     * (MVP-979) — Bemessung des Sicherheitseinbehalts in der Schlussrechnung.
     *
     * @return Totals
     */
    public function performanceTotals(): array {
        return app(DocumentTotalsCalculator::class)->totals($this->items->whereNull('settled_invoice_id'), $this->totalsContext());
    }

    /**
     * RF-Gläubigerreferenz (ISO 11649, MVP-978) aus der Rechnungsnummer, wenn die
     * Organisation sie nutzt und die Nummer passt (Buchstaben/Ziffern, höchstens 21).
     */
    public function creditorReference(): ?string {
        $organization = $this->organization;
        if (! $organization instanceof \App\Models\Platform\Organization
            || ! (bool) app(\App\Settings\SettingsRegistry::class)->effective('invoicing.creditor_reference', $organization)->value) {
            return null;
        }

        return \CommonToolkit\Helper\Data\CreditorReferenceHelper::create(\App\Services\Finance\Banking\ReferenceExtractor::normalize((string) $this->number));
    }

    /**
     * Arbeitskosten nach § 35a EStG (MVP-1053) über die eigene Leistung: wie
     * beim Einbehalt ohne die Absetzungen angerechneter Abschläge — die
     * Schlussrechnung weist die Gesamtleistung aus.
     *
     * @return array{net: Money, tax: Money, gross: Money, undetermined: int}|null
     */
    public function labourCosts(): ?array {
        return app(DocumentTotalsCalculator::class)->labourCosts($this->items->whereNull('settled_invoice_id'), $this->totalsContext());
    }

    /** Abschlags- und Teilrechnungen tragen keinen Einbehalt; er entsteht erst in der Schlussrechnung (MVP-979). */
    public function acceptsRetention(): bool {
        return ! in_array($this->type, [self::TYPE_DOWN_PAYMENT, self::TYPE_PARTIAL], true);
    }

    /** Einbehalte mit überschrittenem Termin sind fällig, auch ohne Freigabe: Der Zahlstatus folgt (täglicher Scan). */
    public function syncSettlementForDueRetentions(): void {
        $due = round((float) InvoiceRetention::overdueAt(Tz::today())->where('invoice_id', $this->id)->sum('amount'), 2);
        if ($due > 0.0) {
            app(\App\Services\Invoicing\InvoiceSettlement::class)->syncAfterRetentionDue($this, $due);
        }
    }

    private function totalsContext(): DocumentTotalsContext {
        return new DocumentTotalsContext(
            currency: $this->documentCurrency(),
            fallbackTaxRate: $this->tax_rate,
            reverseCharge: (bool) $this->is_reverse_charge,
            discountPercent: $this->discount_percent,
            discountAmount: $this->discount_amount,
        );
    }

    /** Positionssumme vor Belegrabatt (MVP-416). */
    public function lineSubtotal(): Money {
        $subtotal = $this->subtotal ?? Money::zero($this->documentCurrency());

        return $subtotal->plus($this->documentDiscountTotal());
    }

    /** Belegrabatt in Belegwährung (Prozent XOR Betrag), 0 ohne Rabatt. */
    public function documentDiscountTotal(): Money {
        $lineNetSum = Money::sum(
            $this->items->map(fn (InvoiceItem $i): Money => $i->netAmount())->all(),
            $this->documentCurrency()
        );

        return app(DocumentTotalsCalculator::class)->documentDiscount($this->totalsContext(), $lineNetSum);
    }

    /**
     * Zahlungsziel ohne Angabe am Beleg (MVP-996): Kunde, dann Organisation
     * (`einvoice.payment_terms_days`, 0 = nicht gesetzt), dann 14 Tage.
     */
    public static function paymentTermsDaysFor(?Customer $customer, ?Organization $organization): int {
        if ($customer?->payment_terms_days !== null) {
            return (int) $customer->payment_terms_days;
        }
        $days = $organization === null ? 0 : (int) app(SettingsRegistry::class)->effective('einvoice.payment_terms_days', $organization)->value;

        return $days > 0 ? $days : self::DEFAULT_PAYMENT_TERMS_DAYS;
    }

    /** Zahlungsziel dieses Belegs: eigene Angabe, sonst {@see paymentTermsDaysFor()}. */
    public function effectivePaymentTermsDays(): int {
        return $this->payment_terms_days ?? self::paymentTermsDaysFor($this->customer, $this->organization);
    }

    /** Skonto-Kondition vollständig hinterlegt? */
    public function hasSkonto(): bool {
        return $this->skonto_percent !== null && $this->skonto_percent->isPositive()
            && $this->skonto_days !== null && (int) $this->skonto_days > 0;
    }

    /** Skontobetrag auf den Bruttobetrag. */
    public function skontoAmount(): Money {
        $total = $this->total ?? Money::zero($this->documentCurrency());

        return $this->hasSkonto() && $this->skonto_percent !== null
            ? $this->skonto_percent->amountOf($total)
            : Money::zero($this->documentCurrency());
    }

    /** Skonto-Frist ab Rechnungsdatum; null ohne Kondition oder vor Ausstellung. */
    public function skontoDeadline(): ?\Carbon\CarbonInterface {
        if (! $this->hasSkonto() || $this->issued_on === null) {
            return null;
        }

        return $this->issued_on->copy()->addDays((int) $this->skonto_days);
    }

    protected static function booted(): void {
        // Zahlungsbedingungen des Kunden als Vorgabe (MVP-996), für jeden Anlageweg; Gutschrift und Storno zahlen nicht.
        static::creating(function (self $invoice): void {
            if (in_array($invoice->type, [self::TYPE_CREDIT_NOTE, self::TYPE_CANCELLATION], true)) {
                return;
            }
            $customer = Customer::query()->withoutGlobalScopes()->where('organization_id', $invoice->organization_id)->find($invoice->customer_id);
            if ($customer === null) {
                return;
            }
            $invoice->payment_terms_days ??= $customer->payment_terms_days;
            if ($invoice->skonto_percent === null && $invoice->skonto_days === null && $customer->skonto_percent !== null && $customer->skonto_days !== null) {
                $invoice->skonto_percent = $customer->skonto_percent;
                $invoice->skonto_days = $customer->skonto_days;
            }
        });

        // Die Zeilen der Unterlagen räumt der Fremdschlüssel ab, ihre Dateien nicht (Feature 196).
        static::deleting(function (self $invoice): void {
            app(\App\Services\Invoicing\EInvoice\SupportingDocumentService::class)->purgeFiles($invoice);
            app(\App\Services\Invoicing\InvoiceItemReleaseService::class)->releasePrepayments($invoice);
        });

        // Ausstellungs-Unveränderlichkeit (MVP-162): Anker ist der beim offiziellen Ausstellen eingefrorene Partei-Snapshot
        // (issue()/markSent() → freezeParties) — ab dann sind fachliche Felder gesperrt (nur MUTABLE_AFTER_ISSUE-Whitelist änderbar).
        static::updating(function (self $invoice): void {
            if ($invoice->getRawOriginal('party_snapshot') === null) {
                return; // noch nicht offiziell ausgestellt (z. B. Alt-/Testdaten)
            }
            $blocked = array_diff(array_keys($invoice->getDirty()), self::MUTABLE_AFTER_ISSUE);
            if ($blocked !== []) {
                throw new \RuntimeException(
                    'Ausgestellte Rechnungen sind unveränderlich (Felder: ' . implode(', ', $blocked) . ').',
                );
            }
        });

        // Die Freigabe gilt dem geprüften Stand (MVP-1624). Der Statuswechsel beim Ausstellen ist keine Änderung.
        static::updating(function (self $invoice): void {
            if ($invoice->getRawOriginal('approved_at') === null || $invoice->isDirty(['approved_at', 'status'])
                || $invoice->getRawOriginal('status') !== InvoiceStatus::Draft->value) {
                return;
            }
            $changed = array_values(array_intersect(array_keys($invoice->getDirty()), self::APPROVED_CONTENT));
            if ($changed === []) {
                return;
            }
            // Eine geänderte Position kann die Freigabe schon über eine andere Instanz aufgehoben haben.
            $stillApproved = self::query()->withoutGlobalScopes()->whereKey($invoice->getKey())->whereNotNull('approved_at')->exists();
            $invoice->approved_at = null;
            $invoice->approved_by = null;
            if ($stillApproved) {
                $invoice->audit('invoice.approval_revoked', ['fields' => $changed]);
            }
        });

        // Prozent-Einbehalte folgen der Summe des Entwurfs; mit der Ausstellung stehen sie fest.
        static::saved(function (self $invoice): void {
            if ($invoice->status === InvoiceStatus::Draft && $invoice->wasChanged(['subtotal', 'total'])) {
                app(\App\Services\Invoicing\RetentionService::class)->rebase($invoice);
            }
        });

        // Lifecycle-Webhook invoice.paid (MVP-718): „bezahlt" wird an mehreren Stellen geschrieben (Bankabgleich,
        // Kassenbuch, Retainer-Abgleich, Web-Aktion) — der Modell-Statuswechsel ist die einzige gemeinsame Naht.
        // Provisionen (Feature 146, MVP-729) hängen an derselben Naht: Basis ist die BEZAHLTE Rechnung, nie die
        // ausgestellte. Storno läuft über den Gegen-Statuswechsel und erzeugt eine Rückrechnung.
        static::updated(function (self $invoice): void {
            if (! $invoice->wasChanged('status')) {
                return;
            }
            if ($invoice->status === InvoiceStatus::Paid) {
                app(\App\Services\Integration\LifecycleWebhookPublisher::class)->invoicePaid($invoice);
                app(\App\Services\Sales\CommissionAccrualService::class)->onInvoicePaid($invoice);
            }
            if ($invoice->status === InvoiceStatus::Cancelled) {
                app(\App\Services\Sales\CommissionAccrualService::class)->onInvoiceCancelled($invoice);
            }
        });

        // Positionen per Eloquent löschen (nicht DB-Cascade): nur so feuern die InvoiceItem-Hooks, die die
        // Quellposten (Zeiten/Material/Touren/Spesen) wieder freigeben — sonst bleiben sie dauerhaft "abgerechnet" (G2).
        static::deleting(function (self $invoice): void {
            $invoice->items()->get()->each->delete();
        });
    }

    /**
     * Freigabe eines Entwurfs aufheben, weil sich sein Inhalt geändert hat
     * (MVP-1624); ohne Freigabe oder nach dem Ausstellen ohne Wirkung.
     *
     * @param list<string> $fields geänderte Felder bzw. `items`
     */
    public function revokeApproval(array $fields): void {
        $revoked = self::query()->withoutGlobalScopes()->whereKey($this->getKey())
            ->where('status', InvoiceStatus::Draft->value)
            ->whereNotNull('approved_at')
            ->update(['approved_at' => null, 'approved_by' => null]);
        if ($revoked === 0) {
            return;
        }
        $this->forceFill(['approved_at' => null, 'approved_by' => null])->syncOriginalAttributes(['approved_at', 'approved_by']);
        $this->audit('invoice.approval_revoked', ['fields' => $fields]);
    }

    /**
     * Empfänger-/Verkäufer-Snapshot einfrieren (MVP-162) — beim Ausstellen;
     * spätere Stammdatenänderungen deuten den Beleg nie um.
     */
    public function freezeParties(): void {
        if ($this->party_snapshot !== null) {
            return; // bereits eingefroren
        }
        $this->party_snapshot = app(\App\Services\Invoicing\InvoicePartySnapshot::class)->capture($this);

        // Feature 076: mit der Partei auch den Layoutstand einfrieren — finalisierte Belege rendern über den
        // Snapshot, spätere Profiländerungen verändern alte Dokumente nicht.
        // Die Render-Art folgt dem Belegtyp (#83: Gutschrift/Pro-forma eigene Arten).
        if ($this->exists && $this->organization !== null) {
            $renderer = app(\App\Services\DocumentDesign\DocumentDesignRenderer::class);
            $kind = \App\Enums\DocumentDesign\RenderDocumentKind::forInvoiceType((string) $this->type);
            $renderer->snapshot(
                $this,
                $kind,
                $this->organization,
                // MVP-651: das Kunden-Sonderprofil fließt in den eingefrorenen Stand ein.
                $renderer->payloadFor($this->organization, $kind, (int) $this->customer_id),
            );
        }
    }

    /**
     * Empfänger, wie er auf dem Beleg steht (MVP-1624): ausgestellt der beim
     * Ausstellen eingefrorene Stand, als Entwurf der heutige Kunde. Felder, die
     * ein älterer Snapshot noch nicht führt (`company`, `buyer_reference`), ergänzt
     * der heutige Stand — nicht die Lieferanschrift (MVP-1689), das Merkmal
     * Verbraucher (MVP-1688) und die Registerkennung (MVP-1686): Sie ändern
     * Steuerfall oder Pflichtangaben des Belegs.
     *
     * @return Buyer
     */
    public function recipient(): array {
        $current = \App\Services\Invoicing\InvoicePartySnapshot::buyerFor($this);
        $frozen = is_array($this->party_snapshot) ? ($this->party_snapshot['buyer'] ?? null) : null;
        if (! is_array($frozen)) {
            return $current;
        }
        foreach (array_keys($current) as $field) {
            if (array_key_exists($field, $frozen) && is_scalar($frozen[$field])) {
                $current[$field] = (string) $frozen[$field];
            }
        }
        // Vor MVP-1689 ausgestellt: geliefert wurde an die Rechnungsanschrift, eine heutige Lieferanschrift deutet das nicht um.
        if (! array_key_exists('shipping_country', $frozen)) {
            foreach (\App\Services\Invoicing\InvoicePartySnapshot::SHIPPING_KEYS as $field) {
                $current[$field] = '';
            }
        }
        // Vor MVP-1688 ausgestellt: Jeder Kunde galt als Unternehmen.
        if (! array_key_exists('is_consumer', $frozen)) {
            $current['is_consumer'] = '0';
        }
        // Vor MVP-1686 ausgestellt: Der Beleg nannte keine Registerkennung; eine heute gepflegte änderte BT-47 im Nachdruck (MVP-1854).
        if (! array_key_exists('register_number', $frozen)) {
            $current['register_number'] = '';
        }

        return $current;
    }

    /**
     * Belegsprache (MVP-1680): ausgestellt die beim Ausstellen eingefrorene,
     * als Entwurf und bei älteren Snapshots die heutige des Kunden.
     */
    public function documentLocale(): string {
        $frozen = is_array($this->party_snapshot) ? ($this->party_snapshot['locale'] ?? null) : null;

        return is_string($frozen) && \App\Support\Locales::isSupported($frozen)
            ? $frozen
            : \App\Support\DocumentLocale::for($this->customer, $this->organization);
    }

    /**
     * Rechts- und Bankangaben des Ausstellers wie auf dem Beleg (MVP-1680):
     * ausgestellt der eingefrorene Stand — auch leere Felder —, Felder, die ein
     * älterer Snapshot nicht führt, aus dem heutigen Branding. Die Registerangabe
     * (BT-30, MVP-1695) eines Snapshots ohne `legal` kommt aus den eingefrorenen
     * Ausstellerangaben (MVP-1609), wie sie das PDF druckt.
     *
     * @return array<string, ?string>
     */
    public function issuerLegal(): array {
        $legal = app(\App\Services\UI\BrandingService::class)->legalFor($this->organization);
        $issuer = is_array($this->party_snapshot) ? ($this->party_snapshot['issuer'] ?? null) : null;
        if (is_array($issuer) && is_scalar($issuer['register'] ?? null)) {
            $legal['register'] = trim((string) $issuer['register']) !== '' ? (string) $issuer['register'] : null;
        }
        $frozen = is_array($this->party_snapshot) ? ($this->party_snapshot['legal'] ?? null) : null;
        if (! is_array($frozen)) {
            return $legal;
        }
        foreach ($frozen as $field => $value) {
            if (is_string($field) && ($value === null || is_scalar($value))) {
                $legal[$field] = $value === null ? null : (string) $value;
            }
        }

        return $legal;
    }

    /** Überfällig = ausgestellt/teilbezahlt und Fälligkeit überschritten. */
    public function isOverdue(): bool {
        return in_array($this->status, [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid], true)
            && Tz::isDayOver($this->due_on);
    }

    /** Mahnsperre (MVP-691): gesetzt = weder Einzel- noch Sammelmahnung. */
    public function isDunningBlocked(): bool {
        return $this->dunning_blocked_at !== null;
    }

    public function isCreditNote(): bool {
        return $this->type === self::TYPE_CREDIT_NOTE;
    }

    /**
     * Folgt der Steuerfall Kunde und Leistungsort (MVP-1623, MVP-1688)? Storno
     * und Gutschrift tragen den ihres Originals, importierte Belege den ihrer Datei.
     */
    public function derivesTaxCase(): bool {
        return ! $this->isCreditNote() && $this->type !== self::TYPE_CANCELLATION
            && ! in_array($this->number_source, ['file_import', \App\Services\Invoicing\Import\InvoiceSpec::NUMBER_SOURCE], true);
    }

    public function textDocument(): ?TextBlockDocument {
        return match ($this->type) {
            self::TYPE_CANCELLATION => null,
            self::TYPE_CREDIT_NOTE => TextBlockDocument::CreditNote,
            self::TYPE_PROFORMA => TextBlockDocument::ProformaInvoice,
            default => TextBlockDocument::Invoice,
        };
    }

    /** Importierte Belege tragen den Wortlaut ihrer Datei; die Vorgabe der Spalte `status` ist Entwurf. */
    public function takesTextDefaults(): bool {
        return ($this->status ?? InvoiceStatus::Draft) === InvoiceStatus::Draft && $this->party_snapshot === null
            && ! in_array($this->number_source, ['file_import', \App\Services\Invoicing\Import\InvoiceSpec::NUMBER_SOURCE], true);
    }

    /** Nummernkreis der Belegart; bestimmt auch, wer die Nummer vergibt (MVP-1153). */
    public function numberScope(): NumberScope {
        return match ($this->type) {
            self::TYPE_CREDIT_NOTE => NumberScope::CreditNote,
            self::TYPE_CANCELLATION => NumberScope::Cancellation,
            self::TYPE_PROFORMA => NumberScope::Proforma,
            default => NumberScope::Invoice,
        };
    }

    public function isMaterial(): bool {
        return $this->category === self::CATEGORY_MATERIAL;
    }

    /**
     * Beschriftung der Datumsangabe je nach Kategorie: Leistung ⇒ "Leistungsdatum",
     * Material ⇒ "Lieferdatum". {@see hasServicePeriod()} unterscheidet zwischen
     * Einzeldatum und Zeitraum.
     */
    public function dateLabelSingle(): string {
        return $this->isMaterial() ? (string) __('Lieferdatum') : (string) __('Leistungsdatum');
    }

    public function dateLabelPeriod(): string {
        return $this->isMaterial() ? (string) __('Lieferzeitraum') : (string) __('Leistungszeitraum');
    }

    public function isCancelled(): bool {
        return $this->status === InvoiceStatus::Cancelled;
    }

    /**
     * Storno ist möglich, solange die Rechnung NICHT bezahlt wurde; teilbezahlt
     * nur, wenn allein freiwerdende Online-Vorauszahlungen sie decken
     * (MVP-1544). Für bezahlte Rechnungen muss stattdessen eine Gutschrift
     * (Korrekturrechnung) erstellt werden — vgl. {@see needsCreditNoteToCancel()}.
     * Ein Abschlag, den eine Schlussrechnung absetzt, bleibt stehen, bis diese
     * storniert ist; der Storno-Entwurf aus Altbestand wird nur ausgestellt.
     */
    public function canBeCancelled(): bool {
        if ($this->isCreditNote() || ! $this->status->canTransitionTo(InvoiceStatus::Cancelled)) {
            return false;
        }
        if ($this->isCancellationDraft() || $this->settledByInvoice() !== null) {
            return false;
        }

        return $this->status !== InvoiceStatus::PartiallyPaid
            || app(\App\Services\Invoicing\InvoiceSettlement::class)->coveredOnlyByReleasablePrepayments($this);
    }

    /** Warum weder Storno noch Korrekturrechnung möglich ist (abgesetzter Abschlag, Teilzahlung); null, wenn einer der Wege offen ist. */
    public function cancellationBlockedReason(): ?string {
        if ($this->isCreditNote() || ! in_array($this->status, self::ISSUED_STATUSES, true)) {
            return null;
        }
        if (($final = $this->settledByInvoice()) !== null) {
            return (string) __('invoicing.cancellation.settled_by_final', ['number' => $final->number]);
        }
        if ($this->status !== InvoiceStatus::PartiallyPaid || $this->canBeCancelled()) {
            return null;
        }

        return (string) __('invoicing.cancellation.partially_paid');
    }

    /**
     * Führt das Hauptbuch die Forderung, gleicht sie nur ein Zahlungsvorgang aus
     * (Bank, Kasse, Online-Zahlung). „Bezahlt“ per Klick ließe den Posten offen.
     */
    public function settlesThroughLedger(): bool {
        $profile = AccountingProfile::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $this->organization_id)
            ->first();

        $startsOn = $profile?->starts_on;

        return $profile !== null && $startsOn !== null && $profile->isLocalActive()
            && $this->issued_on !== null && $this->issued_on->gte($startsOn);
    }

    /** Altbestand: Ein Stornobeleg im Entwurf gehört zu einer schon stornierten Rechnung und wird nur noch ausgestellt. */
    public function isCancellationDraft(): bool {
        return $this->type === self::TYPE_CANCELLATION && $this->status === InvoiceStatus::Draft;
    }

    /** @return HasMany<Invoice, $this> */
    public function cancellations(): HasMany {
        return $this->hasMany(Invoice::class, 'parent_invoice_id')
            ->where('type', self::TYPE_CANCELLATION);
    }

    /**
     * Bezahlte Rechnungen dürfen nur per Gutschrift (Korrekturrechnung) storniert werden.
     * Pro Original existiert höchstens eine aktive Gutschrift.
     */
    public function needsCreditNoteToCancel(): bool {
        return $this->status === InvoiceStatus::Paid
            && ! $this->isCreditNote()
            && $this->creditNotes()->count() === 0
            && $this->settledByInvoice() === null;
    }

    /**
     * Storniert die Rechnung (siehe {@see canBeCancelled()}). Bei bezahlten Rechnungen wirft
     * dies eine LogicException — der Aufrufer muss createCreditNote() verwenden.
     *
     * @throws \LogicException
     * @throws \Illuminate\Validation\ValidationException teilbezahlt durch eine andere Zahlung als freiwerdende Vorauszahlungen
     */
    public function cancel(?string $reason, ?int $userId): void {
        if (($blocked = $this->cancellationBlockedReason()) !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['invoice' => $blocked]);
        }
        if (! $this->canBeCancelled()) {
            throw new \LogicException('Invoice cannot be cancelled in current state: ' . $this->status->value);
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($reason, $userId): void {
            $this->status = InvoiceStatus::Cancelled;
            $this->cancelled_at = now();
            $this->cancelled_by = $userId;
            $this->cancel_reason = $reason;
            $this->save();

            // Einzige Freigabestelle beider Storno-Wege (MVP-1521): alle Quellen wie beim Storno einer Übergabe.
            app(\App\Services\Invoicing\InvoiceItemReleaseService::class)->releaseInvoice($this);

            \App\Events\Invoicing\InvoiceCancelled::dispatch((int) $this->organization_id, (int) $this->id);
        });
    }

    public function markSent(): void {
        $this->sent_at = now();
        $this->sent_count = ((int) $this->sent_count) + 1;
        $this->save();

        // Pro-forma ist KEINE steuerliche Rechnung (MVP-171): der Versand
        // stellt sie nie. Ausstellung über die einzige Schreibstelle (B1) —
        // inkl. tax_context-Freeze, der hier vorher fehlte.
        $issuer = app(\App\Services\Invoicing\InvoiceIssueService::class);
        if ($issuer->wouldIssue($this)) {
            $issuer->issue($this);
        }
    }

    public function isProforma(): bool {
        return $this->type === self::TYPE_PROFORMA;
    }

    /** Display-Label für PDF/Show (deutsch). */
    public function documentLabel(): string {
        return match (true) {
            $this->isCreditNote() => (string) __('Gutschrift'),
            $this->type === self::TYPE_CANCELLATION => (string) __('Stornorechnung'),
            $this->isProforma() => (string) __('Pro-forma-Rechnung'),
            $this->isDownPayment() => (string) __('Abschlagsrechnung'),
            $this->type === self::TYPE_PARTIAL => (string) __('Teilrechnung'),
            $this->type === self::TYPE_FINAL => (string) __('Schlussrechnung'),
            $this->type === self::TYPE_RETAINER => (string) __('Monatspauschale'),
            default => (string) __('Rechnung'),
        };
    }

    public function isDownPayment(): bool {
        return $this->type === self::TYPE_DOWN_PAYMENT;
    }

    public function isRetainer(): bool {
        return $this->type === self::TYPE_RETAINER;
    }

    public function isFinal(): bool {
        return $this->type === self::TYPE_FINAL;
    }

    /**
     * Absetzungspositionen ANDERER Belege, die diese Abschlagsrechnung
     * anrechnen (§ 14 Abs. 5 UStG). Eine Abschlagsrechnung gilt als
     * angerechnet, sobald eine nicht stornierte Schlussrechnung eine solche
     * Position trägt — die Abschlagsrechnung selbst wird nie mutiert.
     *
     * @return HasMany<InvoiceItem, $this>
     */
    public function settlementItems(): HasMany {
        return $this->hasMany(InvoiceItem::class, 'settled_invoice_id');
    }

    /** Nicht stornierte Schlussrechnung, die diesen Abschlag anrechnet. */
    public function settledByInvoice(): ?Invoice {
        if (! $this->isDownPayment()) {
            return null;
        }

        return self::query()
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->whereHas('items', fn($q) => $q->where('settled_invoice_id', $this->id))
            ->first();
    }

    /**
     * Sortierte, eindeutige Leistungsdaten der Positionen (§14 UStG).
     *
     * @return \Illuminate\Support\Collection<int, Carbon>
     */
    public function serviceDates(): \Illuminate\Support\Collection {
        return $this->items
            ->map(fn(InvoiceItem $i): ?Carbon => $i->service_date)
            ->filter()
            ->unique(fn(Carbon $d): string => $d->toDateString())
            ->sortBy(fn(Carbon $d): string => $d->toDateString())
            ->values();
    }

    public function serviceDateFrom(): ?Carbon {
        return $this->serviceDates()->first();
    }

    public function serviceDateTo(): ?Carbon {
        return $this->serviceDates()->last();
    }

    /**
     * True, wenn sich die Leistung über mehr als einen Tag erstreckt
     * (⇒ Leistungszeitraum im Kopf, Leistungsdatum je Position).
     */
    public function hasServicePeriod(): bool {
        return $this->serviceDates()->count() > 1;
    }

    /**
     * Das einzige Leistungsdatum, wenn die ganze Rechnung an einem Tag erbracht
     * wurde (⇒ Datum nur im Kopf nötig, nicht je Position). Sonst null.
     */
    public function serviceDateSingle(): ?Carbon {
        return $this->hasServicePeriod() ? null : $this->serviceDateFrom();
    }
}
