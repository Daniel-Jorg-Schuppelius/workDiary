<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingResult.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Filing;

use App\Models\Communication\CommunicationNote;

/**
 * Ergebnis einer Übernahme (MVP-2044): die angelegte Notiz oder, wenn dieselbe
 * Mail am Ziel schon lag, die vorhandene — dann wurde nichts angelegt.
 */
final readonly class MailFilingResult {
    public function __construct(
        public CommunicationNote $note,
        public bool $created,
    ) {}
}
