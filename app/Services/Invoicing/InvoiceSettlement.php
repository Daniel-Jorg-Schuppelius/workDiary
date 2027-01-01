<?php
/*
 * Created on   : Sun Oct 04 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoiceSettlement.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Enums\Finance\{AccountingEntryStatus, AllocationKind};
use App\Enums\Invoicing\{InvoiceStatus, OnlinePaymentStatus};
use App\Models\Accounting\{AccountingEntry, AccountingOpenItem};
use App\Models\Finance\{CashEntry, PaymentAllocation};
use App\Models\Invoicing\{Invoice, OnlinePayment};
use App\Models\Scopes\OrganizationScope;
use App\Support\{MorphMap, Tz};
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Die eine Stelle, die den Zahlstatus einer Rechnung aus ihrer Deckung
 * fortschreibt. Kasse, Bankabgleich und Online-Zahlung rufen sie nach jedem
 * Geldeingang und nach jedem Wegfall einer Zahlung; vorher rechnete jede
 * Quelle mit eigener Summe und eigenem Soll (Sicherheitsaudit 2026-10-04,
 * li-1/pub-4; Konsolidierungs-Audit k3-1).
 *
 * Gezahlt ist die Summe aller Quellen ({@see DunningService::paidAmount()}).
 * Gedeckt ist die Rechnung ab dem fälligen Betrag (Summe abzüglich offenem
 * Einbehalt) abzüglich eines im Bankabgleich bereits anerkannten Skontos.
 * Der Bankabgleich übergibt seine beleggenaue Skonto-Untergrenze selbst.
 */
final class InvoiceSettlement {
    private const float TOLERANCE = 0.005;

    public function __construct(private readonly RetentionService $retentions) {}

    /** Kann eine Zahlung den Beleg überhaupt ausgleichen? Entwurf, Storno, Gutschrift und Pro-forma nicht. */
    public function isSettleable(Invoice $invoice): bool {
        return $invoice->status->acceptsPayments()
            && ! $invoice->isCreditNote()
            && ! $invoice->isProforma()
            && $invoice->type !== Invoice::TYPE_CANCELLATION;
    }

    /**
     * @param  CarbonInterface|null  $paidOn  Tag der auslösenden Zahlung; wird beim Wechsel auf „bezahlt“ festgehalten.
     * @param  float|null  $acceptAt  Betrag, ab dem die Rechnung als gedeckt gilt; null = fälliger Betrag abzüglich anerkanntem Skonto.
     */
    public function sync(Invoice $invoice, ?CarbonInterface $paidOn = null, ?float $acceptAt = null): InvoiceSettlementResult {
        $from = $invoice->status;
        if (! $this->isSettleable($invoice)) {
            return new InvoiceSettlementResult($from, $from, false);
        }

        // DunningService hängt am Bankabgleich, der diesen Dienst ruft — erst hier auflösen.
        $paid = app(DunningService::class)->paidAmount($invoice)->toFloat();
        $threshold = $acceptAt ?? round($this->retentions->payableAmountOf($invoice) - $this->acceptedSkonto($invoice), 2);

        $to = match (true) {
            $paid + self::TOLERANCE >= $threshold => InvoiceStatus::Paid,
            $paid > self::TOLERANCE => InvoiceStatus::PartiallyPaid,
            default => InvoiceStatus::Issued,
        };

        if ($to !== $from && $from->canTransitionTo($to)) {
            $invoice->status = $to;
            $invoice->paid_on = $to === InvoiceStatus::Paid ? Carbon::instance($paidOn ?? Tz::today($invoice->organization)) : null;
            // Mit Modellereignissen: der Statuswechsel ist die Naht für invoice.paid, Provision und Audit.
            $invoice->save();

            return new InvoiceSettlementResult($from, $to, true);
        }

        return new InvoiceSettlementResult($from, $from, true);
    }

    /**
     * Ein Einbehalt ist fällig geworden (Freigabe oder Termin): Der fällige
     * Betrag steigt, eine bis dahin gedeckte Rechnung ist es nicht mehr.
     * Neu bestimmt wird nur, wenn die erfassten Zahlungen den bisher fälligen
     * Betrag trugen. Ein von Hand oder im Fremdprogramm gesetztes „bezahlt“
     * ohne erfasste Zahlung fiele sonst mit der ganzen Summe in die Mahnung.
     *
     * @param  float  $retained  Summe der fällig gewordenen Einbehalte
     */
    public function syncAfterRetentionDue(Invoice $invoice, float $retained): InvoiceSettlementResult {
        $status = $invoice->status;
        if ($status !== InvoiceStatus::Paid || ! $this->isSettleable($invoice)) {
            return new InvoiceSettlementResult($status, $status, $this->isSettleable($invoice));
        }

        $formerlyDue = round($this->retentions->payableAmountOf($invoice) - $this->acceptedSkonto($invoice) - $retained, 2);
        if (app(DunningService::class)->paidAmount($invoice)->toFloat() + self::TOLERANCE < $formerlyDue) {
            return new InvoiceSettlementResult($status, $status, true);
        }

        return $this->sync($invoice);
    }

    /**
     * Decken die Rechnung nur Online-Vorauszahlungen, die ihr Storno an den
     * Gegenstand zurückgibt (MVP-1544)? Jede andere Deckung bliebe nach dem
     * Storno ohne Beleg stehen: Bankzuordnung (auch Skonto), Kasse,
     * Online-Zahlung der Rechnung, Altzahlung aus dem Vorsystem und ein
     * Ausgleich am offenen Posten der lokalen Buchhaltung.
     */
    public function coveredOnlyByReleasablePrepayments(Invoice $invoice): bool {
        $organizationId = (int) $invoice->organization_id;
        $paid = [OnlinePaymentStatus::Paid->value, OnlinePaymentStatus::Refunded->value];
        $online = fn (): Builder => OnlinePayment::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organizationId)
            ->where('invoice_id', $invoice->id)
            ->whereIn('status', $paid)
            ->whereColumn('gross_amount', '>', 'refunded_amount');

        if (! $online()->whereNotNull('subject_type')->exists() || $online()->whereNull('subject_type')->exists()) {
            return false;
        }
        $legacyPaid = data_get($invoice->import_metadata, 'paid_amount');
        if (is_numeric($legacyPaid) && (float) $legacyPaid !== 0.0) {
            return false;
        }
        if (PaymentAllocation::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organizationId)
            ->where('allocatable_type', MorphMap::alias(Invoice::class))
            ->where('allocatable_id', $invoice->id)
            ->exists()) {
            return false;
        }
        if (CashEntry::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organizationId)
            ->where('invoice_id', $invoice->id)
            ->where('direction', CashEntry::DIRECTION_IN)
            ->whereDoesntHave('reversal')
            ->exists()) {
            return false;
        }

        return ! AccountingOpenItem::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organizationId)
            ->where('source_type', MorphMap::alias(Invoice::class))
            ->where('source_id', $invoice->id)
            ->whereColumn('open_amount', '<', 'original_amount')
            ->whereIn('accounting_entry_id', AccountingEntry::query()->withoutGlobalScope(OrganizationScope::class)
                ->where('organization_id', $organizationId)
                ->where('status', AccountingEntryStatus::Posted->value)
                ->select('id'))
            ->exists();
    }

    /** Fälliger Betrag, den die Zahlungen aller Quellen noch nicht decken (nie negativ). */
    public function shortfall(Invoice $invoice): float {
        return max(0.0, round($this->retentions->payableAmountOf($invoice) - app(DunningService::class)->paidAmount($invoice)->toFloat(), 2));
    }

    /** Im Bankabgleich anerkannter Skontoabzug (eigener Zuordnungssatz) — zählt als Deckung, nicht als Zahlung. */
    private function acceptedSkonto(Invoice $invoice): float {
        return (float) PaymentAllocation::query()
            ->where('allocatable_type', MorphMap::alias(Invoice::class))
            ->where('allocatable_id', $invoice->id)
            ->where('kind', AllocationKind::Skonto->value)
            ->sum(DB::raw(PaymentAllocation::COVERAGE_SQL));
    }
}
