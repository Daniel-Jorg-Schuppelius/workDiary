<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphMailRequestException.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Msgraph\Exceptions;

use App\Services\MailClient\Exceptions\MailProviderException;

/**
 * Graph hat eine Mailclient-Anfrage endgültig abgewiesen (4xx außer
 * Anmeldung, Drosselung und „nicht gefunden“). Eine Wiederholung ändert
 * nichts; beim Versand heißt das „nicht angenommen“. `errorCode()` ist ein
 * stabiler Code ohne Adresse oder Inhalt.
 */
final class MsgraphMailRequestException extends MailProviderException {
    public function __construct(
        private readonly string $reason,
        public readonly int $status,
        public readonly string $graphCode = '',
    ) {
        parent::__construct(sprintf('Graph hat die Anfrage abgewiesen (HTTP %d%s).', $status, $graphCode !== '' ? ', ' . $graphCode : ''));
    }

    public function errorCode(): string {
        return $this->reason;
    }
}
