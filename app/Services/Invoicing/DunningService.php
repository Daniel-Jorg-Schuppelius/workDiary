<?php
/*
 * Created on   : Mon Aug 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DunningService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Enums\Document\DocumentDispatchStatus;
use App\Enums\Invoicing\DunningBlockKind;
use App\Mail\DunningMail;
use App\Models\Document\DocumentDispatch;
use App\Models\Finance\CashEntry;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\User;
use App\Services\Billing\BillingModeResolver;
use App\Services\Invoicing\Contracts\PaymentStatusProvider;
use App\Services\Invoicing\TextBlocks\DocumentTexts;
use App\Support\{Setting, Tz};
use Carbon\{CarbonImmutable, CarbonInterface};
use CommonToolkit\ValueObjects\Money;
use Illuminate\Support\Facades\{Auth, Mail};

/**
 * Vollzug einer Mahnung (Feature 127, MVP-691 — Vollscan H8): einzige
 * Schreibstelle für Einzelmahnung (Dialog) und Mahnlauf (Sammelmahnung).
 *
 * Stufen-Defaults (Karenz/Gebühr/Zahlungsfrist) kommen aus der
 * Org-Konfiguration (`invoicing.dunning.*`); ein Verzugszins > 0 wird
 * taggenau (act/365) auf den offenen Betrag seit Fälligkeit berechnet und im
 * Mahnschreiben/Audit AUSGEWIESEN — es entsteht KEINE Buchung und weiterhin
 * KEIN neuer Beleg (Mahnstatus ist Lifecycle).
 */
final class DunningService {
    public const int MAX_LEVEL = 3;

    /** Zinsusance: taggenau auf Basis 365 Tage (act/365). */
    public const int INTEREST_DAY_BASIS = 365;

    public function __construct(
        private readonly RetentionService $retentions,
        private readonly PaymentStatusProvider $reconciliation,
        private readonly BillingModeResolver $billingMode,
        private readonly BaseInterestRateService $baseRates,
        private readonly DocumentTexts $texts,
    ) {}

    /**
     * Stufen-Defaults der Organisation (Karenz seit Fälligkeit bzw. seit der
     * letzten Mahnung, Gebühr in EUR, Zahlungsfrist in Tagen).
     *
     * @return array{grace_days: int, fee: float, pay_days: int}
     */
    public function stepConfig(int $level): array {
        $level = max(1, min(self::MAX_LEVEL, $level));
        $prefix = 'invoicing.dunning.level' . $level . '.';

        return [
            'grace_days' => max(0, (int) Setting::get($prefix . 'grace_days', 7)),
            'fee' => round(max(0.0, (float) Setting::get($prefix . 'fee', 0)), 2),
            'pay_days' => max(0, (int) Setting::get($prefix . 'pay_days', 14)),
        ];
    }

    /** `fixed` = fester Satz, `base_rate` = Basiszinssatz + Prozentpunkte (MVP-879). */
    public function interestMode(): string {
        return Setting::get('invoicing.dunning.interest_mode', 'fixed') === 'base_rate' ? 'base_rate' : 'fixed';
    }

    /** Aufschlag in Prozentpunkten über dem Basiszinssatz — Höhe legt der Betrieb fest (§ 288 BGB nur als Hinweis). */
    public function interestPoints(): float {
        return round(max(0.0, (float) Setting::get('invoicing.dunning.interest_points', 0)), 2);
    }

    /** Verzugszins in % p. a. am Stichtag (0 = aus oder Basiszins unbekannt). */
    public function interestRate(?CarbonInterface $on = null): float {
        if ($this->interestMode() === 'fixed') {
            return round(max(0.0, (float) Setting::get('invoicing.dunning.interest_rate', 0)), 2);
        }
        $base = $this->baseRates->rateOn($on ?? Tz::today());

        return $base === null ? 0.0 : round(max(0.0, $base + $this->interestPoints()), 2);
    }

    /** Basiszins-Modus ohne bekannten Basiszinssatz (Abruf noch nicht gelaufen). */
    public function baseRateMissing(): bool {
        return $this->interestMode() === 'base_rate' && $this->baseRates->rateOn(Tz::today()) === null;
    }

    /**
     * Mahnsperre mit Pflichtgrund (MVP-874): nimmt die Rechnung aus Einzeldialog
     * und Mahnlauf. Ohne Akteur, wenn eine Festbuchung sie setzt (MVP-2031).
     */
    public function block(Invoice $invoice, string $reason, ?User $actor, DunningBlockKind $kind = DunningBlockKind::Manual): Invoice {
        $reason = mb_substr(trim($reason), 0, 255);
        $invoice->update(['dunning_blocked_at' => $invoice->dunning_blocked_at ?? now(), 'dunning_block_reason' => $reason, 'dunning_block_kind' => $kind]);
        $invoice->audit('invoice.dunningBlocked', ['by' => $actor?->id, 'reason' => $reason]);

        return $invoice->refresh();
    }

    public function unblock(Invoice $invoice, ?User $actor): Invoice {
        $invoice->update(['dunning_blocked_at' => null, 'dunning_block_reason' => null, 'dunning_block_kind' => null]);
        $invoice->audit('invoice.dunningUnblocked', ['by' => $actor?->id]);

        return $invoice->refresh();
    }

    /**
     * Offener Betrag der Rechnung: Zahlbetrag (Summe − offener
     * Sicherheitseinbehalt, {@see RetentionService::payableAmountOf}) minus
     * bekannter Zahlungen aus Bankzuordnung UND Kasse — beide Quellen setzen
     * `partially_paid`, nur eine zu lesen hieße Teilzahlungen mitzumahnen.
     */
    public function openAmount(Invoice $invoice): Money {
        $open = round($this->retentions->payableAmountOf($invoice) - $this->paidAmount($invoice)->toFloat(), 2);

        return Money::ofFloat(max(0.0, $open), $invoice->documentCurrency());
    }

    /**
     * Gesamtforderung einer Mahnstufe: offener Betrag, Mahngebühr und Zinsen —
     * eine Zahl für Summenzeile, Girocode und Mail-Vorlage (MVP-997).
     *
     * @param  array{amount: float}|null  $interest
     */
    public function claimTotal(Invoice $invoice, ?float $fee = null, ?array $interest = null): Money {
        $extra = round(max(0.0, $fee ?? 0.0) + (float) ($interest['amount'] ?? 0.0), 2);

        return $this->openAmount($invoice)->plus(Money::ofFloat($extra, $invoice->documentCurrency()));
    }

    /**
     * Bereits gezahlt: Zahlungszuordnungen plus Bareinnahmen der Kasse (MVP-875 zeigt sie im Mahnschreiben).
     * Stornierte Bareinnahmen zählen nicht — das Storno trägt keinen Rechnungsbezug (Sicherheitsaudit 2026-10-04, li-1).
     */
    public function paidAmount(Invoice $invoice): Money {
        $cash = (float) CashEntry::query()
            ->where('invoice_id', $invoice->id)
            ->where('direction', CashEntry::DIRECTION_IN)
            ->whereDoesntHave('reversal')
            ->sum('amount');

        return Money::ofFloat(round($this->reconciliation->allocatedSum($invoice) + $cash, 2), $invoice->documentCurrency());
    }

    /**
     * Verzugszins-Ausweis: offener Betrag × Satz × Verzugstage / 365
     * (taggenau seit Fälligkeit). Null, wenn kein Satz konfiguriert, kein
     * Verzugstag oder nichts offen ist.
     *
     * @return array{rate: float, days: int, amount: float, mode: string, points: float}|null
     */
    public function interest(Invoice $invoice, ?CarbonInterface $asOf = null): ?array {
        if ($invoice->due_on === null) {
            return null;
        }
        $asOfDay = CarbonImmutable::parse(($asOf ?? Tz::today())->toDateString());
        $dueDay = CarbonImmutable::parse($invoice->due_on->toDateString());
        $days = (int) $dueDay->diffInDays($asOfDay, false);
        if ($days <= 0) {
            return null;
        }

        // Summe aus Tagen × Satz je Abschnitt: fester Satz ein Abschnitt,
        // Basiszins-Modus je Basiszinsperiode (Wechsel 1. Januar/1. Juli).
        if ($this->interestMode() === 'fixed') {
            $rate = $this->interestRate();
            $weighted = $rate * $days;
        } else {
            $periods = $this->baseRates->periods($dueDay->addDay(), $asOfDay);
            if ($periods === null) {
                return null;
            }
            $weighted = 0.0;
            foreach ($periods as $period) {
                $weighted += max(0.0, $period['rate'] + $this->interestPoints()) * ((int) $period['from']->diffInDays($period['to']) + 1);
            }
            $rate = $this->interestRate($asOfDay);
        }
        if ($weighted <= 0.0) {
            return null;
        }

        $open = $this->openAmount($invoice);
        if (! $open->isPositive()) {
            return null;
        }

        // Money-Arithmetik: erst gewichten, zuletzt teilen — so rundet nur
        // der Endbetrag auf Cent (deterministisch, HalfUp).
        $amount = $open->percentage(round($weighted, 6))->dividedBy(self::INTEREST_DAY_BASIS);
        if (! $amount->isPositive()) {
            return null;
        }

        return ['rate' => $rate, 'days' => $days, 'amount' => $amount->toFloat(), 'mode' => $this->interestMode(), 'points' => $this->interestPoints()];
    }

    /** Mahnlauf gilt nur für lokal geführte Rechnungen (Rechnungshoheit, Feature 045). */
    public function isLocallyBilled(Invoice $invoice): bool {
        return ! $this->billingMode->effectiveFor($invoice->customer)->isExternal();
    }

    /**
     * Frühester Termin der nächsten Mahnstufe: Stufe 1 = Fälligkeit + Karenz,
     * Stufen 2/3 = letzte Mahnung + Karenz. Null ohne Fälligkeit oder wenn
     * die Höchststufe erreicht ist.
     */
    public function nextStepDueOn(Invoice $invoice): ?CarbonImmutable {
        if ($invoice->due_on === null || (int) $invoice->dunning_level >= self::MAX_LEVEL) {
            return null;
        }

        $grace = $this->stepConfig((int) $invoice->dunning_level + 1)['grace_days'];
        $base = (int) $invoice->dunning_level === 0 || $invoice->dunned_at === null
            ? CarbonImmutable::parse($invoice->due_on->toDateString())
            : Tz::day($invoice->dunned_at);

        return $base->addDays($grace);
    }

    /** Reif für die nächste Stufe (überfällig, Karenz erreicht, nicht gesperrt, Stufe < 3)? */
    public function isReadyForNextStep(Invoice $invoice, ?CarbonInterface $today = null): bool {
        if (! $invoice->isOverdue() || $invoice->isDunningBlocked()) {
            return false;
        }
        $dueOn = $this->nextStepDueOn($invoice);

        return $dueOn !== null
            && $dueOn->lessThanOrEqualTo(CarbonImmutable::parse(($today ?? Tz::today())->toDateString()));
    }

    /**
     * Mahnstufe vollziehen: Stufe erhöhen, Audit schreiben, optional
     * Mahnschreiben + Original-Rechnung per Mail (mit Zustellnachweis).
     *
     * `apply_defaults` füllt fehlende Gebühr/Zahlungsfrist aus der
     * Org-Konfiguration (Mahnlauf); der Einzeldialog übergibt seine Werte
     * explizit — eine manuell eingetragene Gebühr bleibt Override.
     *
     * @param array{fee?: float|null, pay_until?: CarbonImmutable|null, note?: string|null,
     *              send_mail?: bool, email?: string|null, apply_defaults?: bool, texts?: array<string, string|null>|null} $options
     *        `texts` je Position (Einleitung, Schluss, Mail); ohne Angabe die Standardbausteine der Stufe (MVP-2010)
     * @return array{level: int, interest: array{rate: float, days: int, amount: float}|null, mailed: bool}
     */
    public function dunInvoice(Invoice $invoice, array $options = []): array {
        if (! $invoice->isOverdue()) {
            throw new DunningException(DunningException::REASON_NOT_OVERDUE, (string) __('Nur überfällige Rechnungen können gemahnt werden.'));
        }
        if ((int) $invoice->dunning_level >= self::MAX_LEVEL) {
            throw new DunningException(DunningException::REASON_MAX_LEVEL, (string) __('Höchste Mahnstufe bereits erreicht.'));
        }
        if ($invoice->isDunningBlocked()) {
            throw new DunningException(DunningException::REASON_BLOCKED, (string) __('finance.dunning.error_blocked'));
        }

        $sendMail = (bool) ($options['send_mail'] ?? false);
        $email = trim((string) ($options['email'] ?? ''));
        if ($sendMail && $email === '') {
            throw new DunningException(DunningException::REASON_NO_EMAIL, (string) __('finance.dunning.error_no_email'));
        }

        $newLevel = (int) $invoice->dunning_level + 1;
        $step = $this->stepConfig($newLevel);
        $applyDefaults = (bool) ($options['apply_defaults'] ?? false);

        $fee = isset($options['fee']) ? round((float) $options['fee'], 2) : null;
        if ($fee !== null && $fee <= 0.0) {
            $fee = null;
        }
        if ($fee === null && $applyDefaults && $step['fee'] > 0.0) {
            $fee = $step['fee'];
        }

        $payUntil = $options['pay_until'] ?? null;
        if ($payUntil === null && $applyDefaults) {
            $payUntil = Tz::today()->addDays($step['pay_days']);
        }

        $note = trim((string) ($options['note'] ?? ''));
        $note = $note !== '' ? $note : null;
        $interest = $this->interest($invoice);

        $invoice->update(['dunning_level' => $newLevel, 'dunned_at' => now()]);
        $audit = ['level' => $newLevel, 'mailed' => $sendMail, 'fee' => $fee, 'pay_until' => $payUntil?->toDateString()];
        if ($interest !== null) {
            $audit['interest'] = $interest;
        }
        $invoice->audit('invoice.dunned', $audit);

        // Mahn-Mailversand (MVP-163): eigener Zustellversuch — die Rechnung
        // bleibt unverändert (kein neuer Beleg). Dispatch VOR dem Queuen
        // anlegen (Vollaudit 2026-07, M26): Listener schreibt sent/failed.
        if ($sendMail) {
            $texts = $this->texts->dunningTexts($invoice, $newLevel, $options['texts'] ?? null, $fee, $payUntil, $interest);
            $meta = ['kind' => 'dunning', 'level' => $newLevel, 'fee' => $fee, 'pay_until' => $payUntil?->toDateString()];
            if ($interest !== null) {
                $meta['interest'] = $interest;
            }
            if ($texts !== []) {
                $meta['texts'] = $texts;
            }
            $dispatch = DocumentDispatch::query()->create([
                'organization_id' => $invoice->organization_id,
                'invoice_id' => $invoice->id,
                'document_kind' => \App\Enums\DocumentDesign\RenderDocumentKind::Dunning->value,
                'document_id' => $invoice->id,
                'channel' => DocumentDispatch::CHANNEL_EMAIL,
                'format' => 'pdf',
                'status' => DocumentDispatchStatus::Queued,
                'recipient' => $email,
                'sha256' => null,
                'meta' => $meta,
                'created_by' => Auth::id(),
            ]);
            Mail::to($email)->queue(new DunningMail($invoice, $newLevel, $note, (int) $dispatch->id, $fee, $payUntil, $interest, $texts));
        }

        return ['level' => $newLevel, 'interest' => $interest, 'mailed' => $sendMail];
    }
}
