<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ObjectionDeadline.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Calendar\Filing;

use Carbon\CarbonImmutable;

/**
 * Rechenweg der Einspruchsfrist eines Bescheids (Feature 197, MVP-2070):
 * Aufgabe zur Post, Bekanntgabe nach der Fiktion (§ 122 Abs. 2 und 2a AO)
 * und Fristende (§ 355 Abs. 1, § 108 Abs. 3 AO). Die Verschiebungen nennen
 * je übersprungenen Tag den Feiertag oder {@see self::WEEKEND}.
 */
final readonly class ObjectionDeadline {
    public const string WEEKEND = 'weekend';

    /**
     * @param  list<string>  $notifiedShift
     * @param  list<string>  $dueShift
     */
    public function __construct(
        public CarbonImmutable $postedOn,
        /** Tage der Bekanntgabefiktion: drei bis 31.12.2024, danach vier. */
        public int $fictionDays,
        public CarbonImmutable $notifiedBase,
        public CarbonImmutable $notifiedOn,
        public array $notifiedShift,
        public CarbonImmutable $dueBase,
        public CarbonImmutable $dueOn,
        public array $dueShift,
    ) {}
}
