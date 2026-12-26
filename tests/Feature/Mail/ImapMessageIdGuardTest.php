<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapMessageIdGuardTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Models\Mail\EmailConnection;
use App\Services\Mail\Dto\MailboxLocation;
use App\Services\Mail\ImapMailboxGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Throwable;

/**
 * Die Message-ID einer fremden Mail geht in die IMAP-Suche: alles, was kein
 * einzelnes Atom ist, wird abgewiesen, bevor eine Verbindung entsteht.
 */
final class ImapMessageIdGuardTest extends TestCase {
    #[DataProvider('unsafeMessageIds')]
    public function test_an_unsafe_message_id_is_rejected_without_connecting(string $messageId): void {
        $this->assertNull((new ImapMailboxGateway)->find($this->unreachableConnection(), $messageId));
    }

    /** @return array<string, array{string}> */
    public static function unsafeMessageIds(): array {
        return [
            'leer' => ['<>'],
            'Leerzeichen' => ['<abc def@example.test>'],
            'Tabulator' => ["<abc\tdef@example.test>"],
            'Zeilenumbruch' => ["<abc@example.test>\r\nA1 DELETE INBOX"],
            'Anführungszeichen' => ['<abc"def@example.test>'],
            'runde Klammern' => ['<abc(def)@example.test>'],
            'Backslash' => ['<abc\\def@example.test>'],
            'geschweifte Klammern' => ['<abc{5}@example.test>'],
            'spitze Klammer innen' => ['<abc<def@example.test>'],
            'Nullbyte' => ["<abc\x00def@example.test>"],
            'Steuerzeichen DEL' => ["<abc\x7fdef@example.test>"],
            'über 255 Zeichen' => ['<' . str_repeat('a', 250) . '@example.test>'],
        ];
    }

    /** Phase 209 (MVP-2110): Verschieben sucht über dieselbe ID. */
    #[DataProvider('unsafeMessageIds')]
    public function test_an_unsafe_message_id_is_not_relocated_without_connecting(string $messageId): void {
        $this->assertNull((new ImapMailboxGateway)->relocate($this->unreachableConnection(), new MailboxLocation('INBOX', $messageId), 'Ablage'));
    }

    /** Gegenprobe: eine gültige ID kommt bis zum Verbindungsaufbau, der hier scheitert. */
    public function test_a_plain_message_id_reaches_the_connection(): void {
        $thrown = false;

        try {
            (new ImapMailboxGateway)->find($this->unreachableConnection(), '<abc-123@example.test>');
        } catch (Throwable) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
    }

    private function unreachableConnection(): EmailConnection {
        return new EmailConnection([
            'name' => 'Rechnungen', 'host' => '127.0.0.1', 'port' => 1, 'encryption' => 'none',
            'username' => 'rechnung@example.test', 'password' => 'geheim', 'folder' => 'INBOX',
        ]);
    }
}
