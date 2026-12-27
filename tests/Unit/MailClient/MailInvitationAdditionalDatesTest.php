<?php
/*
 * Created on   : Sun Dec 27 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailInvitationAdditionalDatesTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\MailClient;

use App\Services\MailClient\Invitations\Dto\MailInvitation;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Welche Termine einer Einladung der Kalender nicht übernimmt (RDATE, unlesbare Regel). */
final class MailInvitationAdditionalDatesTest extends TestCase {
    private const string MASTER = "BEGIN:VEVENT\r\nUID:a@example.test\r\nDTSTART:20270105T090000Z\r\nDTEND:20270105T100000Z\r\n%sEND:VEVENT\r\n";

    private const string MOVED = "BEGIN:VEVENT\r\nUID:a@example.test\r\nRECURRENCE-ID:20270203T090000Z\r\nDTSTART:20270204T110000Z\r\nDTEND:20270204T120000Z\r\n%sEND:VEVENT\r\n";

    /** @param list<string> $expected */
    #[DataProvider('invitations')]
    public function test_additional_dates(string $events, array $expected, bool $unreadableRule = false): void {
        $invitation = $this->parse('REQUEST', $events);

        $this->assertSame($expected, array_map(static fn (CarbonImmutable $d): string => $d->utc()->format('Y-m-d H:i'), $invitation->additionalDates));
        $this->assertSame($unreadableRule, $invitation->unreadableRule);
        $this->assertSame($expected !== [] || $unreadableRule, $invitation->isIncomplete());
    }

    /** @return iterable<string, array{0: string, 1: list<string>, 2?: bool}> */
    public static function invitations(): iterable {
        $rdate = "RDATE:20270210T090000Z,20270203T090000Z\r\n";
        yield 'einzelner Termin' => [sprintf(self::MASTER, ''), []];
        yield 'Serie ohne Zusatztermin' => [sprintf(self::MASTER, "RRULE:FREQ=WEEKLY;COUNT=3\r\n"), []];
        yield 'nur Zusatztermine, sortiert' => [sprintf(self::MASTER, $rdate), ['2027-02-03 09:00', '2027-02-10 09:00']];
        yield 'der erste Termin noch einmal genannt' => [sprintf(self::MASTER, "RDATE:20270105T090000Z\r\n"), []];
        yield 'als Zeitraum' => [sprintf(self::MASTER, "RDATE;VALUE=PERIOD:20270203T090000Z/PT2H\r\n"), ['2027-02-03 09:00']];
        yield 'ausgenommen' => [sprintf(self::MASTER, $rdate . "EXDATE:20270210T090000Z\r\n"), ['2027-02-03 09:00']];
        yield 'ohne Serie verschoben: der neue Beginn' => [sprintf(self::MASTER, $rdate) . sprintf(self::MOVED, ''), ['2027-02-04 11:00', '2027-02-10 09:00']];
        yield 'abgesagt' => [sprintf(self::MASTER, $rdate) . sprintf(self::MOVED, "STATUS:CANCELLED\r\n"), ['2027-02-10 09:00']];
        yield 'in einer Serie verschoben: steht schon im Kalender' => [sprintf(self::MASTER, "RRULE:FREQ=WEEKLY;COUNT=3\r\n" . $rdate) . sprintf(self::MOVED, ''), ['2027-02-10 09:00']];
        yield 'unlesbare Regel' => [sprintf(self::MASTER, "RRULE:FREQ=NIE\r\n"), [], true];
    }

    public function test_a_cancellation_is_never_incomplete(): void {
        $this->assertFalse($this->parse('CANCEL', sprintf(self::MASTER, "RDATE:20270203T090000Z\r\n"))->isIncomplete());
    }

    private function parse(string $method, string $events): MailInvitation {
        $invitation = MailInvitation::parse("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nMETHOD:{$method}\r\n{$events}END:VCALENDAR\r\n", 'Europe/Berlin');
        $this->assertNotNull($invitation);

        return $invitation;
    }
}
