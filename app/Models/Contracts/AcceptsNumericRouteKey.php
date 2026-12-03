<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AcceptsNumericRouteKey.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Contracts;

/**
 * Adressen dieses Modells trugen bis MVP-1955 die Datensatz-Nummer und stehen so noch in
 * Mails, Benachrichtigungen und Lesezeichen: {@see \App\Models\Concerns\HasSqid} löst die
 * Nummer weiter auf. Neue Modelle brauchen das nicht.
 */
interface AcceptsNumericRouteKey {}
