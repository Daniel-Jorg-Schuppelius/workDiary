<?php
/*
 * Created on   : Fri Jul 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CashBookService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Finance;

use App\Events\Invoicing\{InvoicePaymentReceived, InvoicePaymentReverted};
use App\Models\Finance\{CashDailyClosing, CashEntry, CashRegister};
use App\Models\Invoicing\Invoice;
use App\Services\Invoicing\InvoiceSettlement;
use App\Support\Query\DateRange;
use App\Support\Tz;
use Carbon\{Carbon, CarbonInterface};
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Kassenbuch (MVP-414) — EINZIGE Schreibstelle für Kasseneinträge (Muster
 * AgileEvent::record): fortlaufende lückenlose seq_no je Kasse, append-only
 * Hash-Kette (HashChained), Korrektur nur als Storno-Gegenbuchung, keine
 * Buchung in abgeschlossene Tage. Abgrenzung: kein POS/§ 146a AO — das
 * Kassenbuch dokumentiert Bargeschäfte, es erzeugt keine Kassenbelege
 * mit TSE-Signatur.
 */
class CashBookService implements \App\Services\Passenger\Contracts\CashBookPosting {
    public function __construct(private readonly InvoiceSettlement $settlement) {}

    /**
     * Bareinnahme/-ausgabe erfassen.
     *
     * @param  array{booked_on: string, direction: string, amount: float|string, purpose: string,
     *               tax_rate?: float|string|null, counterparty?: string|null, invoice_id?: int|null,
     *               created_by?: int|null}  $data
     */
    public function record(CashRegister $register, array $data): CashEntry {
        $bookedOn = Carbon::parse((string) $data['booked_on']);

        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            throw new InvalidArgumentException((string) __('Kassenbetrag muss positiv sein (Richtung über die Buchungsrichtung).'));
        }

        // Eine Bareinnahme gleicht nur einen Beleg aus, der Zahlungen annimmt — nie Entwurf, Storno oder Gutschrift
        // (Sicherheitsaudit 2026-10-04, li-1).
        $invoice = ($data['invoice_id'] ?? null) !== null && $data['direction'] === CashEntry::DIRECTION_IN
            ? Invoice::query()->find($data['invoice_id'])
            : null;
        if ($invoice !== null && ! $this->settlement->isSettleable($invoice)) {
            throw new InvalidArgumentException((string) __('Auf diese Rechnung lässt sich keine Zahlung buchen (Entwurf, storniert oder Gutschrift).'));
        }

        return DB::transaction(function () use ($register, $data, $bookedOn, $amount, $invoice): CashEntry {
            // Vollaudit 2026-07 (N1): gemeinsame Registersperre mit closeDay() —
            // Abschluss- und Bestandsprüfung erst NACH Sperrerwerb, sonst Race
            // Tagesabschluss vs. parallele Buchung.
            $this->lockRegister($register);
            $this->assertNotClosed($register, $bookedOn);

            // Vollaudit 2026-07 (M36): eine Barkasse kann physisch nie negativ
            // sein — Ausgaben über den Bestand zum Buchungstag sind unzulässig.
            if ($data['direction'] === CashEntry::DIRECTION_OUT
                && round($this->lowestBalanceFrom($register, $bookedOn) - $amount, 2) < 0.0) {
                throw new InvalidArgumentException((string) __('Die Ausgabe übersteigt den Kassenbestand — der Bestand darf nicht negativ werden.'));
            }

            $entry = CashEntry::create([
                'organization_id' => $register->organization_id,
                'cash_register_id' => $register->id,
                'seq_no' => $this->nextSeqNo($register),
                'booked_on' => $bookedOn->toDateString(),
                'direction' => $data['direction'],
                'amount' => (string) $amount,
                'tax_rate' => $data['tax_rate'] ?? null,
                'purpose' => (string) $data['purpose'],
                'counterparty' => $data['counterparty'] ?? null,
                'invoice_id' => $data['invoice_id'] ?? null,
                'created_by' => $data['created_by'] ?? null,
            ]);

            if ($invoice !== null) {
                $this->settlement->sync($invoice, $bookedOn);
                InvoicePaymentReceived::dispatch($invoice);
            }

            return $entry;
        });
    }

    /**
     * Storno-Gegenbuchung (GoBD: nie löschen/ändern): umgekehrte Richtung,
     * gleicher Betrag, Pflicht-Begründung; das Original bleibt unangetastet.
     */
    public function reverse(CashEntry $original, string $reason, ?int $userId = null, ?CarbonInterface $bookedOn = null): CashEntry {
        if ($original->reversal_of_id !== null) {
            throw new InvalidArgumentException((string) __('Eine Storno-Buchung kann nicht erneut storniert werden.'));
        }

        /** @var CashRegister $register */
        $register = $original->register()->firstOrFail();
        $bookedOn = Carbon::parse(($bookedOn ?? Tz::today())->toDateString());

        // Bewusst KEIN Negativsaldo-Guard: das Storno korrigiert eine
        // Fehlbuchung — es muss auch dann möglich sein, wenn der rechnerische
        // Bestand dadurch vorübergehend unter den Ausweis fällt.
        return DB::transaction(function () use ($original, $register, $bookedOn, $reason, $userId): CashEntry {
            $reversal = $this->writeReversal($original, $register, $bookedOn, $reason, $userId);

            // Die stornierte Einnahme deckt die Rechnung nicht mehr: Zahlstatus neu bestimmen.
            $invoice = $original->direction === CashEntry::DIRECTION_IN && $original->invoice_id !== null
                ? Invoice::query()->find($original->invoice_id)
                : null;
            if ($invoice !== null && $this->settlement->sync($invoice)->lowered()) {
                InvoicePaymentReverted::dispatch($invoice);
            }

            return $reversal;
        });
    }

    private function writeReversal(CashEntry $original, CashRegister $register, CarbonInterface $bookedOn, string $reason, ?int $userId): CashEntry {
        // Vollaudit 2026-07 (N1): Sperre + Prüfungen innerhalb der Transaktion.
        $this->lockRegister($register);
        $this->assertNotClosed($register, $bookedOn);

        $alreadyReversed = CashEntry::query()
            ->where('reversal_of_id', $original->id)
            ->exists();
        if ($alreadyReversed) {
            throw new InvalidArgumentException((string) __('Dieser Eintrag wurde bereits storniert.'));
        }

        return CashEntry::create([
            'organization_id' => $original->organization_id,
            'cash_register_id' => $original->cash_register_id,
            'seq_no' => $this->nextSeqNo($register),
            'booked_on' => $bookedOn->toDateString(),
            'direction' => $original->direction === CashEntry::DIRECTION_IN ? CashEntry::DIRECTION_OUT : CashEntry::DIRECTION_IN,
            'amount' => $original->amount,
            'tax_rate' => $original->tax_rate,
            'purpose' => (string) __('Storno zu Beleg #:seq: :reason', ['seq' => $original->seq_no, 'reason' => $reason]),
            'counterparty' => $original->counterparty,
            'reversal_of_id' => $original->id,
            'created_by' => $userId,
        ]);
    }

    /**
     * Tagesabschluss mit Kassensturz: friert alle Buchungen bis einschließlich
     * `$closingDate` ein und protokolliert Soll/Ist/Differenz.
     */
    public function closeDay(CashRegister $register, CarbonInterface $closingDate, float $countedBalance, ?string $note = null, ?int $userId = null): CashDailyClosing {
        $closingDate = Carbon::parse($closingDate->toDateString());

        return DB::transaction(function () use ($register, $closingDate, $countedBalance, $note, $userId): CashDailyClosing {
            // Vollaudit 2026-07 (N1): dieselbe Registersperre wie record()/
            // reverse() — der Sollbestand wird erst unter Sperre ermittelt,
            // damit keine parallele Buchung zwischen Berechnung und Abschluss rutscht.
            $this->lockRegister($register);

            $last = $register->lastClosingDate();
            if ($last !== null && $closingDate->lessThanOrEqualTo($last)) {
                throw new InvalidArgumentException((string) __('Für dieses Datum existiert bereits ein Tagesabschluss.'));
            }

            $expected = $this->balanceAsOf($register, $closingDate);

            return CashDailyClosing::create([
                'organization_id' => $register->organization_id,
                'cash_register_id' => $register->id,
                'closing_date' => $closingDate->toDateString(),
                'expected_balance' => (string) $expected,
                'counted_balance' => (string) round($countedBalance, 2),
                'difference' => (string) round($countedBalance - $expected, 2),
                'note' => $note,
                'closed_by' => $userId,
            ]);
        });
    }

    /** Laufender Kassensaldo (Anfangsbestand + Einnahmen − Ausgaben). */
    public function balance(CashRegister $register): float {
        return $this->balanceAsOf($register, null);
    }

    public function balanceAsOf(CashRegister $register, ?CarbonInterface $date): float {
        $query = CashEntry::query()->where('cash_register_id', $register->id);
        if ($date !== null) {
            $query->whereDate('booked_on', '<=', $date->toDateString());
        }

        $in = (float) (clone $query)->where('direction', CashEntry::DIRECTION_IN)->sum('amount');
        $out = (float) (clone $query)->where('direction', CashEntry::DIRECTION_OUT)->sum('amount');

        return round(($register->opening_balance?->toFloat() ?? 0.0) + $in - $out, 2);
    }

    /**
     * Kleinster Tagesendbestand ab dem Buchungstag: Eine rückdatierte Ausgabe
     * mindert auch jeden späteren Tag.
     */
    private function lowestBalanceFrom(CashRegister $register, CarbonInterface $from): float {
        $balance = $this->balanceAsOf($register, $from);
        $lowest = $balance;
        $later = CashEntry::query()
            ->where('cash_register_id', $register->id)
            ->where('booked_on', '>=', DateRange::dayAfter($from))
            ->orderBy('booked_on')
            ->get();

        foreach ($later->groupBy(static fn (CashEntry $entry): string => $entry->booked_on->toDateString()) as $day) {
            $balance += $day->sum(static fn (CashEntry $entry): float => $entry->signedAmount());
            $lowest = min($lowest, $balance);
        }

        return round($lowest, 2);
    }

    /** Buchungen in abgeschlossene Tage sind unzulässig (GoBD-Festschreibung). */
    private function assertNotClosed(CashRegister $register, CarbonInterface $bookedOn): void {
        $last = $register->lastClosingDate();
        if ($last !== null && Carbon::parse($bookedOn->toDateString())->lessThanOrEqualTo($last)) {
            throw new InvalidArgumentException(
                (string) __('Der Tag ist bereits abgeschlossen (letzter Abschluss: :date) — Korrektur nur als Storno mit neuem Datum.', ['date' => $last->format('d.m.Y')]),
            );
        }
    }

    /**
     * Gemeinsame Registersperre: serialisiert Buchung, Storno und
     * Tagesabschluss je Kasse (Vollaudit 2026-07, N1). Nur innerhalb
     * einer Transaktion aufrufen; wiederholter Erwerb ist wirkungslos.
     */
    private function lockRegister(CashRegister $register): void {
        CashRegister::query()->withoutGlobalScopes()->whereKey($register->id)->lockForUpdate()->first();
    }

    /** Lückenlose fortlaufende Belegnummer je Kasse (unter Registersperre). */
    private function nextSeqNo(CashRegister $register): int {
        // Registerzeile sperren, damit parallele Buchungen keine seq_no doppeln.
        $this->lockRegister($register);

        return (int) CashEntry::query()
            ->withoutGlobalScopes()
            ->where('cash_register_id', $register->id)
            ->max('seq_no') + 1;
    }
}
