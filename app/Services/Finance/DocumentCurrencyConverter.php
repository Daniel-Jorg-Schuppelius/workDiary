<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentCurrencyConverter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Platform\Organization;
use App\Services\Accounting\{ExchangeRateService, JournalService};
use App\Support\Setting;
use Carbon\CarbonInterface;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\Decimal;

/**
 * Bankbetrag und Belegbetrag in verschiedenen Währungen (Feature 187, MVP-2015).
 *
 * Der Zahlungsabgleich muss nur erkennen, ob eine Zahlung zum Beleg passt —
 * dafür genügt der jüngste hinterlegte Kurs. Gebucht wird nie mit ihm: Der
 * tatsächliche Kurs der Zahlung ergibt sich aus Belegbetrag und Bankbetrag.
 */
final class DocumentCurrencyConverter {
    /** Vorgabe der Kursabweichung in Prozent, die noch als „passt zum Kurs“ gilt. */
    public const float DEFAULT_TOLERANCE_PERCENT = 5.0;

    /** @var array<string, Decimal|null> Kurse je Organisation, Währungspaar und Monat (Abgleich fragt je Kandidat). */
    private array $known = [];

    public function __construct(private readonly ExchangeRateService $rates) {}

    /** Belegwährung je Einheit der Umsatzwährung; null ohne hinterlegten Kurs oder wenn keine Seite die Buchwährung ist. */
    public function rate(Organization $organization, CurrencyCode $transaction, CurrencyCode $document, CarbonInterface $on): ?Decimal {
        $key = implode('|', [$organization->id, $transaction->value, $document->value, $on->format('Y-m')]);
        if (! array_key_exists($key, $this->known)) {
            // JournalService hängt am Buchungskreis des Abgleichs — erst hier auflösen.
            $base = app(JournalService::class)->baseCurrency($organization);
            $this->known[$key] = match (true) {
                $transaction === $base => $this->rates->latestFor($organization, $document, $on)?->rate,
                $document === $base => $this->inverse($this->rates->latestFor($organization, $transaction, $on)?->rate),
                default => null,
            };
        }

        return $this->known[$key];
    }

    /** Erwarteter Belegbetrag zu einem Bankbetrag; null ohne Kurs. */
    public function toDocument(Organization $organization, float $amount, CurrencyCode $transaction, CurrencyCode $document, CarbonInterface $on): ?float {
        $rate = $this->rate($organization, $transaction, $document, $on);

        return $rate === null ? null : Decimal::of((string) $amount, 2)->times($rate, 2)->toFloat();
    }

    /** Kursabweichung der Organisation in Prozent (`finance.reconciliation.exchange_percent`). */
    public function tolerancePercent(): float {
        $value = Setting::get('finance.reconciliation.exchange_percent', self::DEFAULT_TOLERANCE_PERCENT);

        return max(0.0, (float) ($value ?? self::DEFAULT_TOLERANCE_PERCENT));
    }

    private function inverse(?Decimal $rate): ?Decimal {
        return $rate === null ? null : Decimal::of('1', 10)->dividedBy($rate, 10);
    }
}
