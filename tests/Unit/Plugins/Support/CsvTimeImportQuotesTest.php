<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CsvTimeImportQuotesTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Plugins\Support;

use App\Plugins\Clockify\Sources\ClockifyCsvParser;
use App\Plugins\Kimai\Sources\KimaiCsvParser;
use App\Plugins\Support\{ImportedTimeEntry, RemoteTimeFingerprint};
use App\Plugins\Toggl\Sources\TogglCsvParser;
use App\Support\Toolkit\CsvFacade;
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\HashAlgorithm;
use CommonToolkit\Helper\Data\CryptoHelper;
use PHPUnit\Framework\TestCase;

/**
 * Anführungszeichen in CSV-Zeitexporten (MVP-2113): Werte kommen dekodiert an,
 * die Idempotenz-Schlüssel bleiben die bisherigen (über die verdoppelte Form,
 * die der Leser bis dahin lieferte), und ein escaptes Paar vor dem Trennzeichen
 * leert die Datei nicht mehr.
 */
final class CsvTimeImportQuotesTest extends TestCase {
    public function test_parse_rows_returns_decoded_values(): void {
        $this->assertSame(
            [['a', 'b', 'c'], ['x', 'Artikel "A"; rot', 'y']],
            CsvFacade::parseRows("a;b;c\nx;\"Artikel \"\"A\"\"; rot\";y\n", ';'),
        );
        $this->assertSame(
            [['name', 'note'], ['Haus "Nord"', "Zeile 1\nZeile 2"]],
            CsvFacade::parseRows("name,note\n\"Haus \"\"Nord\"\"\",\"Zeile 1\nZeile 2\"\n", ','),
        );
    }

    public function test_toggl_key_stays_the_key_of_the_escaped_form(): void {
        $csv = "Email,Client,Project,Description,Start date,Start time,End date,End time,Duration\n"
            . "erika@example.test,Beispielkunde,\"Haus \"\"Nord\"\"\",\"Wartung \"\"Heizung\"\"\",2026-05-26,09:00:00,2026-05-26,10:30:00,01:30:00\n";

        $entries = (new TogglCsvParser)->parse($csv, 'UTC');

        $this->assertCount(1, $entries);
        $this->assertSame('Haus "Nord"', $entries[0]->projectName);
        $this->assertSame('Wartung "Heizung"', $entries[0]->description);
        [$start, $end] = $this->wallTimes('2026-05-26 09:00:00', '2026-05-26 10:30:00');
        $this->assertSame(
            $this->oldKey([$start, $end, 'Beispielkunde', 'Haus ""Nord""', 'Wartung ""Heizung""', 'erika@example.test']),
            $entries[0]->entryKey,
        );
        $this->assertSame(
            $this->oldKey([$start, $end, 'Beispielkunde', 'Haus ""Nord""', 'Wartung ""Heizung""']),
            $entries[0]->legacyEntryKey,
        );
    }

    public function test_toggl_reads_an_escaped_pair_before_the_delimiter(): void {
        $csv = "Client,Project,Description,Start date,Start time,Duration\n"
            . "Beispielkunde,Website,\"Artikel \"\"A\"\", rot\",2026-05-26,09:00:00,01:00:00\n";

        $entries = (new TogglCsvParser)->parse($csv, 'UTC');

        $this->assertCount(1, $entries);
        $this->assertSame('Artikel "A", rot', $entries[0]->description);
    }

    public function test_kimai_reads_an_escaped_pair_before_the_delimiter_and_keeps_the_key(): void {
        $csv = "Datum;Von;Bis;Kunde;Projekt;Tätigkeit;Beschreibung\n"
            . "2026-05-26;09:00;10:30;Beispielkunde;\"Website \"\"Neu\"\"\";Support;\"Artikel \"\"A\"\"; rot\"\n";

        $entries = (new KimaiCsvParser)->parse($csv, 'UTC');

        $this->assertCount(1, $entries);
        $this->assertSame('Website "Neu"', $entries[0]->projectName);
        $this->assertSame('Artikel "A"; rot', $entries[0]->description);
        [$start, $end] = $this->wallTimes('2026-05-26 09:00', '2026-05-26 10:30');
        $this->assertSame(
            $this->oldKey([$start, $end, 'Beispielkunde', 'Website ""Neu""', 'Support', 'Artikel ""A""; rot', '']),
            $entries[0]->entryKey,
        );
    }

    public function test_clockify_reads_an_escaped_pair_before_the_delimiter_and_keeps_the_key(): void {
        $csv = "Project,Client,Description,Task,Email,Start Date,Start Time,End Date,End Time\n"
            . "Website,Beispielkunde,\"Artikel \"\"A\"\", rot\",\"Review \"\"B\"\"\",max@example.test,2026-05-26,09:00:00,2026-05-26,10:00:00\n";

        $entries = (new ClockifyCsvParser)->parse($csv, 'UTC');

        $this->assertCount(1, $entries);
        $this->assertSame('Artikel "A", rot', $entries[0]->description);
        $this->assertSame('Review "B"', $entries[0]->activity);
        [$start, $end] = $this->wallTimes('2026-05-26 09:00:00', '2026-05-26 10:00:00');
        $this->assertSame(
            $this->oldKey([$start, $end, 'Beispielkunde', 'Website', 'Review ""B""', 'Artikel ""A"", rot', 'max@example.test']),
            $entries[0]->entryKey,
        );
    }

    public function test_old_fingerprint_with_doubled_quotes_is_recognised(): void {
        $csv = "Datum;Von;Bis;Projekt;Beschreibung\n2026-05-26;09:00;10:30;Website;\"Wartung \"\"Heizung\"\"\"\n";
        $entry = (new KimaiCsvParser)->parse($csv, 'UTC')[0];

        $old = RemoteTimeFingerprint::fromParts($entry->startedAt, $entry->endedAt, 'Wartung ""Heizung""', $entry->projectId, $entry->billable);

        $this->assertNotSame($old, RemoteTimeFingerprint::of($entry));
        $this->assertSame($old, RemoteTimeFingerprint::ofEscapedQuotes($entry));
        $this->assertSame(ImportedTimeEntry::SOURCE_CSV, $entry->source);
    }

    /**
     * Schlüssel, wie ihn die Parser bis MVP-2113 aus den unveränderten Feldwerten bildeten.
     *
     * @param  list<string>  $parts
     */
    private function oldKey(array $parts): string {
        return 'csv:' . CryptoHelper::hash(implode('|', $parts), HashAlgorithm::SHA1);
    }

    /** @return array{0: string, 1: string} */
    private function wallTimes(string $start, string $end): array {
        return [CarbonImmutable::parse($start)->toIso8601String(), CarbonImmutable::parse($end)->toIso8601String()];
    }
}
