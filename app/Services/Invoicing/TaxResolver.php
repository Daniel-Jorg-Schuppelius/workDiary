<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TaxResolver.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Enums\Finance\TaxRuleStatus;
use App\Enums\Invoicing\PlaceOfSupplyKind;
use App\Models\Customer\Customer;
use App\Models\Finance\TaxRule;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\Organization;
use App\Support\Tz;
use CommonToolkit\Helper\Data\Validator;

/**
 * Länderspezifische Steuerlogik der LOKALEN Fakturierung (Restpunkt 68,
 * ausgebaut in Phase 23 / MVP-239): stichtagsfähige Auflösung über die
 * versionierte Steuerregelmatrix (tax_rules; Org-Zeilen überschreiben den
 * ausgelieferten Katalog) mit EXPLIZITEM Fallback auf den statischen
 * Katalog (config/taxation.php).
 *
 *  - Inland: Org-Override (settings.invoicing.default_tax_rate), sonst
 *    Regelmatrix (Kategorie + Leistungsdatum), sonst statischer Katalog.
 *  - Inland mit Kundenmerkmal „Leistungsempfänger schuldet die Steuer“
 *    (§ 13b Abs. 2 und 5 UStG, z. B. Bauleistungen an Bauleistende, MVP-1622):
 *    0 %, Kategorie AE, Pflichthinweis nach § 14a Abs. 5 UStG.
 *  - EU-Ausland B2B mit formal gültiger USt-IdNr.: Leistungen 0 % + Reverse
 *    Charge (EN 16931 Kategorie AE) + Pflichthinweis; Waren als steuerfreie
 *    innergemeinschaftliche Lieferung (Kategorie K, § 4 Nr. 1 Buchst. b,
 *    § 6a UStG) ohne Reverse-Charge-Merkmal (MVP-1731).
 *  - EU-B2C: Verkäuferland-Satz (MVP, bewusst KEIN stiller OSS/IOSS-
 *    Automatismus — MVP-241-Abgrenzung).
 *  - Drittland: 0 %; Waren als Ausfuhrlieferung (Kategorie G), Leistungen
 *    nicht im Inland steuerbar (Kategorie O, § 3a Abs. 2 UStG, MVP-1684).
 *    Die eingefrorene Kategorie lesen E-Rechnung, Befreiungshinweis und
 *    Buchhaltung gleichermaßen.
 *  - Leistungsort (MVP-1688, {@see PlaceOfSupply}): Grundstücksleistungen am
 *    Ort des Grundstücks für alle Empfänger (§ 3a Abs. 3 Nr. 1), im Inland
 *    deutsche Steuer bzw. § 13b, im Ausland O. An Verbraucher im Drittland
 *    sind Katalogleistungen nicht steuerbar (§ 3a Abs. 4, O), übrige
 *    Leistungen tragen deutsche Steuer (§ 3a Abs. 1). Ein Verbraucher schuldet
 *    nie selbst die Steuer. Unternehmen und Waren wie oben.
 * Keine Kursumrechnung — Beträge bleiben in der Belegwährung des Kunden.
 */
class TaxResolver {
    /**
     * @return array{rate: string, reverse_charge: bool, note: ?string, category: string, rule: ?array{id: int, source: ?string, valid_from: string, org_override: bool}}
     */
    public function resolve(Organization $organization, Customer $customer, ?\DateTimeInterface $onDate = null, string $category = 'services', ?PlaceOfSupply $place = null): array {
        $onDate ??= Tz::today($organization);

        // Kleinunternehmer § 19 UStG (Feature 066, MVP-163): kein
        // Steuerausweis — hat Vorrang vor Regelmatrix/Reverse Charge.
        $smallBusiness = (string) data_get((array) ($organization->settings ?? []), 'einvoice.small_business', '0');
        if ($smallBusiness === '1') {
            return [
                'rate' => '0.00',
                'reverse_charge' => false,
                'note' => (string) __('Keine Umsatzsteuer gemäß § 19 UStG (Kleinunternehmerregelung).'),
                'category' => 'E',
                'rule' => null,
            ];
        }

        $sellerCountry = $this->sellerCountry($organization);
        $buyerCountry = strtoupper(trim((string) ($customer->country ?? ''))) ?: $sellerCountry;
        $services = $category !== 'goods';
        $consumer = (bool) $customer->is_consumer;
        // § 13b Abs. 5 UStG: Steuerschuldner ist nur ein Unternehmer.
        $reverseChargeRecipient = (bool) $customer->is_reverse_charge_recipient && ! $consumer;
        $place ??= new PlaceOfSupply(app(PlaceOfSupplyResolver::class)->organizationDefault($organization));

        // Grundstück (§ 3a Abs. 3 Nr. 1): Ort des Grundstücks, gleich wer empfängt; ohne Angabe im Inland.
        if ($services && $place->kind === PlaceOfSupplyKind::Property) {
            if (($place->propertyCountry ?? $sellerCountry) !== $sellerCountry) {
                return ['rate' => '0.00', 'reverse_charge' => false, 'note' => (string) config('taxation.notes.property_abroad'), 'category' => 'O', 'rule' => null];
            }

            return $reverseChargeRecipient ? $this->domesticReverseCharge() : $this->domestic($organization, $sellerCountry, $category, $onDate);
        }

        if ($buyerCountry === $sellerCountry && $reverseChargeRecipient) {
            return $this->domesticReverseCharge();
        }

        if ($buyerCountry === $sellerCountry) {
            return $this->domestic($organization, $sellerCountry, $category, $onDate);
        }

        $eu = array_map('strtoupper', (array) config('taxation.eu_countries', []));
        $vatId = (string) ($customer->vat_id ?? '');

        // EU-B2B mit formal gültiger USt-IdNr.: Ware als innergemeinschaftliche Lieferung (K), Leistung mit Reverse Charge (AE).
        if (in_array($buyerCountry, $eu, true) && ! $consumer && $vatId !== '' && Validator::isValidVatId($vatId)) {
            if (! $services) {
                // Steuerfrei beim Lieferer, keine Steuerschuld des Empfängers — kein Reverse-Charge-Merkmal.
                $rule = $this->ruleFor((int) $organization->id, $sellerCountry, $category, 'intra_community', $onDate);

                return [
                    'rate' => '0.00',
                    'reverse_charge' => false,
                    'note' => $rule !== null && $rule->note !== null ? $rule->note : (string) config('taxation.notes.intra_community'),
                    'category' => 'K',
                    'rule' => $rule !== null ? $this->ruleMeta($rule) : null,
                ];
            }
            $rule = $this->ruleFor((int) $organization->id, $sellerCountry, $category, 'reverse_charge', $onDate);
            $note = $rule !== null && $rule->note !== null ? $rule->note : (string) config('taxation.notes.reverse_charge');

            return [
                'rate' => '0.00',
                'reverse_charge' => true,
                'note' => $note,
                'category' => 'AE',
                'rule' => $rule !== null ? $this->ruleMeta($rule) : null,
            ];
        }

        // EU-B2C (keine/ungültige USt-ID): Verkäuferland-Satz (kein OSS-Automatismus).
        if (in_array($buyerCountry, $eu, true)) {
            return $this->sellerRate($organization, $sellerCountry, $category, $onDate);
        }

        // Verbraucher im Drittland: Katalogleistung am Wohnsitz (§ 3a Abs. 4), sonst am Sitz des Leistenden (§ 3a Abs. 1).
        if ($services && $consumer) {
            return $place->kind === PlaceOfSupplyKind::Catalog
                ? ['rate' => '0.00', 'reverse_charge' => false, 'note' => (string) config('taxation.notes.catalog_third_country'), 'category' => 'O', 'rule' => null]
                : $this->sellerRate($organization, $sellerCountry, $category, $onDate);
        }

        // Drittland: Ware als Ausfuhr (G), Leistung nicht im Inland steuerbar (O).
        $goods = ! $services;
        $rule = $this->ruleFor((int) $organization->id, $sellerCountry, $category, 'export', $onDate);
        // Die Regel „export“ der Leistungen nennt § 3a; Waren brauchen den Ausfuhrhinweis.
        $note = $rule !== null && $rule->note !== null && (! $goods || $rule->category === $category)
            ? $rule->note
            : (string) config($goods ? 'taxation.notes.export_goods' : 'taxation.notes.export');

        return [
            'rate' => '0.00',
            'reverse_charge' => false,
            'note' => $note,
            'category' => $goods ? 'G' : 'O',
            'rule' => $rule !== null ? $this->ruleMeta($rule) : null,
        ];
    }

    /**
     * Steuerfälle eines Belegs je Leistungsort seiner Positionen (MVP-1688),
     * ohne Doppel. Mehr als einer: Der Beleg ist zu teilen, eine Rechnung
     * trägt einen Steuerfall.
     *
     * @return non-empty-list<array{rate: string, reverse_charge: bool, note: ?string, category: string, rule: ?array{id: int, source: ?string, valid_from: string, org_override: bool}}>
     */
    public function casesForInvoice(Invoice $invoice, ?\DateTimeInterface $onDate = null): array {
        $organization = $invoice->organization;
        if (! $organization instanceof Organization) {
            throw new \LogicException('Steuerfall ohne Organisation.');
        }

        return $this->casesFor(
            $organization,
            $invoice->customer,
            $onDate ?? $invoice->serviceDateTo() ?? Tz::today($organization),
            $invoice->isMaterial() ? 'goods' : 'services',
            app(PlaceOfSupplyResolver::class)->forInvoice($invoice),
        );
    }

    /**
     * Steuerfälle, die das Ausstellen eines Entwurfs einfriert (MVP-1720) —
     * dieselbe Quelle für Ausstellen, E-Rechnung und Buchhaltungsprogramme:
     * der eigene Beleg je Leistungsort seiner Positionen, Storno und
     * Gutschrift der Fall ihres Originals (sonst wichen Kopf und übernommene
     * Positionskategorien ab), importierte Belege nach Kunde und Vorgabe der
     * Organisation. Mehr als einer: Der Beleg ist zu teilen.
     *
     * @return non-empty-list<array{rate: string, reverse_charge: bool, note: ?string, category: string, rule: mixed}>
     */
    public function casesToFreeze(Invoice $invoice, ?\DateTimeInterface $onDate = null): array {
        if ($invoice->derivesTaxCase()) {
            return $this->casesForInvoice($invoice, $onDate);
        }
        $original = $invoice->parent;
        $category = trim((string) data_get($original?->tax_context, 'category', ''));
        if ($original !== null && ! $original->is($invoice) && $category !== '') {
            // Der Hinweis steht im übernommenen Text, nicht im Fall.
            return [[
                'rate' => (string) data_get($original->tax_context, 'rate', ''),
                'reverse_charge' => (bool) data_get($original->tax_context, 'is_reverse_charge', false),
                'note' => null,
                'category' => $category,
                'rule' => data_get($original->tax_context, 'rule'),
            ]];
        }
        $organization = $invoice->organization ?? throw new \LogicException('Steuerfall ohne Organisation.');

        return [$this->resolve($organization, $invoice->customer, $onDate ?? $invoice->serviceDateTo() ?? Tz::today($organization), $invoice->isMaterial() ? 'goods' : 'services')];
    }

    /**
     * @param  list<PlaceOfSupply>  $places  leer = Vorgabe der Organisation
     * @return non-empty-list<array{rate: string, reverse_charge: bool, note: ?string, category: string, rule: ?array{id: int, source: ?string, valid_from: string, org_override: bool}}>
     */
    public function casesFor(Organization $organization, Customer $customer, ?\DateTimeInterface $onDate, string $category, array $places): array {
        $cases = [];
        foreach ($places !== [] ? $places : [null] as $place) {
            $case = $this->resolve($organization, $customer, $onDate, $category, $place);
            // Derselbe Fall aus zwei Gründen (etwa O nach § 3a Abs. 3 und Abs. 4) bleibt einer; der erste Hinweis gilt.
            $cases[$case['category'] . '|' . ($case['reverse_charge'] ? '1' : '0') . '|' . $case['rate']] ??= $case;
        }

        return array_values($cases);
    }

    /**
     * Stichtagsfähige Regel (MVP-239): Org-Zeilen vor Katalog; innerhalb
     * die jüngste zum Stichtag gültige aktive Regel. Kategorie fällt auf
     * 'services' zurück, wenn für die konkrete Kategorie nichts existiert.
     */
    public function ruleFor(int $organizationId, string $country, string $category, string $rateType, \DateTimeInterface $onDate): ?TaxRule {
        foreach ([$organizationId, null] as $owner) {
            foreach (array_unique([$category, 'services']) as $lookupCategory) {
                $rule = TaxRule::query()
                    ->where('status', TaxRuleStatus::Active)
                    ->where('country', strtoupper($country))
                    ->where('category', $lookupCategory)
                    ->where('rate_type', $rateType)
                    ->whereDate('valid_from', '<=', $onDate)
                    ->where(fn($q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $onDate))
                    ->when($owner === null, fn($q) => $q->whereNull('organization_id'), fn($q) => $q->where('organization_id', $owner))
                    ->orderByDesc('valid_from')
                    ->first();
                if ($rule !== null) {
                    return $rule;
                }
            }
        }

        return null;
    }

    /**
     * Überschneidungsprüfung (MVP-238/242): keine zwei aktiven Regeln für
     * denselben fachlichen Gültigkeitsbereich mit überlappendem Zeitraum.
     */
    public function assertNoOverlap(TaxRule $candidate): void {
        $overlap = TaxRule::query()
            ->where('status', TaxRuleStatus::Active)
            ->whereKeyNot($candidate->id ?? 0)
            ->where('country', $candidate->country)
            ->where('category', $candidate->category)
            ->where('rate_type', $candidate->rate_type)
            ->when($candidate->region === null, fn($q) => $q->whereNull('region'), fn($q) => $q->where('region', $candidate->region))
            ->when($candidate->organization_id === null, fn($q) => $q->whereNull('organization_id'), fn($q) => $q->where('organization_id', $candidate->organization_id))
            ->where(function ($q) use ($candidate): void {
                $q->where(fn($w) => $w->whereNull('valid_to')->orWhereDate('valid_to', '>=', $candidate->valid_from));
                if ($candidate->valid_to !== null) {
                    $q->whereDate('valid_from', '<=', $candidate->valid_to);
                }
            })
            ->exists();

        if ($overlap) {
            throw new \RuntimeException((string) __('Überschneidung: für :country/:category/:type existiert bereits eine aktive Regel im Zeitraum.', [
                'country' => $candidate->country,
                'category' => $candidate->category,
                'type' => $candidate->rate_type,
            ]));
        }
    }

    public function sellerCountry(Organization $organization): string {
        $settings = (array) ($organization->settings ?? []);
        $country = strtoupper(trim((string) data_get($settings, 'einvoice.country', '')));

        return $country !== '' ? $country : 'DE';
    }

    /** Regelsatz des Landes laut Katalog — auch der Satz der Eigenberechnung bei Steuerschuld des Empfängers (MVP-1621). */
    public function standardRate(string $country): string {
        return (string) config("taxation.rates.{$country}.standard", config('taxation.rates.DE.standard', '19.00'));
    }

    /**
     * Inland: expliziter Org-Override vor Regelmatrix vor statischem Katalog
     * (bewusst NICHT Setting::get — das fiele auf den config-Default 19.00
     * zurück und würde den Katalog aushebeln).
     *
     * @return array{rate: string, reverse_charge: bool, note: ?string, category: string, rule: ?array{id: int, source: ?string, valid_from: string, org_override: bool}}
     */
    private function domestic(Organization $organization, string $sellerCountry, string $category, \DateTimeInterface $onDate): array {
        $override = trim((string) data_get((array) ($organization->settings ?? []), 'invoicing.default_tax_rate', ''));
        if ($override !== '') {
            return ['rate' => $override, 'reverse_charge' => false, 'note' => null, 'category' => 'S', 'rule' => null];
        }

        $rule = $this->ruleFor((int) $organization->id, $sellerCountry, $category, 'standard', $onDate);
        if ($rule !== null) {
            return [
                'rate' => $rule->rate?->getNumericValue() ?? '0.00',
                'reverse_charge' => false,
                'note' => $rule->note,
                'category' => 'S',
                'rule' => $this->ruleMeta($rule),
            ];
        }

        // Expliziter Fallback (MVP-239): statischer Katalog.
        return ['rate' => $this->standardRate($sellerCountry), 'reverse_charge' => false, 'note' => null, 'category' => 'S', 'rule' => null];
    }

    /**
     * Satz des Verkäuferlands ohne Org-Override, wie bei EU-Verbrauchern.
     *
     * @return array{rate: string, reverse_charge: bool, note: ?string, category: string, rule: ?array{id: int, source: ?string, valid_from: string, org_override: bool}}
     */
    private function sellerRate(Organization $organization, string $sellerCountry, string $category, \DateTimeInterface $onDate): array {
        $rule = $this->ruleFor((int) $organization->id, $sellerCountry, $category, 'standard', $onDate);

        return [
            'rate' => $rule?->rate?->getNumericValue() ?? $this->standardRate($sellerCountry),
            'reverse_charge' => false,
            'note' => $rule?->note,
            'category' => 'S',
            'rule' => $rule !== null ? $this->ruleMeta($rule) : null,
        ];
    }

    /** @return array{rate: string, reverse_charge: bool, note: ?string, category: string, rule: null} */
    private function domesticReverseCharge(): array {
        return [
            'rate' => '0.00',
            'reverse_charge' => true,
            'note' => (string) config('taxation.notes.reverse_charge_domestic'),
            'category' => 'AE',
            'rule' => null,
        ];
    }

    /** @return array{id: int, source: ?string, valid_from: string, org_override: bool} */
    private function ruleMeta(TaxRule $rule): array {
        return [
            'id' => (int) $rule->id,
            'source' => $rule->source,
            'valid_from' => $rule->valid_from->toDateString(),
            'org_override' => $rule->organization_id !== null,
        ];
    }
}
