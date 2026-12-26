<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphMailboxOAuth.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Msgraph\Api;

use App\Enums\MailClient\MailAccountKind;
use App\Models\MailClient\MailAccount;
use Illuminate\Support\Str;

/**
 * Benutzergebundener Grant des Mailclients (Feature 209, MVP-2036): eine
 * Person meldet ihr eigenes oder ein freigegebenes Postfach an. Getrennt vom
 * org-weiten Versand-Grant ({@see MsgraphMailOAuth}, nur `Mail.Send`), eigener
 * Rückweg. Die Scopes stehen fest im Code — strenger als die config-only-Sätze
 * der übrigen Grants, weil ein Mailclient-Grant Lesezugriff auf Postfächer gibt.
 * Alle delegiert und ohne Admin-Zustimmung (Recherche 2026-12-17, Frage 3).
 */
class MsgraphMailboxOAuth extends MsgraphGrantBase {
    /** @var list<string> */
    public const array PERSONAL_SCOPES = ['offline_access', 'User.Read', 'Mail.ReadWrite', 'Mail.Send'];

    /** `.Shared` ersetzt die Rechte am eigenen Postfach nicht, sondern ergänzt sie. */
    public const array SHARED_SCOPES = [...self::PERSONAL_SCOPES, 'Mail.ReadWrite.Shared', 'Mail.Send.Shared'];

    /**
     * Abwesenheit, Serverregeln und Kategorienfarben (MVP-2089). Erst
     * angefragt, wenn jemand eine dieser Funktionen für ein Postfach
     * einschaltet; nur für persönliche Postfächer — für gemeinsame gibt es
     * keinen `.Shared`-Scope.
     */
    public const string MAILBOX_SETTINGS_SCOPE = 'MailboxSettings.ReadWrite';

    protected function callbackRouteName(): string {
        return 'mailclient.msgraph.oauth.callback';
    }

    /** Ohne Kontoart gilt der kleinste Satz. */
    public function scopesFor(?int $organizationId): array {
        return self::PERSONAL_SCOPES;
    }

    /** @return list<string> */
    public function scopesForKind(MailAccountKind $kind, bool $withMailboxSettings = false): array {
        if ($kind === MailAccountKind::Shared) {
            return self::SHARED_SCOPES;
        }

        return $withMailboxSettings ? [...self::PERSONAL_SCOPES, self::MAILBOX_SETTINGS_SCOPE] : self::PERSONAL_SCOPES;
    }

    /**
     * Scopes, ohne die das Konto nicht arbeitet (Lesen und Senden); `offline_access`
     * und `User.Read` meldet Microsoft nicht immer zurück.
     *
     * @return list<string>
     */
    public function requiredScopes(MailAccountKind $kind, bool $withMailboxSettings = false): array {
        if ($kind === MailAccountKind::Shared) {
            return ['Mail.ReadWrite.Shared', 'Mail.Send.Shared'];
        }

        return $withMailboxSettings ? ['Mail.ReadWrite', 'Mail.Send', self::MAILBOX_SETTINGS_SCOPE] : ['Mail.ReadWrite', 'Mail.Send'];
    }

    /** Hat das persönliche Konto die Zustimmung für Postfacheinstellungen erteilt? Microsoft meldet Scopes teils mit Ressourcen-Präfix. */
    public static function grantsMailboxSettings(MailAccount $account): bool {
        if ($account->kind !== MailAccountKind::Personal) {
            return false;
        }
        foreach ((array) $account->oauth_scopes as $scope) {
            if (mb_strtolower(Str::afterLast($scope, '/')) === mb_strtolower(self::MAILBOX_SETTINGS_SCOPE)) {
                return true;
            }
        }

        return false;
    }
}
