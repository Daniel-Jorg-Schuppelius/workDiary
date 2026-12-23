<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailActionOptions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Actions;

use App\Models\MailClient\MailFolder;

/**
 * Was die Oberfläche einer Person an einem Postfach anbietet. `notice` nennt
 * den Grund, warum etwas fehlt (`inactive`, `provider_unavailable`,
 * `move_unsupported`), als Schlüssel unter `mailclient_actions.notice`.
 */
final readonly class MailActionOptions {
    public function __construct(
        public bool $canMarkRead = false,
        public bool $canFlag = false,
        public bool $canMove = false,
        public ?MailFolder $archive = null,
        public ?MailFolder $trash = null,
        public ?string $notice = null,
    ) {}
}
