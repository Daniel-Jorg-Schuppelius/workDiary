<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Quote.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Sales;

use App\Casts\MoneyCast;
use App\Enums\Invoicing\TextBlockDocument;
use App\Enums\Sales\QuoteStatus;
use App\Models\Concerns\{Auditable, BelongsToOrganization, DisclosesLabourCosts, HasAttachments, HasDocumentTexts, HasSqid};
use App\Models\Contracts\{AuditsChanges, DocumentTextHolder, HasDocumentLines};
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Services\Billing\DocumentTotalsCalculator;
use App\Services\Billing\Dto\DocumentTotalsContext;
use App\Services\Invoicing\{PlaceOfSupplyResolver, TaxResolver};
use App\Support\Tz;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\NumberHelper;
use CommonToolkit\ValueObjects\{Money, Percentage};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Angebot (Feature 066, MVP-170): versioniert, mit Optionen, Bindefrist
 * und kontrollierter Überführung — Annahme friert den Stand ein
 * (decision_snapshot), keine stille Rückwirkung.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $customer_id
 * @property string $number
 * @property int $version
 * @property QuoteStatus $status
 * @property \Illuminate\Support\Carbon|null $valid_until
 * @property string|null $acceptance_token_hash
 * @property \Illuminate\Support\Carbon|null $follow_up_at
 * @property int|null $follow_up_user_id
 * @property \Illuminate\Support\Carbon|null $followed_up_at
 * @property \Illuminate\Support\Carbon|null $viewed_at
 * @property array<string, mixed>|null $decision_snapshot
 * @property array{issuer?: array<string, string>, contact?: array{name: string, phone: string, email: string}|null}|null $issuer_snapshot
 * @property Money|null $subtotal
 * @property Money|null $tax_amount
 * @property Money|null $total
 * @property int|null $previous_version_id
 * @property int|null $created_by
 * @property bool|null $is_labour_cost_disclosed
 */
class Quote extends Model implements AuditsChanges, DocumentTextHolder, HasDocumentLines {
    use Auditable;
    use BelongsToOrganization;
    use DisclosesLabourCosts;
    use HasAttachments;
    use HasDocumentTexts;
    /** @use HasFactory<\Database\Factories\Sales\QuoteFactory> */
    use HasFactory;
    use HasSqid;

    protected $fillable = [
        'organization_id', 'customer_id', 'project_id', 'lead_id', 'number', 'version',
        'previous_version_id', 'status', 'valid_until',
        // Nachfassen (Feature 112, MVP-601) — Vertriebstermin, nicht Rechtsfrist.
        'follow_up_at', 'follow_up_user_id', 'followed_up_at',
        // Angesehen (MVP-1281): erstes Öffnen durch den Kunden.
        'viewed_at',
        'subtotal', 'tax_amount', 'total', 'acceptance_token_hash',
        'decided_at', 'decision_snapshot', 'created_by', 'is_labour_cost_disclosed',
        'invoiced_externally_at', 'external_invoice_number',
        // Aussteller und Ansprechpartner beim Versand (MVP-1624).
        'issuer_snapshot',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'status' => QuoteStatus::class,
        'valid_until' => 'date',
        'is_labour_cost_disclosed' => 'boolean',
        'follow_up_at' => 'date',
        'followed_up_at' => 'datetime',
        'viewed_at' => 'datetime',
        'decided_at' => 'datetime',
        'invoiced_externally_at' => 'datetime',
        'decision_snapshot' => 'array',
        'issuer_snapshot' => 'array',
        'version' => 'integer',
        // Angebote führen keine Währungsspalte — der Cast fällt auf Euro zurück.
        'subtotal' => MoneyCast::class,
        'tax_amount' => MoneyCast::class,
        'total' => MoneyCast::class,
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => QuoteStatus::Draft->value, 'version' => 1];

    /** @return HasMany<QuoteItem, $this> */
    public function items(): HasMany {
        return $this->hasMany(QuoteItem::class)->orderBy('position');
    }

    /** @return HasMany<QuoteItem, $this> */
    public function lines(): HasMany {
        return $this->items();
    }

    /**
     * Herkunft aus dem Vertrieb (MVP-1295).
     *
     * @return BelongsTo<Lead, $this>
     */
    public function lead(): BelongsTo {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function followUpUser(): BelongsTo {
        return $this->belongsTo(User::class, 'follow_up_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Steht das Nachfassen an? (Feature 112, MVP-601)
     *
     * Nur für versandte/freigegebene Angebote — vor dem Versand gibt es nichts
     * nachzufassen. `followed_up_at` schließt den Fall ab, bis ein neuer
     * Termin gesetzt wird.
     */
    public function isFollowUpDue(): bool {
        return $this->follow_up_at !== null
            && $this->followed_up_at === null
            && ! $this->follow_up_at->isFuture()
            && $this->status->isPending();
    }

    public function isExpired(): bool {
        return Tz::isDayOver($this->valid_until)
            && $this->status->isPending();
    }

    public function recalculate(): void {
        $totals = $this->documentTotals();
        $this->subtotal = $totals['subtotal'];
        $this->tax_amount = $totals['tax_amount'];
        $this->total = $totals['total'];
    }

    public function textDocument(): TextBlockDocument {
        return TextBlockDocument::Quote;
    }

    /** Eine neue Version führt die Texte ihrer Vorgängerin weiter, auch die geleerten. */
    public function takesTextDefaults(): bool {
        return $this->previous_version_id === null && $this->status === QuoteStatus::Draft;
    }

    /** Angebote führen keine eigene Währungsspalte — Belegwährung ist der Euro. */
    public function documentCurrency(): CurrencyCode {
        return CurrencyCode::Euro;
    }

    /**
     * Vor der Entscheidung (accepted=null) zählen Pflichtpositionen, Optionen
     * nicht; nach der Entscheidung zählt NUR Angenommenes. Positionen ohne
     * eigenen Satz erhalten den Satz aus dem TaxResolver (§ 19 UStG → 0,
     * Org-Override, Länderkatalog) statt hart 19 % — sonst zeigt eine
     * Kleinunternehmer-Org falsche Bruttopreise.
     */
    public function documentTotals(): array {
        [$counted, $context] = $this->countedLinesAndContext();

        return app(DocumentTotalsCalculator::class)->totals($counted, $context);
    }

    /**
     * Arbeitskosten nach § 35a EStG (MVP-1053) über dieselben Positionen wie die Summe.
     *
     * @return array{net: Money, tax: Money, gross: Money, undetermined: int}|null
     */
    public function labourCosts(): ?array {
        [$counted, $context] = $this->countedLinesAndContext();

        return app(DocumentTotalsCalculator::class)->labourCosts($counted, $context);
    }

    /**
     * Deckungsbeitrag (MVP-1055) über die zählenden Positionen mit Einzelkosten;
     * Positionen ohne Kalkulation bleiben draußen und werden gezählt.
     *
     * @return array{cost: Money, net: Money, margin: Money, ratio: ?float, lines: int}|null
     */
    public function contribution(): ?array {
        $lines = $this->items->filter(fn (QuoteItem $item): bool => $item->countsInTotal() && $item->unit_cost_amount !== null);
        if ($lines->isEmpty()) {
            return null;
        }
        $currency = $this->documentCurrency();
        $cost = Money::sum($lines->map(fn (QuoteItem $item): Money => ($item->unit_cost_amount ?? Money::zero($currency, 4))->times(NumberHelper::normalizeDecimalString((string) $item->quantity)))->all(), $currency, 4)->withScale(2);
        $net = Money::sum($lines->map(fn (QuoteItem $item): Money => $item->netAmount()->withScale(2))->all(), $currency, 2);
        $margin = $net->minus($cost);

        return ['cost' => $cost, 'net' => $net, 'margin' => $margin, 'ratio' => $net->isZero() ? null : $margin->toFloat() / $net->toFloat() * 100, 'lines' => $lines->count()];
    }

    /** @return array{0: \Illuminate\Support\Collection<int, QuoteItem>, 1: DocumentTotalsContext} */
    private function countedLinesAndContext(): array {
        $counted = $this->items->filter(fn (QuoteItem $item): bool => $item->countsInTotal())->values();
        $fallback = $counted->contains(fn (QuoteItem $item): bool => $item->taxRate() === null)
            ? Percentage::of(NumberHelper::toUSFormat($this->defaultTaxRate($counted), 2))
            : null;

        return [$counted, new DocumentTotalsContext(currency: $this->documentCurrency(), fallbackTaxRate: $fallback)];
    }

    /**
     * Steueraufriss für den Angebots-PDF: Steuer je Satzgruppe auf die SUMME
     * der Zeilennettos — dieselbe Rundungsregel wie die Rechnung (Vollscan
     * 2026-08-23, B3): zeilenweise Rundung (3 × 0,33 € à 19 % = 0,18) wich um
     * Cent von der daraus erzeugten Rechnung (0,19) ab.
     *
     * @return list<array{rate: float, net: Money, tax: Money}>
     */
    public function taxBreakdownByRate(): array {
        $rows = [];
        foreach ($this->documentTotals()['by_rate'] as $group) {
            $rows[] = ['rate' => $group['rate'], 'net' => $group['taxable'], 'tax' => $group['tax']];
        }

        return $rows;
    }

    /**
     * Steuersatz-Fallback für Positionen ohne eigenen Satz: Fall nach dem
     * Leistungsort der Leistungsartikel, sonst der Leistung des Projekts — wie
     * die Rechnung, die aus dem Angebot entsteht (MVP-1705).
     *
     * @param  \Illuminate\Support\Collection<int, QuoteItem>  $counted
     */
    private function defaultTaxRate(\Illuminate\Support\Collection $counted): float {
        $organization = $this->organization()->first();
        $customer = $this->customer()->first();
        if ($organization === null || $customer === null) {
            return 19.0; // defensiv: Alt-Verhalten ohne aufgelösten Kontext
        }
        $project = $this->project_id !== null ? Project::query()->where('organization_id', $organization->id)->find($this->project_id) : null;
        $articleIds = array_values($counted->pluck('article_id')->filter()->map(static fn (mixed $id): int => (int) $id)->all());
        $places = app(PlaceOfSupplyResolver::class)->forArticlesOrProject($organization, $articleIds, $project);

        return (float) app(TaxResolver::class)->casesFor($organization, $customer, null, 'services', $places)[0]['rate'];
    }
}
