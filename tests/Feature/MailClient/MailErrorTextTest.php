<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailErrorTextTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient;

use App\Services\MailClient\MailErrorText;
use Tests\TestCase;

/** Ein Fehlercode findet seinen Text in jedem der drei Kataloge, nie roh. */
final class MailErrorTextTest extends TestCase {
    public function test_codes_of_all_catalogs_resolve_and_the_diagnostic_suffix_is_dropped(): void {
        app()->setLocale('de');

        $this->assertSame(__('mailclient_sync.error.smtp_recipient'), MailErrorText::forSync('smtp_recipient:550'));
        $this->assertSame(__('mailclient_sync.error.smtp_auth'), MailErrorText::forTest('smtp_auth'));
        $this->assertSame(__('mailclient.sync_error.not_found'), MailErrorText::forSync('not_found'));
        $this->assertSame(__('mailclient_accounts.test_error.certificate'), MailErrorText::forSync('certificate'));
        $this->assertSame(__('mailclient_accounts.test_error.auth'), MailErrorText::forTest('auth'));
        $this->assertSame(__('mailclient.sync_error.auth'), MailErrorText::forSync('auth'));
    }

    public function test_unknown_or_malformed_codes_never_show_the_raw_value(): void {
        app()->setLocale('de');

        foreach (['nicht_vorhanden', 'Passwort=geheim', '<b>x</b>', '', null] as $code) {
            $this->assertSame(__('mailclient.sync_error.unknown'), MailErrorText::forSync($code));
            $this->assertSame(__('mailclient_accounts.test_error.unknown'), MailErrorText::forTest($code));
        }
    }
}
