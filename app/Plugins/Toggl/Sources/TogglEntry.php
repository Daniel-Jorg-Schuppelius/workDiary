<?php
/*
 * Created on   : Wed May 27 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TogglEntry.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Plugins\Toggl\Sources;

use App\Plugins\Toggl\Api\{TogglApiClient, TogglFocusApiClient};
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\HashAlgorithm;
use CommonToolkit\Helper\Data\CryptoHelper;

/**
 * Normalisierte Repräsentation eines einzelnen Toggl-Zeiteintrags, unabhängig
 * von der Quelle (API oder CSV-Export). {@see TogglApiClient},
 * {@see TogglFocusApiClient} und {@see TogglCsvParser} mappen ihre Rohdaten auf dieses DTO; der
 * {@see \App\Plugins\Toggl\Services\TogglImportService} verarbeitet ausschließlich diese Struktur.
 */
final class TogglEntry {
    public const string SOURCE_API = 'api';

    public const string SOURCE_CSV = 'csv';

    public function __construct(
        /** Quelle: {@see self::SOURCE_API} | {@see self::SOURCE_CSV}. */
        public readonly string $source,
        /** Stabiler Idempotenz-Schlüssel ("toggl:<id>" Track, "focus:<id>" neues Toggl, "csv:<hash>"). */
        public readonly string $entryKey,
        /** Toggl-Client-Name (→ Kunde). Leer/null = ohne Client. */
        public readonly ?string $clientName,
        /** Toggl-Projekt-Name (→ Projekt). Leer/null = ohne Projekt. */
        public readonly ?string $projectName,
        public readonly ?string $description,
        public readonly CarbonImmutable $startedAt,
        public readonly CarbonImmutable $endedAt,
        public readonly bool $billable = false,
        /** Toggl-User-E-Mail (informativ, für die Inbox-Anzeige). */
        public readonly ?string $userEmail = null,
        /**
         * Toggl-Tag-Namen. Bewusst NICHT Teil von {@see self::csvKey()} —
         * ein Re-Export mit nachgepflegten Tags darf keine Duplikate erzeugen.
         *
         * @var list<string>
         */
        public readonly array $tags = [],
        /** Stabile Toggl-Client-ID (nur API; CSV liefert keine) → bevorzugter Kunden-Schlüssel. */
        public readonly ?int $clientId = null,
        /** Stabile Toggl-Projekt-ID (nur API; CSV liefert keine) → bevorzugter Projekt-Schlüssel. */
        public readonly ?int $projectId = null,
        /** Toggl-Workspace-ID (nur API) — trennt Inbox-Gruppen je Workspace. */
        public readonly ?int $workspaceId = null,
        /**
         * Alt-Schlüssel (CSV-Hash OHNE E-Mail, vor MVP-509): Bestandsimporte
         * tragen ihre Referenz noch unter diesem Schlüssel — die Dedupe prüft
         * ihn mit und migriert auf {@see $entryKey}, sonst entstünden beim
         * Re-Import Duplikate.
         */
        public readonly ?string $legacyEntryKey = null,
    ) {}

    /** Verbindungsdauer in Minuten (mind. 1, falls > 0 Sekunden). */
    public function minutes(): int {
        $seconds = (int) $this->startedAt->diffInSeconds($this->endedAt, absolute: true);

        return $seconds <= 0 ? 0 : max(1, (int) round($seconds / 60));
    }

    /**
     * Baut den Idempotenz-Schlüssel für einen CSV-Eintrag (keine Toggl-ID
     * vorhanden). Die E-Mail fließt mit ein (MVP-509), damit zwei Mitarbeiter
     * mit identischer Zeit/Projekt/Beschreibung nicht zu EINEM Eintrag
     * kollabieren. Gehasht wird die escapte Form der dekodierten Werte
     * (`"` → `""`), wie sie der CSV-Leser bis MVP-2113 lieferte — sonst
     * entstünden beim erneuten Import Dubletten.
     */
    public static function csvKey(string $start, string $end, ?string $client, ?string $project, ?string $description, ?string $email): string {
        return 'csv:' . CryptoHelper::hash(str_replace('"', '""', implode('|', [$start, $end, (string) $client, (string) $project, (string) $description, (string) $email])), HashAlgorithm::SHA1);
    }

    /** Alt-Schlüssel ohne E-Mail (Importe vor MVP-509) — nur für die Dedupe-Migration; escapt wie {@see csvKey()}. */
    public static function legacyCsvKey(string $start, string $end, ?string $client, ?string $project, ?string $description): string {
        return 'csv:' . CryptoHelper::hash(str_replace('"', '""', implode('|', [$start, $end, (string) $client, (string) $project, (string) $description])), HashAlgorithm::SHA1);
    }
}
