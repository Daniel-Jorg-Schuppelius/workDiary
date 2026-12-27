<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationRecordsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Migration;

use App\Enums\Communication\CommunicationVisibility;
use App\Enums\Event\EventVisibility;
use App\Enums\MailClient\{MailMigrationItemState, MailMigrationKind, MailMigrationStatus};
use App\Models\Calendar\Event;
use App\Models\Communication\CommunicationNote;
use App\Models\Contacts\AddressBookContact;
use App\Models\Integration\ExternalReference;
use App\Models\MailClient\{MailMigrationItem, MailMigrationRun};
use App\Models\Platform\User;
use App\Services\Contacts\AddressBook\AddressBook;
use App\Services\Event\EventService;
use App\Services\MailClient\Migration\{MailMigrationFiles, MailMigrationOrigin};
use CommonToolkit\Helper\FileSystem\FileTypes\ZipFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Abnahme MVP-2091 für Kontakte, Termine, Aufgaben und Notizen: Export und
 * erneute Übernahme ergeben denselben Bestand, Doppeltes wird erkannt, die
 * Herkunft steht als Fremdreferenz am Datensatz.
 */
final class MailMigrationRecordsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->setUpOrganization();
        Storage::fake(MailMigrationFiles::DISK);
    }

    /** @param  array<string, string>  $extra */
    private function prepare(User $user, MailMigrationKind $kind, UploadedFile $file, array $extra = []): MailMigrationRun {
        $this->actingAs($user)->post(route('mailclient.migration.store', $kind->value), ['file' => $file] + $extra)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return MailMigrationRun::query()->withoutGlobalScopes()->where('owner_user_id', $user->id)->latest('id')->firstOrFail();
    }

    private function start(User $user, MailMigrationRun $run): MailMigrationRun {
        $this->actingAs($user)->post(route('mailclient.migration.start', $run))->assertRedirect();

        return $run->refresh();
    }

    /** @return list<MailMigrationItemState> */
    private static function states(MailMigrationRun $run): array {
        $states = [];
        foreach (MailMigrationItem::query()->withoutGlobalScopes()->where('mail_migration_run_id', $run->id)->orderBy('position')->get() as $item) {
            $states[] = $item->state;
        }

        return $states;
    }

    private static function origins(MailMigrationKind $kind): int {
        return ExternalReference::query()->withoutGlobalScopes()->where('plugin_id', MailMigrationOrigin::PLUGIN_ID)->where('external_type', $kind->value)->count();
    }

    public function test_vcard_export_reimports_to_the_same_contacts(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $book = app(AddressBook::class);
        $book->create($anna, (int) $this->organization->id, ['contact_first_name' => 'Erika', 'contact_last_name' => 'Beispiel', 'company' => 'Beispiel Gartenbau', 'email' => 'erika.beispiel@example.test', 'phone' => '+49 30 1234567']);
        $book->create($anna, (int) $this->organization->id, ['contact_first_name' => 'Max', 'contact_last_name' => 'Muster', 'email' => 'max.muster@example.test']);
        $vcf = (string) $this->actingAs($anna)->get(route('address-book.export', ['book' => 'personal']))->assertOk()->getContent();

        // Die eigene Ausfuhr ist schon da.
        $own = $this->prepare($anna, MailMigrationKind::Contacts, UploadedFile::fake()->createWithContent('adressbuch.vcf', $vcf));
        $this->assertSame([MailMigrationItemState::Duplicate, MailMigrationItemState::Duplicate], self::states($own));

        $run = $this->start($ben, $this->prepare($ben, MailMigrationKind::Contacts, UploadedFile::fake()->createWithContent('adressbuch.vcf', $vcf)));
        $this->assertSame(MailMigrationStatus::Completed, $run->status);

        $fields = static fn (User $owner): array => AddressBookContact::query()->personalOf($owner)->orderBy('email')->get()
            ->map(static fn (AddressBookContact $c): array => [$c->contact_name, $c->company, $c->email, $c->phone])->all();
        $this->assertSame($fields($anna), $fields($ben));
        $this->assertSame(2, self::origins(MailMigrationKind::Contacts));

        $again = $this->prepare($ben, MailMigrationKind::Contacts, UploadedFile::fake()->createWithContent('adressbuch.vcf', $vcf));
        $this->assertSame([MailMigrationItemState::Duplicate, MailMigrationItemState::Duplicate], self::states($again));
    }

    public function test_ics_export_reimports_to_the_same_appointments(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $events = app(EventService::class);
        // Nur ganztägige Termine: Uhrzeiten schreibt der persönliche Feed ohne Zeitzone in UTC (Befund im Bericht zu MVP-2091).
        foreach ([['Betriebsferien', '2026-12-24', '2026-12-27'], ['Inventur', '2027-01-04', '2027-01-04']] as [$title, $from, $to]) {
            $events->create($events->withUtcTimes([
                'organization_id' => $this->organization->id,
                'title' => $title,
                'description' => 'Bitte Unterlagen mitbringen.',
                'started_at' => $from,
                'ended_at' => $to,
                'is_all_day' => true,
                'visibility' => EventVisibility::Private->value,
                'responsible_user_id' => $anna->id,
                'created_by' => $anna->id,
            ], 'Europe/Berlin'));
        }
        $ics = (string) $this->actingAs($anna)->get(route('events.ics.personal'))->assertOk()->getContent();

        $own = $this->prepare($anna, MailMigrationKind::Calendar, UploadedFile::fake()->createWithContent('kalender.ics', $ics), ['is_private' => '1']);
        $this->assertSame([MailMigrationItemState::Duplicate, MailMigrationItemState::Duplicate], self::states($own));

        $run = $this->start($ben, $this->prepare($ben, MailMigrationKind::Calendar, UploadedFile::fake()->createWithContent('kalender.ics', $ics), ['is_private' => '1']));
        $this->assertSame(MailMigrationStatus::Completed, $run->status);

        $shape = static fn (User $owner): array => Event::query()->where('responsible_user_id', $owner->id)->orderBy('started_at')->get()
            ->map(static fn (Event $e): array => [$e->title, $e->started_at->utc()->format('Y-m-d H:i'), $e->ended_at->utc()->format('Y-m-d H:i'), $e->is_all_day, $e->description])->all();
        $this->assertSame($shape($anna), $shape($ben));
        $this->assertTrue(Event::query()->where('responsible_user_id', $ben->id)->get()->every(static fn (Event $e): bool => $e->visibility === EventVisibility::Private));
        $this->assertSame(2, self::origins(MailMigrationKind::Calendar));

        $again = $this->prepare($ben, MailMigrationKind::Calendar, UploadedFile::fake()->createWithContent('kalender.ics', $ics), ['is_private' => '1']);
        $this->assertSame([MailMigrationItemState::Duplicate, MailMigrationItemState::Duplicate], self::states($again));
    }

    public function test_series_with_time_zone_exceptions_and_moved_occurrence_are_kept(): void {
        $anna = $this->orgUser();
        $ics = implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Beispiel//Kalender//DE',
            'BEGIN:VEVENT', 'UID:serie-1@example.test', 'SUMMARY:Teamrunde',
            'DTSTART;TZID=Europe/Berlin:20261221T100000', 'DTEND;TZID=Europe/Berlin:20261221T110000',
            'RRULE:FREQ=WEEKLY;COUNT=4', 'EXDATE;TZID=Europe/Berlin:20261228T100000', 'END:VEVENT',
            'BEGIN:VEVENT', 'UID:serie-1@example.test', 'RECURRENCE-ID;TZID=Europe/Berlin:20270104T100000', 'SUMMARY:Teamrunde (verschoben)',
            'DTSTART;TZID=Europe/Berlin:20270104T140000', 'DTEND;TZID=Europe/Berlin:20270104T150000', 'END:VEVENT',
            'BEGIN:VEVENT', 'UID:einzel-2@example.test', 'SUMMARY:Abstimmung Gartenplan', 'LOCATION:Besprechungsraum 2',
            'DTSTART:20261222T090000Z', 'DTEND:20261222T100000Z', 'END:VEVENT',
            'END:VCALENDAR',
        ]) . "\r\n";

        $run = $this->start($anna, $this->prepare($anna, MailMigrationKind::Calendar, UploadedFile::fake()->createWithContent('outlook.ics', $ics), ['is_private' => '1']));

        $this->assertSame(MailMigrationStatus::Completed, $run->status);
        $series = Event::query()->where('title', 'Teamrunde')->whereNull('series_id')->sole();
        $this->assertSame('2026-12-21 09:00', $series->started_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-12-21 10:00', $series->ended_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('FREQ=WEEKLY;COUNT=4', $series->recurrence_rule);
        $this->assertSame(['2026-12-28 09:00:00', '2027-01-04 09:00:00'], $series->recurrence_exceptions);
        // Ausgefallen und verschoben: von vier Terminen bleibt nach dem ersten nur der vierte als Instanz.
        $this->assertSame(['2027-01-11 09:00'], Event::query()->where('series_id', $series->id)->orderBy('started_at')->get()
            ->map(static fn (Event $e): string => $e->started_at->utc()->format('Y-m-d H:i'))->all());
        $moved = Event::query()->where('title', 'Teamrunde (verschoben)')->sole();
        $this->assertSame('2027-01-04 13:00', $moved->started_at->utc()->format('Y-m-d H:i'));
        $this->assertNull($moved->recurrence_rule);
        $single = Event::query()->where('title', 'Abstimmung Gartenplan')->sole();
        $this->assertSame('2026-12-22 09:00', $single->started_at->utc()->format('Y-m-d H:i'));
        $this->assertStringContainsString('Besprechungsraum 2', (string) $single->description);
    }

    public function test_additional_dates_of_a_series_are_named_as_missing(): void {
        $anna = $this->orgUser();
        $event = static fn (string $uid, string ...$lines): array => ['BEGIN:VEVENT', 'UID:' . $uid, 'SUMMARY:' . $uid, 'DTSTART:20261221T090000Z', 'DTEND:20261221T100000Z', ...$lines, 'END:VEVENT'];
        $ics = implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Beispiel//Kalender//DE',
            ...$event('mit-zusatz@example.test', 'RRULE:FREQ=WEEKLY;COUNT=2', 'RDATE:20261223T090000Z'),
            // Beginn, ausgenommener und verschobener Termin: Hier geht nichts verloren.
            ...$event('ohne-verlust@example.test', 'RDATE:20261221T090000Z,20261222T090000Z,20261224T090000Z', 'EXDATE:20261222T090000Z'),
            'BEGIN:VEVENT', 'UID:ohne-verlust@example.test', 'RECURRENCE-ID:20261224T090000Z', 'SUMMARY:Verschoben', 'DTSTART:20261224T110000Z', 'DTEND:20261224T120000Z', 'END:VEVENT',
            'END:VCALENDAR',
        ]) . "\r\n";

        $run = $this->prepare($anna, MailMigrationKind::Calendar, UploadedFile::fake()->createWithContent('serien.ics', $ics), ['is_private' => '1']);

        $notices = MailMigrationItem::query()->withoutGlobalScopes()->where('mail_migration_run_id', $run->id)->orderBy('position')->get()
            ->map(static fn (MailMigrationItem $item): array => $item->payload['notices'] ?? [])->all();
        $this->assertSame([['additional_dates'], [], ['moved_occurrence']], $notices);
        $this->actingAs($anna)->get(route('mailclient.migration.show', $run))->assertOk()->assertSeeText(__('mailclient_migration.notice.additional_dates'));
    }

    public function test_outlook_tasks_become_private_follow_ups(): void {
        $anna = $this->orgUser();
        $csv = "\"Betreff\";\"Beginnt am\";\"Fällig am\";\"Erledigt am\";\"Status\";\"Notizen\"\r\n"
            . "\"Angebot nachfassen\";\"14.12.2026\";\"22.12.2026\";\"\";\"Nicht begonnen\";\"Beim Kunden anrufen\"\r\n"
            . "\"Unterlagen ablegen\";\"01.12.2026\";\"05.12.2026\";\"05.12.2026\";\"Erledigt\";\"\"\r\n"
            . "\"Angebot nachfassen\";\"14.12.2026\";\"22.12.2026\";\"\";\"Nicht begonnen\";\"Beim Kunden anrufen\"\r\n";

        $run = $this->prepare($anna, MailMigrationKind::Tasks, UploadedFile::fake()->createWithContent('aufgaben.csv', $csv));
        $items = MailMigrationItem::query()->withoutGlobalScopes()->where('mail_migration_run_id', $run->id)->orderBy('position')->get();
        $this->assertTrue($items[0]->is_selected);
        // Erledigte Aufgaben sind vorab abgewählt.
        $this->assertFalse($items[1]->is_selected);
        $this->assertSame(MailMigrationItemState::Duplicate, $items[2]->state);

        $run = $this->start($anna, $run);
        $this->assertSame(MailMigrationStatus::Completed, $run->status);
        $this->assertSame([MailMigrationItemState::Done, MailMigrationItemState::Skipped, MailMigrationItemState::Duplicate], self::states($run));
        $note = CommunicationNote::query()->sole();
        $this->assertSame(CommunicationVisibility::Private, $note->visibility);
        $this->assertSame('Angebot nachfassen', $note->next_action);
        $this->assertSame((int) $anna->id, (int) $note->next_action_user_id);
        // 9 Uhr Ortszeit am Fälligkeitstag.
        $this->assertSame('2026-12-22 08:00:00', $note->next_action_due_at?->utc()->format('Y-m-d H:i:s'));

        $again = $this->prepare($anna, MailMigrationKind::Tasks, UploadedFile::fake()->createWithContent('aufgaben.csv', $csv));
        $this->assertSame(MailMigrationItemState::Duplicate, self::states($again)[0]);
        $this->assertSame('notes', MailMigrationItem::query()->withoutGlobalScopes()->where('mail_migration_run_id', $again->id)->orderBy('position')->firstOrFail()->detail('duplicate_of'));
    }

    public function test_text_notes_from_an_archive_become_private_notes(): void {
        $anna = $this->orgUser();
        $zip = ZipFile::createFromStrings([
            'notizen/material.txt' => "Material bestellen\nSchrauben und Dübel für die Pergola",
            'notizen/idee.txt' => 'Gartenhaus planen',
            'notizen/leer.txt' => '   ',
        ]);

        $run = $this->start($anna, $this->prepare($anna, MailMigrationKind::Notes, UploadedFile::fake()->createWithContent('notizen.zip', $zip)));

        $this->assertSame(MailMigrationStatus::Incomplete, $run->status);
        $subjects = CommunicationNote::query()->orderBy('subject')->pluck('subject')->all();
        $this->assertSame(['Gartenhaus planen', 'Material bestellen'], $subjects);
        $this->assertSame(1, $run->counts()['failed'] ?? 0);
        $this->assertTrue(CommunicationNote::query()->get()->every(static fn (CommunicationNote $n): bool => $n->visibility === CommunicationVisibility::Private && $n->next_action === null));
    }

    /** @param  list<list<string>>  $components  Zeilen je VTODO oder VEVENT */
    private static function ics(array $components): string {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Beispiel//Aufgaben//DE'];
        foreach ($components as $component) {
            array_push($lines, ...$component);
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines) . "\r\n";
    }

    /** @return list<list<string>> */
    private static function todos(string $firstTitle = 'Angebot nachfassen'): array {
        return [
            ['BEGIN:VTODO', 'UID:aufgabe-1@example.test', 'SUMMARY:' . $firstTitle, 'DESCRIPTION:Beim Kunden anrufen', 'DTSTART;VALUE=DATE:20261214',
                'DUE;TZID=Europe/Berlin:20261222T235959', 'PRIORITY:1', 'CATEGORIES:Vertrieb,Kunden', 'END:VTODO'],
            ['BEGIN:VTODO', 'UID:aufgabe-2@example.test', 'SUMMARY:Rückruf Lieferant', 'DUE;TZID=Europe/Berlin:20261221T143000', 'PRIORITY:5', 'END:VTODO'],
            ['BEGIN:VTODO', 'UID:aufgabe-3@example.test', 'SUMMARY:Unterlagen ablegen', 'DUE;VALUE=DATE:20261205', 'STATUS:COMPLETED', 'COMPLETED:20261205T100000Z', 'END:VTODO'],
            ['BEGIN:VTODO', 'UID:aufgabe-4@example.test', 'SUMMARY:Messestand buchen', 'STATUS:CANCELLED', 'END:VTODO'],
            ['BEGIN:VTODO', 'UID:aufgabe-5@example.test', 'SUMMARY:Wochenbericht', 'DUE;VALUE=DATE:20261224', 'RRULE:FREQ=WEEKLY', 'PRIORITY:9', 'END:VTODO'],
        ];
    }

    /** @return list<string> */
    private static function appointment(): array {
        return ['BEGIN:VEVENT', 'UID:termin-1@example.test', 'SUMMARY:Teamrunde', 'DTSTART:20261221T090000Z', 'DTEND:20261221T100000Z', 'END:VEVENT'];
    }

    public function test_vtodo_tasks_become_private_follow_ups_and_events_stay_for_the_calendar(): void {
        $anna = $this->orgUser();
        $ics = self::ics([...self::todos(), self::appointment()]);

        $run = $this->prepare($anna, MailMigrationKind::Tasks, UploadedFile::fake()->createWithContent('aufgaben.ics', $ics));
        $items = MailMigrationItem::query()->withoutGlobalScopes()->where('mail_migration_run_id', $run->id)->orderBy('position')->get();
        $this->assertSame([true, true, false, false, true], $items->map(static fn (MailMigrationItem $i): bool => (bool) $i->is_selected)->all());
        // 23:59:59 heißt „fällig am Tag“, eine echte Uhrzeit bleibt genau.
        $this->assertSame(['2026-12-22', null, '2026-12-14'], [$items[0]->detail('due'), $items[0]->detail('due_at'), $items[0]->detail('date')]);
        $this->assertSame(['2026-12-21', '2026-12-21T13:30:00+00:00'], [$items[1]->detail('due'), $items[1]->detail('due_at')]);
        $this->assertTrue((bool) $items[2]->detail('completed'));
        $this->assertSame(['task_cancelled'], $items[3]->detail('notices'));
        $this->assertTrue((bool) $items[3]->detail('completed'));
        $this->assertSame(['task_series'], $items[4]->detail('notices'));
        $this->assertSame(1, $run->option('elsewhere'));
        $this->actingAs($anna)->get(route('mailclient.migration.show', $run))
            ->assertOk()
            ->assertSee(trans_choice('mailclient_migration.show.elsewhere.tasks', 1, ['count' => 1]))
            ->assertSee(__('mailclient_migration.notice.task_series'));

        $run = $this->start($anna, $run);
        $this->assertSame(MailMigrationStatus::Completed, $run->status);
        $this->assertSame([MailMigrationItemState::Done, MailMigrationItemState::Done, MailMigrationItemState::Skipped, MailMigrationItemState::Skipped, MailMigrationItemState::Done], self::states($run));
        $notes = CommunicationNote::query()->get()->keyBy('subject');
        $this->assertSame(['Angebot nachfassen', 'Rückruf Lieferant', 'Wochenbericht'], $notes->keys()->sort()->values()->all());
        $this->assertTrue($notes->every(static fn (CommunicationNote $n): bool => $n->visibility === CommunicationVisibility::Private && (int) $n->next_action_user_id === (int) $anna->id));
        // Tag: 9 Uhr Ortszeit; Uhrzeit: genau.
        $this->assertSame('2026-12-22 08:00:00', $notes['Angebot nachfassen']->next_action_due_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-21 13:30:00', $notes['Rückruf Lieferant']->next_action_due_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-24 08:00:00', $notes['Wochenbericht']->next_action_due_at?->utc()->format('Y-m-d H:i:s'));
        $priority = static fn (string $level): string => __('mailclient_migration.tasks.priority', ['priority' => __('mailclient_migration.tasks.priority_' . $level)]);
        $this->assertSame("Beim Kunden anrufen\n\n" . $priority('high') . "\n\n" . __('mailclient_migration.tasks.categories', ['categories' => 'Vertrieb, Kunden']), $notes['Angebot nachfassen']->body);
        $this->assertSame('Rückruf Lieferant', $notes['Rückruf Lieferant']->body);
        $this->assertSame($priority('low'), $notes['Wochenbericht']->body);
        $this->assertSame(0, Event::query()->count());

        // Die UID erkennt die Aufgabe auch mit geändertem Titel.
        $again = $this->prepare($anna, MailMigrationKind::Tasks, UploadedFile::fake()->createWithContent('aufgaben.ics', self::ics(self::todos('Angebot nachfassen (neu)'))));
        $this->assertSame([MailMigrationItemState::Duplicate, MailMigrationItemState::Duplicate, MailMigrationItemState::Pending, MailMigrationItemState::Pending, MailMigrationItemState::Duplicate], self::states($again));
    }

    public function test_ics_with_only_the_other_kind_points_to_its_import(): void {
        $anna = $this->orgUser();

        $this->actingAs($anna)->post(route('mailclient.migration.store', MailMigrationKind::Tasks->value), [
            'file' => UploadedFile::fake()->createWithContent('termine.ics', self::ics([self::appointment()])),
        ])->assertSessionHasErrors(['file' => __('mailclient_migration.upload.only_events')]);
        $this->actingAs($anna)->post(route('mailclient.migration.store', MailMigrationKind::Calendar->value), [
            'file' => UploadedFile::fake()->createWithContent('aufgaben.ics', self::ics(self::todos())),
            'is_private' => '1',
        ])->assertSessionHasErrors(['file' => __('mailclient_migration.upload.only_tasks')]);

        $run = $this->prepare($anna, MailMigrationKind::Calendar, UploadedFile::fake()->createWithContent('gemischt.ics', self::ics([...self::todos(), self::appointment()])), ['is_private' => '1']);
        $this->assertSame(['Teamrunde'], MailMigrationItem::query()->withoutGlobalScopes()->where('mail_migration_run_id', $run->id)->get()->map(static fn (MailMigrationItem $i): mixed => $i->detail('title'))->all());
        $this->assertSame(5, $run->option('elsewhere'));
        $this->actingAs($anna)->get(route('mailclient.migration.show', $run))
            ->assertOk()
            ->assertSee(trans_choice('mailclient_migration.show.elsewhere.calendar', 5, ['count' => 5]));
    }
}
