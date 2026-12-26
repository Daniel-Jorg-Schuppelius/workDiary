<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvitationFixtures.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Invitations;

/**
 * Kalenderteile für die Einladungstests: erfundene Personen unter
 * `@example.test`, Zeiten in UTC.
 */
trait InvitationFixtures {
    /**
     * Ein VEVENT; Schlüssel: uid, sequence, start, end, summary, organizer,
     * attendees (Zeilen ohne `ATTENDEE`), rrule, recurrence_id, status, location, extra (Zeilen).
     *
     * @param  array<string, mixed>  $o
     */
    protected static function vevent(array $o = []): string {
        $o += [
            'uid' => 'besprechung-1@example.test',
            'sequence' => 0,
            'start' => '20270105T090000Z',
            'end' => '20270105T100000Z',
            'summary' => 'Abstimmung Projekt',
            'organizer' => 'berta@example.test',
            'attendees' => [
                ';CN=Anna Beispiel;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:anna@example.test',
                ';CN=Carl Muster;ROLE=OPT-PARTICIPANT;PARTSTAT=ACCEPTED:mailto:carl@example.test',
            ],
            'extra' => [],
        ];
        $lines = ['BEGIN:VEVENT', 'UID:' . $o['uid'], 'DTSTAMP:20261218T080000Z', 'SEQUENCE:' . $o['sequence']];
        if (isset($o['recurrence_id'])) {
            $lines[] = 'RECURRENCE-ID:' . $o['recurrence_id'];
        }
        $lines[] = 'DTSTART:' . $o['start'];
        $lines[] = 'DTEND:' . $o['end'];
        $lines[] = 'SUMMARY:' . $o['summary'];
        foreach (['rrule' => 'RRULE', 'status' => 'STATUS', 'location' => 'LOCATION'] as $key => $name) {
            if (isset($o[$key])) {
                $lines[] = $name . ':' . $o[$key];
            }
        }
        $lines[] = 'ORGANIZER;CN=Berta Beispiel:mailto:' . $o['organizer'];
        foreach ($o['attendees'] as $attendee) {
            $lines[] = 'ATTENDEE' . $attendee;
        }
        $lines = [...$lines, ...$o['extra'], 'END:VEVENT'];

        return implode("\r\n", $lines) . "\r\n";
    }

    protected static function ics(string $method, string ...$vevents): string {
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Beispiel//Kalender//DE\r\nMETHOD:{$method}\r\n" . implode('', $vevents) . "END:VCALENDAR\r\n";
    }
}
