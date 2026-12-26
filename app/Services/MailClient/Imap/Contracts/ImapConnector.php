<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapConnector.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Contracts;

use App\Models\MailClient\MailAccount;
use App\Services\Mail\Security\MailHostRejectedException;
use App\Services\MailClient\Imap\Exceptions\ImapFailure;
use App\Services\MailClient\Imap\Protocol\ProtocolImapConnector;
use Illuminate\Container\Attributes\Bind;

/** Baut die angemeldete Sitzung eines Kontos auf; Tests binden einen Fake. */
#[Bind(ProtocolImapConnector::class)]
interface ImapConnector {
    /**
     * @throws MailHostRejectedException Ziel nicht erlaubt (intern, unverschlüsselt, Port)
     * @throws ImapFailure
     */
    public function open(MailAccount $account): ImapSession;
}
