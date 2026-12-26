<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailSyncOutcome.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\MailClient;

/** Ergebnis eines Abgleichlaufs, siehe {@see \App\Services\MailClient\MailSyncService::syncAccount()}. */
enum MailSyncOutcome: string {
    case Synced = 'synced';
    /** Konto nicht aktiv (pausiert, getrennt, Anmeldung nötig) oder gelöscht. */
    case Skipped = 'skipped';
    /** Die auslösende Person hat das Postfach nicht mehr. */
    case Forbidden = 'forbidden';
    /** Kein Adapter für den Anbieter — Plugin oder Modul für die Organisation aus. */
    case ProviderMissing = 'provider_missing';
    case Failed = 'failed';
}
