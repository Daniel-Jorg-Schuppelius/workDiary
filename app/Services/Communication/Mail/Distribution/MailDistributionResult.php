<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDistributionResult.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Mail\Distribution;

use App\Models\Document\Document;

/** Ergebnis von „Anhänge verteilen“ (MVP-2063): abgelegt, schon vorhanden, ohne Recht am Ziel, gesperrt oder abgewiesen. */
final class MailDistributionResult {
    /** @var list<Document> */
    public array $filed = [];

    /** @var list<string> */
    public array $existing = [];

    /** @var list<string> */
    public array $denied = [];

    /** @var list<string> */
    public array $refused = [];
}
