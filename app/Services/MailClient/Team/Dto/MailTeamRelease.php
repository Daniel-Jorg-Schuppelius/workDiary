<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTeamRelease.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Team\Dto;

/**
 * Ergebnis von {@see \App\Services\MailClient\Team\MailTeamOffboarding::release()}.
 * `$unmanagedAccountIds`: gemeinsame Postfächer, die danach niemand mehr
 * verwaltet; `$grantRevokedAccountIds`: Postfächer, deren Anmeldung beim
 * Anbieter die Person erteilt hatte und die jetzt neu angemeldet werden müssen.
 */
final readonly class MailTeamRelease {
    /**
     * @param  list<int>  $unmanagedAccountIds
     * @param  list<int>  $grantRevokedAccountIds
     */
    public function __construct(
        public int $removedMemberships = 0,
        public int $releasedAssignments = 0,
        public array $unmanagedAccountIds = [],
        public array $grantRevokedAccountIds = [],
    ) {}
}
