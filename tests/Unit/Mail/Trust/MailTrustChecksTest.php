<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustChecksTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Mail\Trust;

use App\Enums\Mail\MailTrustReason;
use App\Models\Mail\EmailConnection;
use App\Services\Mail\{MailAttachment, MailHeaders, ParsedMessage};
use App\Services\Mail\Trust\{MailAttachmentCheck, MailAuthenticationCheck, MailIdentityCheck, MailLinkCheck, SenderContext};
use CommonToolkit\Helper\Data\{DomainHelper, DomainSimilarityIndex};
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Echtheitsprüfung ohne Datenbank (Feature 214, MVP-2059): Herkunft nur aus
 * der eigenen Bewertung, Doppelgänger-Domains, Anzeigename, Reply-To, Links
 * und Anhänge — mit den Angriffen, gegen die sie schützen.
 */
final class MailTrustChecksTest extends TestCase {
    private const string OWN = 'firma.example';

    private const string PARTY = 'lieferant.example';

    /**
     * @param  list<array{0: string, 1: string}>  $headers
     * @param  list<string>  $replyTo
     * @param  list<MailAttachment>  $attachments
     */
    private function message(string $from, array $headers = [], string $fromName = 'Absender', array $replyTo = [], ?string $html = null, array $attachments = []): ParsedMessage {
        return new ParsedMessage(
            messageId: '<m@x>',
            uid: 1,
            fromEmail: $from,
            fromName: $fromName,
            subject: 'Rechnung',
            body: 'Anbei.',
            receivedAt: Carbon::parse('2026-12-19 09:00:00'),
            attachments: $attachments,
            replyTo: $replyTo,
            headers: MailHeaders::fromPairs($headers),
            htmlBody: $html,
        );
    }

    private function sender(string $email, bool $customer = false): SenderContext {
        $domain = DomainHelper::normalize(substr($email, (int) strrpos($email, '@') + 1));
        $registrable = $domain !== null ? DomainHelper::registrableDomain($domain) : null;

        return new SenderContext(
            organizationId: 1,
            email: $email,
            domain: $domain,
            registrable: $registrable,
            ownDomain: $registrable === self::OWN,
            customerIds: $customer ? [7] : [],
            supplierIds: [],
            partyIbanHashes: [],
            ownIbanHashes: [],
            ownDomains: [self::OWN],
            partyDomains: [self::PARTY, 'kunde.example'],
        );
    }

    private function connection(string $ids = 'mx.firma.example', bool $topmost = false, string $transport = 'msgraph'): EmailConnection {
        return new EmailConnection(['transport' => $transport, 'authserv_ids' => $ids, 'is_topmost_auth_trusted' => $topmost]);
    }

    /**
     * @param  array<array-key, MailTrustReason>  $reasons
     * @return list<string>
     */
    private function reasons(array $reasons): array {
        return array_values(array_map(static fn (MailTrustReason $reason): string => $reason->value, $reasons));
    }

    // ── Herkunft ────────────────────────────────────────────────────────────

    public function test_without_configured_authserv_id_nothing_counts_as_confirmed(): void {
        $result = (new MailAuthenticationCheck)->check($this->connection(''), $this->message('rechnung@lieferant.example', [
            ['authentication-results', 'mx.firma.example; dmarc=pass header.from=lieferant.example'],
        ]), $this->sender('rechnung@lieferant.example'));

        $this->assertFalse($result['confirmed']);
        $this->assertSame(['auth_not_configured'], $this->reasons($result['reasons']));
    }

    public function test_own_server_pass_confirms_the_sender(): void {
        $result = (new MailAuthenticationCheck)->check($this->connection(), $this->message('rechnung@lieferant.example', [
            ['authentication-results', 'mx.firma.example; spf=pass smtp.mailfrom=lieferant.example; dkim=pass header.d=lieferant.example; dmarc=pass header.from=lieferant.example'],
        ]), $this->sender('rechnung@lieferant.example'));

        $this->assertTrue($result['confirmed']);
        $this->assertSame([], $result['reasons']);
    }

    public function test_forged_results_below_the_own_header_do_not_count(): void {
        // Der Absender hat eine Kopfzeile mit unserer Kennung mitgeschickt; sie steht unter der echten.
        $result = (new MailAuthenticationCheck)->check($this->connection(), $this->message('rechnung@lieferant.example', [
            ['authentication-results', 'mx.firma.example; spf=fail smtp.mailfrom=lieferant.example; dmarc=fail header.from=lieferant.example'],
            ['authentication-results', 'mx.firma.example; dmarc=pass header.from=lieferant.example'],
        ]), $this->sender('rechnung@lieferant.example'));

        $this->assertFalse($result['confirmed']);
        $this->assertContains('auth_failed', $this->reasons($result['reasons']));
    }

    public function test_missing_own_header_is_not_replaced_by_a_foreign_one(): void {
        $result = (new MailAuthenticationCheck)->check($this->connection(), $this->message('rechnung@lieferant.example', [
            ['authentication-results', 'mx.angreifer.example; dmarc=pass header.from=lieferant.example'],
        ]), $this->sender('rechnung@lieferant.example'));

        $this->assertFalse($result['confirmed']);
        $this->assertSame(['auth_missing'], $this->reasons($result['reasons']));
    }

    public function test_header_without_authserv_id_counts_only_at_the_top(): void {
        $second = $this->message('rechnung@lieferant.example', [
            ['authentication-results', 'mx.relay.example; spf=none smtp.mailfrom=lieferant.example'],
            ['authentication-results', 'spf=pass smtp.mailfrom=lieferant.example; dmarc=pass action=none header.from=lieferant.example; compauth=pass reason=100'],
        ]);
        $result = (new MailAuthenticationCheck)->check($this->connection('', true), $second, $this->sender('rechnung@lieferant.example'));
        $this->assertFalse($result['confirmed']);
        $this->assertSame(['auth_missing'], $this->reasons($result['reasons']));

        $top = $this->message('rechnung@lieferant.example', [
            ['authentication-results', 'spf=pass smtp.mailfrom=lieferant.example; dmarc=pass action=none header.from=lieferant.example; compauth=pass reason=100'],
        ]);
        $this->assertTrue((new MailAuthenticationCheck)->check($this->connection('', true), $top, $this->sender('rechnung@lieferant.example'))['confirmed']);

        // Bei IMAP stünde die gefälschte Zeile des Absenders oben, wenn der Server keine eigene schreibt.
        $imap = (new MailAuthenticationCheck)->check($this->connection('', true, 'imap'), $top, $this->sender('rechnung@lieferant.example'));
        $this->assertFalse($imap['confirmed']);
        $this->assertSame(['auth_not_configured'], $this->reasons($imap['reasons']));
    }

    public function test_own_domain_from_a_foreign_server_is_red(): void {
        $result = (new MailAuthenticationCheck)->check($this->connection(), $this->message('chef@firma.example', [
            ['authentication-results', 'mx.firma.example; spf=softfail smtp.mailfrom=firma.example; dmarc=none header.from=firma.example'],
        ]), $this->sender('chef@firma.example'));

        $this->assertSame(['own_domain_foreign_server'], $this->reasons($result['reasons']));
    }

    public function test_evaluated_domain_must_match_the_sender(): void {
        $result = (new MailAuthenticationCheck)->check($this->connection(), $this->message('rechnung@lieferant.example', [
            ['authentication-results', 'mx.firma.example; dmarc=pass header.from=werbung.example'],
        ]), $this->sender('rechnung@lieferant.example'));

        $this->assertFalse($result['confirmed']);
        $this->assertContains('auth_domain_mismatch', $this->reasons($result['reasons']));
    }

    public function test_server_spam_verdict_and_multiple_from_lines(): void {
        $result = (new MailAuthenticationCheck)->check($this->connection(''), $this->message('rechnung@lieferant.example', [
            ['from', 'rechnung@lieferant.example'],
            ['from', 'chef@firma.example'],
            ['x-forefront-antispam-report', 'CIP:192.0.2.1;CTRY:;LANG:de;SCL:6;SRV:;IPV:NLI;'],
        ]), $this->sender('rechnung@lieferant.example'));

        $this->assertContains('multiple_from', $this->reasons($result['reasons']));
        $this->assertContains('server_spam', $this->reasons($result['reasons']));
    }

    public function test_two_mailboxes_in_one_from_line_are_two_senders(): void {
        $reasons = fn (string $from): array => $this->reasons((new MailAuthenticationCheck)->check($this->connection(''), $this->message('rechnung@lieferant.example', [
            ['from', $from],
        ]), $this->sender('rechnung@lieferant.example'))['reasons']);

        $this->assertContains('multiple_from', $reasons('Böse <x@evil.example>, <rechnung@lieferant.example>'));
        $this->assertNotContains('multiple_from', $reasons('"rechnung@lieferant.example" <rechnung@lieferant.example>'), 'Adresse im Anzeigenamen in Anführungszeichen');
        $this->assertNotContains('multiple_from', $reasons('Erika Beispiel (Buchhaltung) <rechnung@lieferant.example>'));
    }

    // ── Identität ───────────────────────────────────────────────────────────

    public function test_lookalike_of_the_own_domain_is_red(): void {
        $reasons = (new MailIdentityCheck)->check($this->message('chef@flrma.example'), $this->sender('chef@flrma.example'));

        $this->assertSame(['lookalike_own_domain'], $this->reasons($reasons));
    }

    public function test_confusable_idn_of_a_party_domain_is_red(): void {
        // Kyrillisches „е“ statt des lateinischen.
        $email = 'rechnung@li' . "\u{0435}" . 'ferant.example';
        $reasons = (new MailIdentityCheck)->check($this->message($email), $this->sender($email));

        $this->assertSame(['lookalike_party_domain'], $this->reasons($reasons));
    }

    public function test_failed_similarity_check_is_never_green(): void {
        // Sicherheitsprüfung Welle 4: Über der Grenze des Index entfiel die Prüfung still.
        $base = $this->sender('chef@flrma.example');
        $sender = new SenderContext(
            organizationId: 1, email: $base->email, domain: $base->domain, registrable: $base->registrable, ownDomain: false,
            customerIds: [], supplierIds: [], partyIbanHashes: [], ownIbanHashes: [], ownDomains: [self::OWN],
            partyDomains: array_map(static fn (int $i): string => 'partei' . $i . '.example', range(1, DomainSimilarityIndex::MAX_KNOWN_DOMAINS)),
        );

        $this->assertSame(['check_failed'], $this->reasons((new MailIdentityCheck)->check($this->message('chef@flrma.example'), $sender)));
    }

    public function test_known_domain_is_not_a_lookalike(): void {
        $this->assertSame([], (new MailIdentityCheck)->check($this->message('rechnung@lieferant.example'), $this->sender('rechnung@lieferant.example')));
    }

    public function test_foreign_and_known_addresses_in_the_display_name(): void {
        $foreign = (new MailIdentityCheck)->check($this->message('x@versand.example', fromName: 'info@paket.example'), $this->sender('x@versand.example'));
        $this->assertSame(['display_name_address'], $this->reasons($foreign));

        $known = (new MailIdentityCheck)->check($this->message('x@versand.example', fromName: 'buchhaltung@lieferant.example'), $this->sender('x@versand.example'));
        $this->assertSame(['display_name_known_address'], $this->reasons($known));
    }

    public function test_reply_to_a_foreign_domain(): void {
        $unknown = (new MailIdentityCheck)->check($this->message('x@versand.example', replyTo: ['zahlung@angreifer.example']), $this->sender('x@versand.example'));
        $this->assertSame(['reply_to_differs'], $this->reasons($unknown));

        $customer = (new MailIdentityCheck)->check($this->message('einkauf@kunde.example', replyTo: ['zahlung@angreifer.example']), $this->sender('einkauf@kunde.example', customer: true));
        $this->assertSame(['reply_to_differs_known'], $this->reasons($customer));

        $own = (new MailIdentityCheck)->check($this->message('chef@firma.example', replyTo: ['chef.privat@angreifer.example']), $this->sender('chef@firma.example'));
        $this->assertSame(['reply_to_differs_known'], $this->reasons($own));

        $sameDomain = (new MailIdentityCheck)->check($this->message('einkauf@kunde.example', replyTo: ['buchhaltung@kunde.example']), $this->sender('einkauf@kunde.example', customer: true));
        $this->assertSame([], $sameDomain);
    }

    // ── Links ───────────────────────────────────────────────────────────────

    public function test_link_text_naming_another_domain_than_its_target(): void {
        $check = new MailLinkCheck;

        $this->assertTrue($check->mismatches('<p><a href="https://login.angreifer.example/bank">https://www.bank.example/login</a></p>'));
        $this->assertTrue($check->mismatches('<a href="https://angreifer.example"><span>www.</span><b>bank.example</b></a>'));
        // Text zwischen Kind-Elementen zählt mit (php-common-toolkit 2.23: Element::getText()).
        $this->assertTrue($check->mismatches('<a href="https://angreifer.example">Login bei <b>Ihrer</b> Bank: https://www.bank.example/login</a>'));
        $this->assertFalse($check->mismatches('<a href="https://www.bank.example/login">www.bank.example</a>'));
        $this->assertFalse($check->mismatches('<a href="https://download.example/f/1">rechnung.pdf</a>'));
        $this->assertFalse($check->mismatches('<a href="https://angreifer.example">Hier klicken</a>'));
        $this->assertFalse($check->mismatches(null));

        $padded = '<p><a href="https://login.angreifer.example/bank">https://www.bank.example/login</a></p><!--' . str_repeat('x', 2 * 1024 * 1024) . '-->';
        $this->assertTrue($check->mismatches($padded), 'Auffüllen über die Grenze schaltet die Prüfung nicht ab.');
        $nested = str_repeat('<noscript><legend><script></blockquote>', 3_000) . '</script><a href="https://login.angreifer.example/bank">https://www.bank.example/login</a>';
        $this->assertTrue($check->mismatches($nested), 'Verschachteln schaltet die Prüfung nicht ab.');
    }

    // ── Anhänge ─────────────────────────────────────────────────────────────

    public function test_executable_and_disguised_attachments_are_blocked(): void {
        $pe = 'MZ' . str_repeat("\0", 0x3A) . pack('V', 0x40) . "PE\0\0" . str_repeat("\0", 64);
        $message = $this->message('x@versand.example', attachments: [
            new MailAttachment('lieferschein.pdf', 'application/pdf', '%PDF-1.7 harmlos'),
            new MailAttachment('rechnung.pdf.exe', 'application/pdf', 'x'),
            new MailAttachment('rechnung' . "\u{202E}" . 'fdp.exe', 'application/pdf', 'x'),
            new MailAttachment('rechnung.pdf', 'application/pdf', $pe),
            new MailAttachment('Rechnung.exe. ', 'application/octet-stream', 'x'),
        ]);

        $result = (new MailAttachmentCheck)->check($message);

        $this->assertSame(['1', '2', '3', '4'], $result['blocked']);
        $this->assertSame(['attachment_executable', 'attachment_disguised'], $this->reasons($result['reasons']));
    }

    public function test_invisible_characters_and_streams_cannot_hide_an_executable(): void {
        $check = new MailAttachmentCheck;

        foreach (["rechnung.js\u{200B}", "rechnung.j\u{00AD}s", "rechnung.vbs\u{FEFF}", "rechnung.v\u{2060}bs", "rechnung\x07.pdf"] as $name) {
            $this->assertSame(MailTrustReason::AttachmentDisguised, $check->classify($name, "WScript.Echo('x')"), json_encode($name, JSON_THROW_ON_ERROR));
        }
        $this->assertSame(MailTrustReason::AttachmentExecutable, $check->classify('rechnung.pdf:x.js', 'x'), 'Abgelegt wird der ganze Name.');
        $this->assertNull($check->classify('Protokoll 10:30.pdf', '%PDF-1.7'));
        $this->assertSame("rechnung.js\u{FFFD}", MailAttachmentCheck::visibleName("rechnung.js\u{200B}"));
    }

    public function test_risky_but_not_blocked_attachments(): void {
        $check = new MailAttachmentCheck;

        $this->assertSame(MailTrustReason::AttachmentArchive, $check->classify('belege.zip', 'PK'));
        $this->assertSame(MailTrustReason::AttachmentMacro, $check->classify('kalkulation.xlsm', 'PK'));
        $this->assertSame(MailTrustReason::AttachmentHtml, $check->classify('login.html', '<html>'));
        $this->assertSame(MailTrustReason::AttachmentOneNote, $check->classify('notiz.one', 'x'));
        $this->assertNull($check->classify('mz-protokoll.txt', 'MZ Projekttermin'));
        $this->assertNull($check->classify('rechnung.pdf', '%PDF-1.7'));
    }

    public function test_visible_name_shows_direction_controls(): void {
        $this->assertSame("rechnung\u{FFFD}fdp.exe", MailAttachmentCheck::visibleName("rechnung\u{202E}fdp.exe"));
    }
}
