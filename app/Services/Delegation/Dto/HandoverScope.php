<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HandoverScope.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Delegation\Dto;

use App\Models\Delegation\WorkDelegation;
use App\Models\Platform\{Organization, User};
use Carbon\CarbonImmutable;

/**
 * Wofür ein Übergabezettel gilt: die vertretene Person, der Zeitraum als
 * Kalendertage (`until` bei offenem Ende ein Vorschauzeitraum) und wer ihn
 * gerade ansieht.
 */
final readonly class HandoverScope {
    public function __construct(
        public WorkDelegation $delegation,
        public User $represented,
        public User $viewer,
        public Organization $organization,
        public CarbonImmutable $from,
        public CarbonImmutable $until,
    ) {}
}
