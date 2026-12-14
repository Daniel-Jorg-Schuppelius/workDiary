<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : QuoteService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Enums\Billing\DocumentLineKind;
use App\Enums\Invoicing\InvoiceStatus;
use App\Enums\Numbering\NumberScope;
use App\Enums\Sales\QuoteStatus;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Models\Sales\Quote;
use App\Services\Billing\BillingModeResolver;
use App\Services\Numbering\{DocumentIssuers, NumberAuthority, NumberSequenceService};
use App\Support\{Setting, Tz};
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Str;

/**
 * Angebots-Lebenszyklus (Feature 066, MVP-170): interne Freigabe →
 * Versand (mit Portal-Annahme-Token) → Annahme/Teilannahme/Ablehnung/
 * Ablauf; neue Version statt Änderung nach Versand; kontrollierte
 * Überführung in eine Entwurfsrechnung (Snapshot, keine Rückwirkung).
 */
class QuoteService {
    /** „Gültig bis“ ohne Angabe: Bindefrist der Organisation ab dem Belegdatum. */
    public static function defaultValidUntil(?CarbonInterface $from = null): CarbonImmutable {
        $days = max(1, (int) Setting::get('invoicing.quote_validity_days', config('invoicing.quote_validity_days', 30)));

        return CarbonImmutable::instance($from ?? Tz::today())->addDays($days);
    }

    public function __construct(private readonly NumberSequenceService $numbers) {}

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes, array $items, User $actor): Quote {
        return DB::transaction(function () use ($attributes, $items, $actor): Quote {
            $quote = Quote::query()->create([
                ...$attributes,
                'organization_id' => (int) $actor->organization_id,
                'number' => $this->numbers->next((int) $actor->organization_id, NumberScope::Quote),
                'created_by' => $actor->id,
            ]);

            foreach (array_values($items) as $index => $item) {
                $quote->items()->create([
                    'organization_id' => $quote->organization_id,
                    'position' => $index + 1,
                    ...$item,
                ]);
            }

            $quote->load('items');
            $quote->recalculate();
            $quote->save();
            $quote->audit('quote.created', ['number' => $quote->number]);

            return $quote->refresh();
        });
    }

    /** Neue Version: Nach dem Versand wird nie geändert, sondern versioniert. */
    public function newVersion(Quote $quote, User $actor): Quote {
        if (! $quote->status->isVersionable()) {
            throw new \RuntimeException((string) __('Nur versendete/abgelehnte/abgelaufene Angebote werden versioniert.'));
        }

        return DB::transaction(function () use ($quote, $actor): Quote {
            $next = $quote->replicate(['acceptance_token_hash', 'decided_at', 'decision_snapshot', 'viewed_at', 'text_snapshot']);
            $next->version = $quote->version + 1;
            $next->previous_version_id = (int) $quote->id;
            // Vergibt ein Programm, ist jede Version dort ein eigenes Angebot mit eigener Nummer (MVP-1161).
            if (app(NumberAuthority::class)->isExternal((int) $quote->organization_id, NumberScope::Quote)) {
                $next->number = $this->numbers->next((int) $quote->organization_id, NumberScope::Quote);
            }
            $next->status = QuoteStatus::Draft;
            $next->created_by = (int) $actor->id;
            $next->save();

            foreach ($quote->items as $item) {
                $copy = $item->replicate(['accepted']);
                $copy->quote_id = $next->id;
                $copy->save();
            }

            $next->audit('quote.versioned', ['from_version' => $quote->version]);

            return $next->refresh();
        });
    }

    public function approve(Quote $quote, User $actor): Quote {
        if (! $quote->status->canTransitionTo(QuoteStatus::Approved)) {
            throw new \RuntimeException((string) __('Nur Entwürfe können freigegeben werden.'));
        }
        $quote->update(['status' => QuoteStatus::Approved]);
        $quote->audit('quote.approved', ['by' => $actor->id]);

        return $quote->refresh();
    }

    /**
     * Versand: erzeugt das Portal-Annahme-Token (nur Hash gespeichert).
     *
     * @return array{quote: Quote, acceptance_token: string}
     */
    public function send(Quote $quote, User $actor): array {
        // Sperre nehmen, unter der Sperre neu prüfen (Sicherheitsaudit 2026-10-21, li-1): ein zweiter Aufruf
        // wartet und sieht den geschriebenen Stand. Bewusst keine DB-Transaktion — vergibt ein Programm die
        // Nummer, muss die Verknüpfung zum dort angelegten Beleg einen Fehlschlag überleben.
        return Cache::lock('document-issue:' . $quote->getMorphClass() . ':' . $quote->getKey(), 120)
            ->block(30, function () use ($quote, $actor): array {
                $quote->refresh();

                return $this->sendLocked($quote, $actor);
            });
    }

    /** @return array{quote: Quote, acceptance_token: string} */
    private function sendLocked(Quote $quote, User $actor): array {
        if (! $quote->status->canTransitionTo(QuoteStatus::Sent)) {
            throw new \RuntimeException((string) __('Nur freigegebene Angebote können versendet werden.'));
        }

        // Die Nummer steht vor dem ersten PDF fest: Vergibt ein Programm, überträgt der Versand das Angebot (MVP-1161).
        $number = app(DocumentIssuers::class)->numberOnIssue($quote, NumberScope::Quote);

        $token = Str::random(48);
        $attributes = [
            'status' => QuoteStatus::Sent,
            'acceptance_token_hash' => CryptoHelper::hash($token),
            // Wie die Rechnung beim Ausstellen: spätere Stammdatenänderungen deuten das versandte Angebot nicht um (MVP-1624).
            'issuer_snapshot' => [
                'issuer' => \App\Services\DocumentDesign\IssuerIdentity::for($quote->organization),
                'contact' => QuotePdfRenderer::contactPerson($quote),
            ],
        ] + ($number !== null ? ['number' => $number] : []);

        // Nachfasstermin vorbelegen (Feature 112, MVP-601) — nur vorbelegen,
        // nicht erzwingen: Ein Pflichtfeld füllt sich mit Fantasiedaten, um
        // die Maske loszuwerden. Ein bereits gesetzter Termin bleibt.
        $leadDays = (int) Setting::get('invoicing.quote_follow_up_days', config('invoicing.quote_follow_up_days', 7));
        if ($quote->follow_up_at === null && $leadDays > 0) {
            $attributes['follow_up_at'] = Tz::today($quote->organization)->addWeekdays($leadDays)->toDateString();
            $attributes['follow_up_user_id'] = $quote->follow_up_user_id ?? $quote->created_by ?? $actor->id;
        }

        $quote->fill($attributes);
        $quote->text_snapshot = $quote->textSnapshot();
        $quote->save();
        $quote->audit('quote.sent', ['by' => $actor->id]);

        // MVP-650: mit dem Versand den Layoutstand einfrieren — das versandte
        // Angebot rendert dauerhaft mit dem damaligen Designprofil.
        $this->freezeRenderSnapshot($quote, \App\Enums\DocumentDesign\RenderDocumentKind::Quote, $actor);

        return ['quote' => $quote->refresh(), 'acceptance_token' => $token];
    }

    /** Render-Snapshot einfrieren (idempotent; ohne Organisation No-Op). */
    private function freezeRenderSnapshot(Quote $quote, \App\Enums\DocumentDesign\RenderDocumentKind $kind, ?User $actor = null): void {
        $organization = $quote->organization;
        if ($quote->exists && $organization !== null) {
            $renderer = app(\App\Services\DocumentDesign\DocumentDesignRenderer::class);
            // MVP-651: das Kunden-Sonderprofil fließt in den eingefrorenen Stand ein.
            $payload = $renderer->payloadFor($organization, $kind, (int) $quote->customer_id);
            $renderer->snapshot($quote, $kind, $organization, $payload, $actor);
        }
    }

    /**
     * Annahme (auch Teilannahme über item-IDs): friert den angenommenen
     * Stand als decision_snapshot ein — spätere Änderungen wirken nie zurück.
     *
     * @param array<int, int>|null $acceptedItemIds null = Vollannahme
     */
    /**
     * Erstes Öffnen durch den Kunden (MVP-1281) über Link oder Portal; nur
     * solange das Angebot entschieden werden kann, und nur einmal.
     */
    public function markViewed(Quote $quote, string $channel): void {
        if ($quote->viewed_at !== null || $quote->status !== QuoteStatus::Sent) {
            return;
        }
        $quote->forceFill(['viewed_at' => now()])->save();
        $quote->audit('quote.viewed', ['channel' => $channel]);
    }

    /**
     * @param array<int, int>|null $acceptedItemIds null = Vollannahme
     * @param array{name?: ?string, png?: ?string}|null $signature Unterschrift bei der Annahme (MVP-1281), optional
     */
    public function accept(Quote $quote, ?array $acceptedItemIds = null, ?string $token = null, ?array $signature = null): Quote {
        if ($quote->isExpired()) {
            $quote->update(['status' => QuoteStatus::Expired]);
            throw new \RuntimeException((string) __('Die Bindefrist ist abgelaufen.'));
        }
        if (! $quote->status->canTransitionTo(QuoteStatus::Accepted)) {
            throw new \RuntimeException((string) __('Nur versendete Angebote können angenommen werden.'));
        }
        if ($token !== null && CryptoHelper::hash($token) !== $quote->acceptance_token_hash) {
            throw new \RuntimeException((string) __('Ungültiges Annahme-Token.'));
        }

        return DB::transaction(function () use ($quote, $acceptedItemIds, $signature): Quote {
            $partial = false;
            foreach ($quote->items as $item) {
                $kind = $item->lineKind();
                // Titel und Text tragen die Gliederung immer mit (MVP-1054);
                // Optionen und Alternativen zählen nur, wenn ausdrücklich gewählt.
                $accepted = match (true) {
                    ! $kind->isPriced() => true,
                    $acceptedItemIds === null => $kind === DocumentLineKind::Item && ! $item->optional,
                    default => in_array((int) $item->id, $acceptedItemIds, true),
                };
                $item->update(['accepted' => $accepted]);
                if (! $accepted && $kind === DocumentLineKind::Item && ! $item->optional) {
                    $partial = true;
                }
            }

            $quote->load('items');
            $quote->recalculate();
            $quote->status = $partial ? QuoteStatus::PartiallyAccepted : QuoteStatus::Accepted;
            $quote->decided_at = now();
            $quote->decision_snapshot = [
                'items' => $quote->items->map(fn($item): array => [
                    'id' => $item->id,
                    'article_id' => $item->article_id,
                    'description' => $item->description,
                    'quantity' => (float) $item->quantity,
                    'unit' => $item->unit,
                    'unit_price' => $item->unit_price?->toFloat(),
                    'discount_percent' => $item->discount_percent !== null ? (float) $item->discount_percent->getNumericValue() : null,
                    'discount_amount' => $item->discount_amount?->toFloat(),
                    'tax_rate' => $item->tax_rate?->getNumericValue(),
                    'labour_share_percent' => $item->labour_share_percent?->getNumericValue(),
                    'line_kind' => $item->lineKind()->value,
                    'unit_cost_amount' => $item->unit_cost_amount?->getAmount(),
                    'accepted' => (bool) $item->accepted,
                ])->all(),
                'total' => $quote->total?->toFloat(),
                'decided_at' => now()->toIso8601String(),
                'signature' => $this->storeSignature($quote, $signature),
            ];
            $quote->save();
            $quote->audit('quote.accepted', ['partial' => $partial, 'signed' => $quote->decision_snapshot['signature'] !== null]);

            // MVP-650: die Auftragsbestätigung rendert dauerhaft mit dem
            // Designstand des Annahme-Zeitpunkts.
            $this->freezeRenderSnapshot($quote, \App\Enums\DocumentDesign\RenderDocumentKind::OrderConfirmation);

            return $quote->refresh();
        });
    }

    /**
     * Unterschrift als PNG-Anhang am Angebot; der Snapshot nennt Name, Anhang
     * und Zeitpunkt. Ohne Bild bleibt nur ein angegebener Name.
     *
     * @param array{name?: ?string, png?: ?string}|null $signature
     * @return array{name: ?string, attachment_id: ?int, signed_at: string}|null
     */
    private function storeSignature(Quote $quote, ?array $signature): ?array {
        $name = trim((string) ($signature['name'] ?? ''));
        $png = trim((string) ($signature['png'] ?? ''));
        $binary = $png !== '' ? \CommonToolkit\Helper\Data\DataUrlHelper::decode($png, ['image/png'], 1_000_000) : false;
        if ($name === '' && $binary === false) {
            return null;
        }
        $attachmentId = null;
        if ($binary !== false) {
            $path = 'quote-signatures/' . now()->format('Y/m') . '/' . \Illuminate\Support\Str::uuid()->toString() . '.png';
            \Illuminate\Support\Facades\Storage::disk('local')->put($path, $binary);
            $attachmentId = (int) $quote->attachments()->create([
                'organization_id' => $quote->organization_id,
                'disk' => 'local',
                'path' => $path,
                'original_name' => 'unterschrift.png',
                'mime' => 'image/png',
                'size' => strlen($binary),
                'meta_type' => 'signature',
            ])->id;
        }

        return ['name' => $name !== '' ? mb_substr($name, 0, 120) : null, 'attachment_id' => $attachmentId, 'signed_at' => now()->toIso8601String()];
    }

    public function reject(Quote $quote, ?string $reason = null): Quote {
        if (! $quote->status->canTransitionTo(QuoteStatus::Rejected)) {
            throw new \RuntimeException((string) __('Nur versendete Angebote können abgelehnt werden.'));
        }
        $quote->update(['status' => QuoteStatus::Rejected, 'decided_at' => now()]);
        $quote->audit('quote.rejected', ['reason' => $reason]);

        return $quote->refresh();
    }

    /**
     * Kontrollierte Überführung in eine ENTWURFS-Rechnung: nur angenommene
     * Positionen aus dem eingefrorenen decision_snapshot; das Angebot
     * bleibt unverändert (kein stiller Rückfluss).
     */
    public function convertToInvoice(Quote $quote, User $actor): Invoice {
        if (! $quote->status->isWon()) {
            throw new \RuntimeException((string) __('Nur angenommene Angebote werden überführt.'));
        }
        app(BillingModeResolver::class)->assertLocalInvoicing($quote->customer()->firstOrFail());

        return DB::transaction(function () use ($quote, $actor): Invoice {
            // Steuerkontext wie im InvoiceGenerator über den TaxResolver (§19, Reverse Charge, Drittland) statt
            // hartkodierter 19 % — sonst unrichtiger Steuerausweis nach § 14c UStG (Whitebox 2026-07-10, G3).
            // Leistungsort der angenommenen Leistungsartikel (MVP-1688); ergeben sie verschiedene Fälle, hält das Ausstellen an.
            $organization = $quote->organization()->firstOrFail();
            $articleIds = array_values(array_filter(array_map(
                static fn (mixed $item): ?int => is_array($item) && ($item['accepted'] ?? false) && isset($item['article_id']) ? (int) $item['article_id'] : null,
                (array) ($quote->decision_snapshot['items'] ?? []),
            )));
            $project = $quote->project_id !== null ? Project::query()->where('organization_id', $organization->id)->find($quote->project_id) : null;
            $tax = app(TaxResolver::class)->casesFor(
                $organization,
                $quote->customer()->firstOrFail(),
                null,
                'services',
                app(PlaceOfSupplyResolver::class)->forArticlesOrProject($organization, $articleIds, $project),
            )[0];
            $notes = (string) __('Gemäß Angebot :number (Version :version)', ['number' => $quote->number, 'version' => $quote->version]);
            if ($tax['note'] !== null) {
                $notes .= "\n" . $tax['note'];
            }
            // Bei 0-%-Kontext (§19/RC/Drittland) gelten keine Positionssätze — der Kopfsatz 0,00 bestimmt alle Positionen.
            $suppressItemRates = $tax['reverse_charge'] || (float) $tax['rate'] === 0.0;

            $invoice = Invoice::query()->create([
                'organization_id' => $quote->organization_id,
                'customer_id' => $quote->customer_id,
                'project_id' => $quote->project_id,
                'quote_id' => $quote->id,
                'number' => $this->numbers->next((int) $quote->organization_id, NumberScope::Invoice),
                'status' => InvoiceStatus::Draft,
                'type' => Invoice::TYPE_INVOICE,
                'tax_rate' => $tax['rate'],
                'is_reverse_charge' => $tax['reverse_charge'],
                'is_labour_cost_disclosed' => $quote->is_labour_cost_disclosed,
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);

            $position = 0;
            foreach ((array) ($quote->decision_snapshot['items'] ?? []) as $item) {
                if (! ($item['accepted'] ?? false)) {
                    continue;
                }
                // Alt-Snapshots (vor MVP-416-Nachtrag) kennen unit/discount_* nicht → null;
                // invoice_items.unit ist NOT NULL (Default 'h'), daher nur setzen wenn vorhanden.
                $payload = [
                    'organization_id' => $quote->organization_id,
                    // Artikelbezug (Feature 140) wandert mit; Alt-Snapshots kennen ihn nicht → null.
                    'article_id' => isset($item['article_id']) ? (int) $item['article_id'] : null,
                    'description' => (string) $item['description'],
                    'quantity' => (string) $item['quantity'],
                    'unit_price' => (string) $item['unit_price'],
                    'discount_percent' => $item['discount_percent'] ?? null,
                    'discount_amount' => $item['discount_amount'] ?? null,
                    'tax_rate' => $suppressItemRates ? null : $item['tax_rate'],
                    'labour_share_percent' => $item['labour_share_percent'] ?? null,
                    'unit_cost_amount' => $item['unit_cost_amount'] ?? null,
                    // Eine gewählte Alternative ist in der Rechnung eine gewöhnliche Position.
                    'line_kind' => (DocumentLineKind::tryFrom((string) ($item['line_kind'] ?? '')) ?? DocumentLineKind::Item) === DocumentLineKind::Alternative
                        ? DocumentLineKind::Item->value
                        : (string) ($item['line_kind'] ?? DocumentLineKind::Item->value),
                    'position' => ++$position,
                ];
                if (($item['unit'] ?? null) !== null) {
                    $payload['unit'] = (string) $item['unit'];
                }
                $invoice->items()->create($payload);
            }

            $invoice->load('items');
            $invoice->recalculate();
            $invoice->save();

            $quote->audit('quote.converted', ['invoice_id' => $invoice->id]);

            return $invoice->refresh();
        });
    }

    /**
     * Pro-forma → echte Rechnung (MVP-171): NEUE Nummer aus dem
     * Rechnungskreis, Typwechsel, voller Ausstellungs-Weg danach —
     * die Pro-forma selbst bleibt unangetastet.
     */
    public function proformaToInvoice(Invoice $proforma, User $actor): Invoice {
        if ($proforma->type !== Invoice::TYPE_PROFORMA) {
            throw new \RuntimeException((string) __('Nur Pro-forma-Rechnungen können umgewandelt werden.'));
        }
        app(BillingModeResolver::class)->assertLocalInvoicing($proforma->customer()->firstOrFail());

        return DB::transaction(function () use ($proforma, $actor): Invoice {
            $invoice = Invoice::query()->create([
                'organization_id' => $proforma->organization_id,
                'customer_id' => $proforma->customer_id,
                'project_id' => $proforma->project_id,
                'parent_invoice_id' => $proforma->id,
                'number' => $this->numbers->next((int) $proforma->organization_id, NumberScope::Invoice),
                'status' => InvoiceStatus::Draft,
                'type' => Invoice::TYPE_INVOICE,
                'tax_rate' => $proforma->tax_rate,
                'is_reverse_charge' => (bool) $proforma->is_reverse_charge,
                'property_country' => $proforma->property_country,
                'is_labour_cost_disclosed' => $proforma->is_labour_cost_disclosed,
                'notes' => (string) __('Aus Pro-forma :number', ['number' => $proforma->number]),
                'created_by' => $actor->id,
            ]);

            $position = 0;
            foreach ($proforma->items as $item) {
                $invoice->items()->create([
                    ...$item->carriedLineAttributes(),
                    'organization_id' => $proforma->organization_id,
                    'article_id' => $item->article_id,
                    'description' => $item->description,
                    'quantity' => (string) $item->quantity,
                    'unit' => $item->unit,
                    'unit_price' => $item->unit_price,
                    'discount_percent' => $item->discount_percent,
                    'discount_amount' => $item->discount_amount,
                    'tax_rate' => $item->tax_rate,
                    'position' => ++$position,
                ]);
            }

            // Steuerfall über den Leistungsort der Positionen wie im Rechnungslauf (MVP-1704).
            $invoice->load(['items', 'customer', 'organization']);
            app(InvoiceIssueService::class)->alignTaxCase($invoice);
            $invoice->recalculate();
            $invoice->save();

            $proforma->audit('invoice.proforma_converted', ['invoice_id' => $invoice->id]);

            return $invoice->refresh();
        });
    }
}
