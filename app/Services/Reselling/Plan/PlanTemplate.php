<?php
/*
 * Created on   : Mon Oct 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PlanTemplate.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Reselling\Plan;

use App\Support\CarbonFmt;
use Carbon\CarbonImmutable;

/**
 * Serienvorlage eines Buchhaltungsprogramms (Feature 185, MVP-1409): der
 * Plan, was wiederkehrend berechnet werden soll — Empfänger, Rhythmus,
 * nächste Ausführung, Positionen. Status und Intervall tragen die Begriffe
 * der Lexoffice-API (`ACTIVE`/`PAUSED`/`ENDED`, `WEEKLY` … `ANNUALLY`);
 * andere Quellen bilden darauf ab. Eine rückwirkende Vorlage berechnet mit
 * jeder Ausführung das abgelaufene Intervall, nicht das kommende.
 */
final readonly class PlanTemplate {
    public const string STATUS_ACTIVE = 'ACTIVE';

    public const string STATUS_PAUSED = 'PAUSED';

    public const string STATUS_ENDED = 'ENDED';

    /** Monate je Ausführung; Wochenrhythmen tragen 0 (keine Lizenzableitung). */
    public const array INTERVAL_MONTHS = ['WEEKLY' => 0, 'BIWEEKLY' => 0, 'MONTHLY' => 1, 'QUARTERLY' => 3, 'BIANNUALLY' => 6, 'ANNUALLY' => 12];

    /** Tage je Ausführung der Wochenrhythmen, die {@see INTERVAL_MONTHS} mit 0 führt. */
    private const array INTERVAL_DAYS = ['WEEKLY' => 7, 'BIWEEKLY' => 14];

    /** Obergrenze der Ausführungen, die {@see executionAfter()} vorausrechnet. */
    private const int MAX_EXECUTIONS = 1200;

    /**
     * @param  list<PlanLine>  $lines
     */
    public function __construct(
        public string $sourceKey,
        /** Schlüssel der Vorlage über alle Quellen: `<quelle>:<externe id>`. */
        public string $key,
        public string $title,
        public ?int $recipientCustomerId,
        public ?string $recipientName,
        public string $status,
        public string $interval,
        public ?CarbonImmutable $startsOn,
        public ?CarbonImmutable $endsOn,
        public ?CarbonImmutable $nextExecutionOn,
        public ?CarbonImmutable $lastExecutionOn,
        public bool $finalize,
        public bool $lastFailed,
        public ?string $lastError,
        public array $lines,
        public ?string $permalink,
        public bool $retroactive = false,
    ) {}

    public static function keyOf(string $sourceKey, string $externalId): string {
        return $sourceKey . ':' . $externalId;
    }

    public function isActive(): bool {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function intervalMonths(): int {
        return self::INTERVAL_MONTHS[$this->interval] ?? 0;
    }

    /** Erster Tag des Zeitraums, den eine Ausführung an diesem Tag berechnet. */
    public function billedFrom(CarbonImmutable $executedOn): CarbonImmutable {
        if (! $this->retroactive) {
            return $executedOn;
        }
        $months = $this->intervalMonths();

        return $months > 0 ? $executedOn->subMonthsNoOverflow($months) : $executedOn->subDays(self::INTERVAL_DAYS[$this->interval] ?? 0);
    }

    /**
     * Erste Ausführung nach dem Tag, sofern die Vorlage dann noch läuft: aktiv, mit nächster Ausführung und
     * ohne Enddatum davor. Im Rhythmus ab der nächsten Ausführung gezählt; null bei unbekanntem Rhythmus.
     */
    public function executionAfter(CarbonImmutable $day): ?CarbonImmutable {
        $months = $this->intervalMonths();
        $days = self::INTERVAL_DAYS[$this->interval] ?? 0;
        if (! $this->isActive() || $this->nextExecutionOn === null || ($months === 0 && $days === 0)) {
            return null;
        }
        for ($step = 0; $step < self::MAX_EXECUTIONS; $step++) {
            $execution = $months > 0 ? $this->nextExecutionOn->addMonthsNoOverflow($step * $months) : $this->nextExecutionOn->addDays($step * $days);
            if ($execution->greaterThan($day)) {
                return $this->endsOn === null || ! $execution->greaterThan($this->endsOn) ? $execution : null;
            }
        }

        return null;
    }

    public function line(int $position): ?PlanLine {
        foreach ($this->lines as $line) {
            if ($line->position === $position) {
                return $line;
            }
        }

        return null;
    }

    /** @return list<PlanLine> */
    public function licenceLines(): array {
        return array_values(array_filter($this->lines, static fn(PlanLine $line): bool => $line->articleIsLicence));
    }

    /** Titel der Vorlage; ohne Titel „Serienvorlage ab …“ statt des Schlüssels (Pilot 2026-10-31), ohne Beginn der Schlüssel. */
    public function label(): string {
        if ($this->title !== '') {
            return $this->title;
        }

        return $this->startsOn !== null ? (string) __('resale.plan.untitled', ['date' => CarbonFmt::fdate($this->startsOn)]) : $this->key;
    }
}
