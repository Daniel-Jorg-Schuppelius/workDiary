<?php
/*
 * Created on   : Thu Aug 20 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RetentionService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Enums\Invoicing\InvoiceStatus;
use App\Enums\Invoicing\{RetentionBase, RetentionKind, RetentionStatus};
use App\Models\Invoicing\{Invoice, InvoiceRetention};
use App\Models\Platform\User;
use App\Support\Tz;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sicherheitseinbehalte (Feature 113, MVP-602).
 *
 * **Warum der Einbehalt VOR dem Ausstellen gesetzt werden muss:** Er ist
 * Beleginhalt, kein Lifecycle-Feld. Er steht auf dem PDF („abzüglich 5 %
 * Sicherheitseinbehalt gem. § 17 VOB/B"), und ohne diesen Ausweis ist er
 * rechtlich angreifbar. Ein nachträglich geänderter Einbehalt machte PDF und
 * Datensatz widersprüchlich — genau das, was `MUTABLE_AFTER_ISSUE` verhindert.
 * Nach dem Ausstellen ist nur noch der Lifecycle erlaubt: freigeben oder
 * durch eine Bürgschaft ablösen.
 */
class RetentionService {
    /**
     * Einbehalt anlegen. Bemessung entweder als Prozentsatz ODER als
     * Festbetrag — beides zugleich wäre widersprüchlich.
     */
    public function add(
        Invoice $invoice,
        RetentionKind $kind,
        ?float $percent,
        ?float $fixedAmount,
        ?string $dueOn,
        ?User $actor = null,
        ?string $note = null,
        RetentionBase $baseKind = RetentionBase::Net,
        ?\App\Models\Warranty\WarrantyPeriod $warranty = null,
    ): InvoiceRetention {
        // Gekoppelt an die Gewährleistung (MVP-1282): ihr Ende ist der Freigabetermin, solange keiner gesetzt ist.
        $dueOn ??= $warranty?->ends_on?->toDateString();
        if (! $this->isMutable($invoice)) {
            throw new RuntimeException((string) __('invoicing.retention.locked'));
        }
        if (! $invoice->acceptsRetention()) {
            throw new RuntimeException((string) __('invoicing.retention.final_only'));
        }
        if (($percent === null) === ($fixedAmount === null)) {
            throw new RuntimeException((string) __('invoicing.retention.needs_one_basis'));
        }

        // Prozentsätze rechnen auf die vereinbarte Grundlage; der Deckel
        // gegen zu hohe Einbehalte bleibt der Bruttobetrag, denn nur der wird
        // tatsächlich überwiesen.
        $gross = round($invoice->total?->toFloat() ?? 0.0, 2);
        $base = $this->baseOf($invoice, $baseKind);
        if ($base <= 0.0 || $gross <= 0.0) {
            throw new RuntimeException((string) __('invoicing.retention.no_total'));
        }

        // Anteil präzise (HalfUp auf Cent) statt float-Multiplikation.
        $amount = $percent !== null
            ? Money::ofFloat($base, $invoice->currency, 2)->percentage($percent)->toFloat()
            : round((float) $fixedAmount, 2);
        if ($amount <= 0.0) {
            throw new RuntimeException((string) __('invoicing.retention.amount_positive'));
        }

        // Die Summe aller Einbehalte darf den Beleg nicht übersteigen: Ein
        // negativer Zahlbetrag ist keine Sicherheit, sondern ein Rechenfehler.
        if (round($this->openAmountOf($invoice) + $amount, 2) > $gross) {
            throw new RuntimeException((string) __('invoicing.retention.exceeds_total'));
        }

        return DB::transaction(function () use ($invoice, $kind, $percent, $baseKind, $base, $amount, $dueOn, $actor, $note, $warranty): InvoiceRetention {
            $retention = InvoiceRetention::query()->create([
                'organization_id' => $invoice->organization_id,
                'invoice_id' => $invoice->id,
                'kind' => $kind->value,
                'percent' => $percent,
                'base_kind' => $baseKind->value,
                'base_amount' => $base,
                'amount' => $amount,
                'currency' => $invoice->currency->value,
                'due_on' => $dueOn,
                'warranty_period_id' => $warranty?->id,
                'status' => RetentionStatus::Open->value,
                'note' => $note,
                'created_by' => $actor?->id,
            ]);

            $invoice->audit('invoice.retention_added', [
                'kind' => $kind->value,
                'base_kind' => $baseKind->value,
                // Rohwerte in den Audit-Payload (Hash-Ketten-Regel): keine
                // gecasteten Money-/Enum-Objekte.
                'amount' => (string) $amount,
                'percent' => $percent === null ? null : (string) $percent,
                'due_on' => $dueOn,
            ]);

            return $retention;
        });
    }

    /**
     * Prozent-Einbehalte eines Entwurfs folgen seiner Summe; mit der Ausstellung
     * stehen sie fest. Ohne positive Grundlage bleibt nichts einzubehalten.
     */
    public function rebase(Invoice $invoice): void {
        if (! $this->isMutable($invoice)) {
            return;
        }

        $retentions = $invoice->retentions()
            ->where('status', RetentionStatus::Open->value)
            ->whereNotNull('percent')
            ->get();
        foreach ($retentions as $retention) {
            $percent = $retention->percent?->getNumericValue();
            if ($percent === null) {
                continue;
            }
            $base = Money::ofFloat(max(0.0, $this->baseOf($invoice, $retention->base_kind ?? RetentionBase::Net)), $invoice->currency, 2);
            $retention->forceFill(['base_amount' => $base, 'amount' => $base->percentage($percent)])->save();
        }
    }

    /**
     * Einbehalt freigeben — ab jetzt ein ganz normaler offener Posten.
     *
     * Ein durch Bürgschaft abgelöster Einbehalt ist bereits ausgezahlt: Seine
     * Freigabe beendet nur den Sicherungszweck (die Urkunde gehört zurück),
     * der Auszahlungstag bleibt stehen und es entsteht keine Forderung.
     */
    public function release(InvoiceRetention $retention, ?User $actor = null, ?string $note = null): InvoiceRetention {
        return DB::transaction(function () use ($retention, $note): InvoiceRetention {
            // Unter der Sperre neu lesen: Freigabe und Ablösung durch eine Bürgschaft können sich kreuzen.
            $retention = InvoiceRetention::query()->lockForUpdate()->findOrFail($retention->id);
            $previous = $retention->status;
            if (! $previous->canTransitionTo(RetentionStatus::Released)) {
                throw new RuntimeException((string) __('invoicing.retention.not_open'));
            }

            $retention->forceFill([
                'status' => RetentionStatus::Released->value,
                'released_on' => $previous === RetentionStatus::Secured
                    ? $retention->getAttributes()['released_on']
                    : Tz::today($retention->organization)->toDateString(),
                'note' => $note ?? $retention->note,
            ])->save();

            $invoice = $retention->invoice;
            $invoice?->audit('invoice.retention_released', [
                'retention_id' => $retention->id,
                'amount' => (string) $retention->getAttributes()['amount'],
                'from' => $previous->value,
            ]);
            // Der freigegebene Betrag ist fällig: Eine bis dahin gedeckte Rechnung ist es nicht mehr.
            if ($invoice !== null && $previous === RetentionStatus::Open) {
                app(InvoiceSettlement::class)->syncAfterRetentionDue($invoice, $retention->amount->toFloat());
            }

            return $retention->refresh();
        });
    }

    /**
     * Offener Einbehalt eines Belegs — die Zahl, um die der fällige Betrag
     * gemindert ist. Überfällige Einbehalte zählen NICHT mehr mit: Ab dem
     * Freigabetermin ist der Betrag fällig, auch wenn niemand den Status
     * gepflegt hat. Sonst wäre ein vergessener Einbehalt eine dauerhafte
     * Mahnsperre.
     */
    public function openAmountOf(Invoice $invoice): float {
        return round((float) $invoice->retentions()
            ->where('status', RetentionStatus::Open->value)
            ->where(function ($query): void {
                $query->whereNull('due_on')->orWhereDate('due_on', '>=', Tz::today()->toDateString());
            })
            ->sum('amount'), 2);
    }

    /** Zahlbetrag des Belegs = Summe minus offener Einbehalt. */
    public function payableAmountOf(Invoice $invoice): float {
        return round(($invoice->total?->toFloat() ?? 0.0) - $this->openAmountOf($invoice), 2);
    }

    /** Bemessungsgrundlage; in der Schlussrechnung die Gesamtleistung, nicht der Rest nach den Abschlägen. */
    private function baseOf(Invoice $invoice, RetentionBase $baseKind): float {
        if ($invoice->type === Invoice::TYPE_FINAL) {
            $performance = $invoice->performanceTotals();

            return round(($baseKind === RetentionBase::Net ? $performance['subtotal'] : $performance['total'])->toFloat(), 2);
        }

        return round(($baseKind === RetentionBase::Net ? $invoice->subtotal : $invoice->total)?->toFloat() ?? 0.0, 2);
    }

    /** Nur solange der Beleg fachlich änderbar ist (Entwurf/Pro-forma). */
    private function isMutable(Invoice $invoice): bool {
        return $invoice->status === InvoiceStatus::Draft;
    }
}
