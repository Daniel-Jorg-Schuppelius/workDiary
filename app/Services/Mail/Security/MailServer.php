<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailServer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Security;

/**
 * Ein IMAP- oder SMTP-Server, wie er am Datensatz steht. Geprüft wird erst im
 * {@see MailHostGuard}, damit ein ungültiger Bestand dort sauber abgewiesen wird.
 *
 * Verschlüsselung: `ssl` = TLS ab Verbindungsbeginn, `tls` = STARTTLS (Pflicht,
 * kein Rückfall auf Klartext), `none` = Klartext, nur im eigenen Netz.
 */
final readonly class MailServer {
    public const string SSL = 'ssl';

    public const string TLS = 'tls';

    public const string NONE = 'none';

    /** @var list<string> */
    public const array ENCRYPTIONS = [self::SSL, self::TLS, self::NONE];

    /**
     * @param  bool  $allowPrivateNetwork  Freigabe am Datensatz; der Guard prüft zusätzlich, ob der Betreiber sie zulässt
     */
    public function __construct(
        public string $host,
        public int $port,
        public string $encryption,
        public bool $allowPrivateNetwork = false,
    ) {}
}
