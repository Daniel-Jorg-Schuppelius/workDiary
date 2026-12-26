<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ProtocolImapSessionTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\MailClient\Imap;

use App\Services\MailClient\Exceptions\MailAuthException;
use App\Services\MailClient\Imap\Exceptions\ImapFailure;
use App\Services\MailClient\Imap\Protocol\ProtocolImapSession;
use Carbon\CarbonImmutable;
use Tests\TestCase;
use Webklex\PHPIMAP\Config;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;

/**
 * Die echte IMAP-Sitzung gegen eine Gegenstelle im Speicher (MVP-2037):
 * Antwortzerlegung (LIST mit NIL und mUTF-7-Literal, SELECT-Codes, FETCH mit
 * Literal, BODYSTRUCTURE und MODSEQ, COPYUID/APPENDUID), Literale beim
 * Senden, Fehlerabbildung und der Mitschnitt: nie EXPUNGE ohne UID, nie
 * `BODY[` ohne PEEK, nie RFC822.TEXT.
 */
final class ProtocolImapSessionTest extends TestCase {
    private const string CAPS = "* CAPABILITY IMAP4rev1 UIDPLUS MOVE SPECIAL-USE CONDSTORE\r\n{tag} OK done\r\n";

    /** @param list<string> $replies */
    private function imapSession(array $replies, string $greeting = ''): ProtocolImapSession {
        $stream = ScriptedImapStream::open($replies, $greeting);
        $protocol = new ImapProtocol(new Config, true, 'ssl');
        $protocol->stream = $stream;

        return new ProtocolImapSession($protocol, $stream);
    }

    private function assertSafeTranscript(): void {
        foreach (ScriptedImapStream::$commands as $command) {
            $this->assertDoesNotMatchRegularExpression('/^W\d+ EXPUNGE/', $command);
            $this->assertDoesNotMatchRegularExpression('/BODY\[/', $command);
            $this->assertStringNotContainsString('RFC822.TEXT', $command);
        }
    }

    public function test_login_quotes_and_refreshes_capabilities(): void {
        $session = $this->imapSession(["{tag} OK logged in\r\n", self::CAPS]);

        $session->login('erika@example.test', 'ge"he\\im');

        $this->assertSame('W1 LOGIN "erika@example.test" "ge\\"he\\\\im"', ScriptedImapStream::$commands[0]);
        $this->assertTrue($session->capabilities()->has('MOVE'));
        $this->assertTrue($session->capabilities()->canMoveSafely());
    }

    public function test_login_sends_eight_bit_passwords_as_literal(): void {
        $session = $this->imapSession(["{tag} OK logged in\r\n", self::CAPS]);

        $session->login('erika', 'Pässwört');

        $this->assertSame('W1 LOGIN "erika" {' . strlen('Pässwört') . "}\r\nPässwört", ScriptedImapStream::$commands[0]);
    }

    public function test_rejected_login_is_an_auth_failure(): void {
        $session = $this->imapSession(["{tag} NO [AUTHENTICATIONFAILED] Invalid credentials\r\n"]);

        try {
            $session->login('erika', 'falsch');
            $this->fail('Anmeldung abgelehnt');
        } catch (ImapFailure $e) {
            $this->assertSame(ImapFailure::AUTH, $e->reason);
            $this->assertInstanceOf(MailAuthException::class, $e->toProviderException());
            $this->assertStringNotContainsString('falsch', $e->getMessage());
        }
    }

    public function test_login_disabled_is_refused_without_sending_the_password(): void {
        $session = $this->imapSession(["* CAPABILITY IMAP4rev1 LOGINDISABLED\r\n{tag} OK\r\n"]);
        $this->callCapability($session);

        try {
            $session->login('erika', 'geheim');
            $this->fail('LOGINDISABLED');
        } catch (ImapFailure $e) {
            $this->assertSame(ImapFailure::LOGIN_DISABLED, $e->reason);
        }
        $this->assertCount(1, ScriptedImapStream::$commands);
    }

    public function test_starttls_refused_and_bye_greeting(): void {
        $session = $this->imapSession(["{tag} BAD STARTTLS unknown\r\n"], "* OK ready\r\n");
        try {
            $session->start(false);
            $this->fail('STARTTLS abgelehnt');
        } catch (ImapFailure $e) {
            $this->assertSame(ImapFailure::TLS_UNSUPPORTED, $e->reason);
        }

        $session = $this->imapSession([], "* BYE overloaded\r\n");
        try {
            $session->start(false);
            $this->fail('BYE zur Begrüßung');
        } catch (ImapFailure $e) {
            $this->assertSame(ImapFailure::CLOSED, $e->reason);
        }
    }

    public function test_list_with_nil_delimiter_literal_name_and_noselect(): void {
        $session = $this->imapSession([self::CAPS, implode('', [
            "* LIST (\\HasNoChildren) \"/\" INBOX\r\n",
            "* LIST (\\Drafts) \"/\" {12}\r\nEntw&APw-rfe\r\n",
            "* LIST (\\Noselect \\HasChildren) \"/\" \"Projekte\"\r\n",
            "* LIST () NIL Flach\r\n",
            "{tag} OK LIST done\r\n",
        ])]);
        $this->callCapability($session);

        $mailboxes = $session->listMailboxes();

        $this->assertSame('W2 LIST "" "*" RETURN (SPECIAL-USE)', ScriptedImapStream::$commands[1]);
        $this->assertSame(['INBOX', 'Entw&APw-rfe', 'Projekte', 'Flach'], array_map(static fn ($m): string => $m->name, $mailboxes));
        $this->assertTrue($mailboxes[1]->hasAttribute('\\drafts'));
        $this->assertTrue($mailboxes[2]->hasAttribute('\\Noselect'));
        $this->assertNull($mailboxes[3]->delimiter);
    }

    public function test_select_reads_response_codes_and_no_means_null(): void {
        $session = $this->imapSession([self::CAPS, implode('', [
            "* 3 EXISTS\r\n",
            "* OK [UIDVALIDITY 3857529045] UIDs valid\r\n",
            "* OK [UIDNEXT 4392] Predicted next UID\r\n",
            "* OK [HIGHESTMODSEQ 715194045007] Highest\r\n",
            "* OK [PERMANENTFLAGS (\\Seen \\Deleted)] Limited\r\n",
            "{tag} OK [READ-ONLY] EXAMINE completed\r\n",
        ]), "{tag} NO [NONEXISTENT] Unknown Mailbox\r\n"]);
        $this->callCapability($session);

        $status = $session->select('Kunde &- Partner', true);
        $this->assertNotNull($status);

        $this->assertSame('W2 EXAMINE "Kunde &- Partner" (CONDSTORE)', ScriptedImapStream::$commands[1]);
        $this->assertSame(3857529045, $status->uidValidity);
        $this->assertSame(4392, $status->uidNext);
        $this->assertSame(715194045007, $status->highestModseq);
        $this->assertTrue($status->storesFlag('\\Seen'));
        $this->assertFalse($status->storesFlag('\\Flagged'));
        $this->assertNull($session->select('Fehlt', false));
    }

    public function test_fetch_summaries_parses_literal_headers_structure_and_modseq(): void {
        $headers = "Date: Wed, 16 Dec 2026 10:00:00 +0100\r\nSubject: Hallo\r\n\r\n";
        $session = $this->imapSession([implode('', [
            '* 12 FETCH (UID 7 MODSEQ (900) FLAGS (\\Seen $Forwarded) INTERNALDATE "16-Dec-2026 09:00:00 +0000" RFC822.SIZE 4286 BODY[HEADER.FIELDS (DATE FROM TO CC BCC REPLY-TO SUBJECT MESSAGE-ID IN-REPLY-TO REFERENCES)] {' . strlen($headers) . "}\r\n" . $headers,
            ' BODYSTRUCTURE (("text" "plain" ("charset" "utf-8") NIL NIL "7bit" 12 1 NIL NIL NIL NIL)("application" "pdf" ("name" "a.pdf") NIL NIL "base64" 400 NIL ("attachment" ("filename" "a.pdf")) NIL NIL) "mixed" ("boundary" "xx") NIL NIL NIL))' . "\r\n",
            "* 13 FETCH (UID 99 FLAGS (\\Seen))\r\n",
            "{tag} OK FETCH done\r\n",
        ])]);

        $summaries = $session->fetchSummaries([7, 8, 9]);

        $this->assertStringStartsWith('W1 UID FETCH 7:9 (UID FLAGS INTERNALDATE RFC822.SIZE BODY.PEEK[HEADER.FIELDS (', ScriptedImapStream::$commands[0]);
        $this->assertCount(1, $summaries, 'unaufgeforderte FETCH-Zeilen fremder UIDs fallen weg');
        $summary = $summaries[0];
        $this->assertSame(7, $summary->uid);
        $this->assertTrue($summary->hasFlag('\\seen'));
        $this->assertSame(900, $summary->modseq);
        $this->assertSame(4286, $summary->size);
        $this->assertSame($headers, $summary->headers);
        $this->assertSame(CarbonImmutable::parse('2026-12-16 09:00:00', 'UTC')->toIso8601String(), $summary->internalDate?->toIso8601String());
        $this->assertNotNull($summary->structure);
        $this->assertTrue($summary->structure->hasAttachments());
        $this->assertSame('2', $summary->structure->layout()['attachments'][0]->section);
        $this->assertSafeTranscript();
    }

    public function test_fetch_sections_uses_peek_and_enforces_the_literal_limit(): void {
        $session = $this->imapSession([
            "* 1 FETCH (UID 7 BODY[1] {5}\r\nHallo BODY[2] NIL)\r\n{tag} OK\r\n",
            "* 1 FETCH (UID 7 BODY[2] {5000}\r\n",
        ]);

        $this->assertSame(['1' => 'Hallo'], $session->fetchSections(7, ['1', '2'], 100));
        $this->assertSame('W1 UID FETCH 7 (UID BODY.PEEK[1] BODY.PEEK[2])', ScriptedImapStream::$commands[0]);

        try {
            $session->fetchSections(7, ['2'], 100);
            $this->fail('Literal über der Grenze');
        } catch (ImapFailure $e) {
            $this->assertSame(ImapFailure::TOO_LARGE, $e->reason);
        }
        $this->assertSafeTranscript();
    }

    public function test_copy_and_move_read_copyuid_and_expunge_names_the_uid(): void {
        $session = $this->imapSession([
            "{tag} OK [COPYUID 38505 304 3956] Done\r\n",
            "* OK [COPYUID 38505 305 3957] Moved\r\n* 2 EXPUNGE\r\n{tag} OK Done\r\n",
            "{tag} OK\r\n",
            "{tag} OK Done\r\n",
            "{tag} NO [TRYCREATE] No such mailbox\r\n",
        ]);

        $copy = $session->copyUid(304, 'Archiv');
        $move = $session->moveUid(305, 'Archiv');
        $session->storeFlags(304, ['\\Deleted'], true);
        $session->expungeUid(304);

        $this->assertSame(3956, $copy->targetUid);
        $this->assertFalse($copy->sourceExpunged);
        $this->assertSame(3957, $move->targetUid);
        $this->assertTrue($move->sourceExpunged);
        $this->assertSame([
            'W1 UID COPY 304 "Archiv"',
            'W2 UID MOVE 305 "Archiv"',
            'W3 UID STORE 304 +FLAGS.SILENT (\\Deleted)',
            'W4 UID EXPUNGE 304',
        ], ScriptedImapStream::$commands);

        try {
            $session->copyUid(306, 'Fehlt');
            $this->fail('Ziel fehlt');
        } catch (ImapFailure $e) {
            $this->assertSame('TRYCREATE', $e->responseCode);
            $this->assertFalse($e->breaksSession());
        }
        $this->assertSafeTranscript();
    }

    public function test_append_sends_a_literal_and_reads_appenduid(): void {
        $mime = "Subject: x\r\n\r\nHallo\r\n";
        $session = $this->imapSession(["{tag} OK [APPENDUID 38505 3955] APPEND completed\r\n", ScriptedImapStream::REJECT . "{tag} NO [TRYCREATE] Mailbox does not exist\r\n"]);

        $uid = $session->append('Gesendet', $mime, ['\\Seen'], CarbonImmutable::parse('2026-12-07 10:00:00', 'UTC'));

        $this->assertSame(3955, $uid);
        $this->assertSame('W1 APPEND "Gesendet" (\\Seen) "07-Dec-2026 10:00:00 +0000" {' . strlen($mime) . "}\r\n" . $mime, ScriptedImapStream::$commands[0]);

        try {
            $session->append('Fehlt', $mime, ['\\Seen'], null);
            $this->fail('Ordner fehlt');
        } catch (ImapFailure $e) {
            $this->assertSame('TRYCREATE', $e->responseCode);
        }
    }

    public function test_search_filters_uids_below_the_start(): void {
        $session = $this->imapSession(["* SEARCH 4 9 12\r\n{tag} OK\r\n", "* SEARCH 2\r\n{tag} OK\r\n"]);

        $this->assertSame([9, 12], $session->searchUids(9, CarbonImmutable::parse('2026-12-01')));
        $this->assertSame('W1 UID SEARCH UID 9:* SINCE 1-Dec-2026', ScriptedImapStream::$commands[0]);
        $this->assertSame([2], $session->searchMessageId('<a@example.test>'));
        $this->assertSame('W2 UID SEARCH HEADER Message-ID "<a@example.test>"', ScriptedImapStream::$commands[1]);
    }

    public function test_a_broken_stream_marks_the_session_and_close_skips_logout(): void {
        $session = $this->imapSession(["* 1 FETCH (UID 7 BODY[1] {100}\r\nnur zehn B"]);

        try {
            $session->fetchSections(7, ['1'], 1000);
            $this->fail('Abbruch mitten im Literal');
        } catch (ImapFailure $e) {
            $this->assertSame(ImapFailure::CLOSED, $e->reason);
            $this->assertTrue($e->breaksSession());
        }
        $session->close();

        $this->assertCount(1, ScriptedImapStream::$commands, 'kein LOGOUT auf kaputtem Datenstrom');
    }

    public function test_close_logs_out(): void {
        $session = $this->imapSession(["* BYE\r\n{tag} OK\r\n"]);

        $session->close();

        $this->assertSame(['W1 LOGOUT'], ScriptedImapStream::$commands);
    }

    /** Ein beliebiger Befehl, dessen Antwort eine `* CAPABILITY`-Zeile trägt, setzt die Fähigkeiten. */
    private function callCapability(ProtocolImapSession $session): void {
        $session->searchMessageId('x');
    }
}
