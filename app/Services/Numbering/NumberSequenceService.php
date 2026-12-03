<?php
/*
 * Created on   : Wed May 27 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NumberSequenceService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Numbering;

use App\Enums\Numbering\NumberScope;
use App\Models\Numbering\{NumberFormat, NumberSequence};
use App\Models\Platform\Organization;
use App\Support\{OrganizationContext, Tz};
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Zentrale Vergabe konfigurierbarer, mandantenspezifischer Nummernkreise
 * (ServiceTicket/Asset/Customer/Invoice/CreditNote).
 *
 * `next()` MUSS innerhalb einer DB-Transaktion robust gegen parallele
 * Aufrufe sein: Wir holen die Sequence-Row per `lockForUpdate()` (oder
 * legen sie atomar an) und inkrementieren `last_value` in derselben
 * Transaktion. So bleibt die Unique-Constraint
 * `(organization_id, <number-spalte>)` der Ziel-Tabelle geschützt.
 */
class NumberSequenceService {
    public const string DRAFT_PREFIX = 'ENTWURF-';

    public function __construct(
        private readonly NumberAuthority $authority = new NumberAuthority(),
    ) {}

    public function next(Organization|int $organization, NumberScope $scope, ?CarbonInterface $when = null): string {
        $orgId = $organization instanceof Organization ? (int) $organization->id : (int) $organization;

        // Bei externer Hoheit (z. B. Lexoffice) nur Entwurfsnummer; offizielle Nummer kommt per Sync/Push.
        if ($this->authority->isExternal($orgId, $scope)) {
            return $this->draftNumber();
        }

        $when ??= $this->localDay($organization);
        $format = $this->resolveFormat($orgId, $scope);
        $period = $format->reset_per_year ? $when->format('Y') : null;

        return DB::transaction(function () use ($orgId, $scope, $period, $format, $when): string {
            $sequence = $this->lockOrCreateSequence($orgId, $scope, $period, (int) $format->starts_at);
            $sequence->last_value++;
            $sequence->save();

            return $this->compose($format, $when, (int) $sequence->last_value);
        });
    }

    public function peekNext(Organization|int $organization, NumberScope $scope, ?CarbonInterface $when = null): string {
        $orgId = $organization instanceof Organization ? (int) $organization->id : (int) $organization;

        if ($this->authority->isExternal($orgId, $scope)) {
            return $this->draftNumber();
        }

        $when ??= $this->localDay($organization);
        $format = $this->resolveFormat($orgId, $scope);
        $period = $format->reset_per_year ? $when->format('Y') : null;

        $sequence = app(NumberFormatWindow::class)->sequence($orgId, $scope, $period);
        if ($sequence === false) {
            /** @var NumberSequence|null $sequence */
            $sequence = NumberSequence::query()
                ->where('organization_id', $orgId)
                ->where('scope', $scope->value)
                ->where(function ($q) use ($period): void {
                    if ($period === null) {
                        $q->whereNull('period');
                    } else {
                        $q->where('period', $period);
                    }
                })
                ->first();
        }

        $current = $sequence !== null ? (int) $sequence->last_value : (int) $format->starts_at;

        return $this->compose($format, $when, $current + 1);
    }

    /**
     * Standardwerte nur beim Anlegen: Ein Aufruf mit Teilwerten (etwa nur
     * `source`) setzte sonst Präfix, Stellen und Start zurück (MVP-1130).
     *
     * @param array<string, mixed> $attributes
     */
    public function setFormat(Organization|int $organization, NumberScope $scope, array $attributes): NumberFormat {
        $orgId = $organization instanceof Organization ? (int) $organization->id : (int) $organization;

        /** @var NumberFormat $format */
        $format = NumberFormat::query()->firstOrNew(['organization_id' => $orgId, 'scope' => $scope->value]);
        if (! $format->exists) {
            $format->fill($this->defaultsFor($scope));
        }
        $format->fill($attributes)->save();

        return $format;
    }

    public function resolveFormat(int $orgId, NumberScope $scope): NumberFormat {
        $format = app(NumberFormatWindow::class)->format($orgId, $scope);
        if ($format === false) {
            /** @var NumberFormat|null $format */
            $format = NumberFormat::query()
                ->where('organization_id', $orgId)
                ->where('scope', $scope->value)
                ->first();
        }

        if ($format !== null) {
            return $format;
        }

        return new NumberFormat($this->defaultsFor($scope) + [
            'organization_id' => $orgId,
            'scope' => $scope->value,
        ]);
    }

    private function lockOrCreateSequence(int $orgId, NumberScope $scope, ?string $period, int $startsAt): NumberSequence {
        /** @var NumberSequence|null $sequence */
        $sequence = NumberSequence::query()
            ->where('organization_id', $orgId)
            ->where('scope', $scope->value)
            ->where(function ($q) use ($period): void {
                if ($period === null) {
                    $q->whereNull('period');
                } else {
                    $q->where('period', $period);
                }
            })
            ->lockForUpdate()
            ->first();

        if ($sequence instanceof NumberSequence) {
            return $sequence;
        }

        // Defensive insert: bei Race landet der zweite Aufrufer hier; wir verlassen uns auf die
        // Unique-Constraint (organization_id, scope, period) und fangen den Konflikt per erneutem lockForUpdate-Read.
        try {
            return NumberSequence::query()->create([
                'organization_id' => $orgId,
                'scope' => $scope->value,
                'period' => $period,
                'last_value' => $startsAt,
            ]);
        } catch (\Throwable) {
            /** @var NumberSequence $existing */
            $existing = NumberSequence::query()
                ->where('organization_id', $orgId)
                ->where('scope', $scope->value)
                ->where(function ($q) use ($period): void {
                    if ($period === null) {
                        $q->whereNull('period');
                    } else {
                        $q->where('period', $period);
                    }
                })
                ->lockForUpdate()
                ->firstOrFail();

            return $existing;
        }
    }

    /** Jahr der Nummer und Belegdatum kommen vom selben Tag: dem Ortstag der Organisation (MVP-1941). */
    private function localDay(Organization|int $organization): CarbonInterface {
        if ($organization instanceof Organization) {
            return Tz::today($organization);
        }
        $bound = OrganizationContext::current();

        return Tz::today($bound !== null && (int) $bound->id === $organization ? $bound : Organization::query()->find($organization));
    }

    private function compose(NumberFormat $format, CarbonInterface $when, int $sequenceValue): string {
        $out = (string) $format->prefix;

        // Trenner nur nach einem Präfix; sonst begann ein Kreis ohne Präfix mit „-“ (MVP-1150).
        if ($out !== '') {
            $out .= (string) $format->prefix_separator;
        }
        if ($format->include_year) {
            $out .= $when->format('Y') . (string) $format->year_separator;
        }

        $out .= str_pad((string) $sequenceValue, (int) $format->padding, '0', STR_PAD_LEFT);

        return $out;
    }

    /** @return array<string, mixed> */
    private function defaultsFor(NumberScope $scope): array {
        /** @var array<string, array<string, mixed>> $all */
        $all = (array) config('numbering.defaults', []);

        return $all[$scope->value] ?? [
            'prefix' => '',
            'prefix_separator' => '-',
            'include_year' => true,
            'year_separator' => '-',
            'padding' => 4,
            'reset_per_year' => true,
            'starts_at' => 0,
        ];
    }

    /** Entwurfsnummer? Sie geht nie in ein Buchhaltungsprogramm (MVP-1131). */
    public static function isDraft(?string $number): bool {
        return str_starts_with((string) $number, self::DRAFT_PREFIX);
    }

    /**
     * Erzeugt eine eindeutige Entwurfsnummer für Scopes unter externer Hoheit.
     * Wird später durch die offizielle Nummer des Buchhaltungssystems ersetzt.
     */
    private function draftNumber(): string {
        return self::DRAFT_PREFIX . strtoupper(Str::random(8));
    }
}
