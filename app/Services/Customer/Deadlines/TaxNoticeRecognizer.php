<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TaxNoticeRecognizer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\Deadlines;

use App\Enums\Classification\ClassificationDomain;
use App\Models\Communication\MailFiling;
use App\Models\Document\{Document, DocumentVersionText};
use App\Models\Platform\Organization;
use App\Services\Classification\ClassificationResolver;
use App\Support\Tz;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Vorschlag „Bescheid erfassen“ aus der Mail-Ablage (Feature 197, MVP-2070):
 * erkennt am Titel und am Anfang des schon extrahierten Texts der abgelegten
 * Anhänge einen Steuerbescheid mit Steuerart und Jahr. Liest nur, was die
 * Textextraktion im Hintergrund abgelegt hat — nichts im Mail-Abruf, keine
 * eigene Texterkennung. Erfasst wird nie von selbst.
 */
final class TaxNoticeRecognizer {
    /** Gelesene Zeichen je Anhang; Steuerart und Jahr stehen im Kopf des Bescheids. */
    private const int TEXT_LIMIT = 8000;

    /** Wie weit zurück ein erkanntes Jahr noch als Zeitraum gilt. */
    private const int MAX_YEARS_BACK = 10;

    /**
     * Steuerart im Text → Code der Produktgruppe (Branchenprofil Steuerberatung).
     *
     * @var array<string, string>
     */
    private const array TAXES = [
        'einkommensteuer' => 'einkommensteuer',
        'körperschaftsteuer' => 'koerperschaftsteuer',
        'koerperschaftsteuer' => 'koerperschaftsteuer',
        'gewerbesteuer' => 'gewerbesteuer',
        'umsatzsteuer' => 'umsatzsteuer',
        'lohnsteuer' => 'lohnsteuer',
    ];

    public function __construct(private readonly ClassificationResolver $classifications) {}

    /**
     * Vorschläge je Ablage mit Kunde und Anhängen.
     *
     * @param  iterable<MailFiling>  $filings
     * @return array<int, array{product_group_code: string, period_key: string|null, document_id: int}> Ablage-ID → Vorschlag
     */
    public function forFilings(Organization $organization, iterable $filings): array {
        $documentsByFiling = [];
        foreach ($filings as $filing) {
            if ((int) $filing->organization_id !== (int) $organization->id || $filing->customer_id === null) {
                continue;
            }
            $ids = array_values(array_filter(array_map('intval', (array) ($filing->document_ids ?? [])), static fn (int $id): bool => $id > 0));
            if ($ids !== []) {
                $documentsByFiling[(int) $filing->id] = $ids;
            }
        }
        if ($documentsByFiling === []) {
            return [];
        }

        $documents = Document::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', array_merge(...array_values($documentsByFiling)))
            ->where('confidential', false)
            ->whereNull('hr_category')
            ->get(['id', 'title', 'current_version_id'])
            ->keyBy('id');
        $texts = $this->texts($documents);
        $codes = $this->classifications->list((int) $organization->id, ClassificationDomain::ProductGroup)
            ->pluck('code')->map(static fn (mixed $code): string => (string) $code)->all();
        $thisYear = Tz::today($organization)->year;

        $out = [];
        foreach ($documentsByFiling as $filingId => $ids) {
            foreach ($ids as $id) {
                $document = $documents->get($id);
                if (! $document instanceof Document) {
                    continue;
                }
                $hint = $this->recognize($document->title . "\n" . ($texts[(int) $document->current_version_id] ?? ''), $codes, $thisYear);
                if ($hint !== null) {
                    $out[$filingId] = $hint + ['document_id' => (int) $document->id];

                    break;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<int, string>  $codes  Produktgruppen der Organisation
     * @return array{product_group_code: string, period_key: string|null}|null
     */
    public function recognize(string $text, array $codes, int $thisYear): ?array {
        $text = mb_strtolower($text);
        if (! str_contains($text, 'bescheid')) {
            return null;
        }
        $code = null;
        $first = PHP_INT_MAX;
        foreach (self::TAXES as $needle => $candidate) {
            $position = mb_strpos($text, $needle);
            if ($position !== false && $position < $first && in_array($candidate, $codes, true)) {
                [$first, $code] = [$position, $candidate];
            }
        }
        if ($code === null) {
            return null;
        }

        $year = null;
        if (preg_match('/(?:bescheid|veranlagungszeitraum|kalenderjahr)\D{0,40}?\b(20\d{2})\b/u', $text, $match) === 1) {
            $candidate = (int) $match[1];
            $year = $candidate <= $thisYear && $candidate >= $thisYear - self::MAX_YEARS_BACK ? (string) $candidate : null;
        }

        return ['product_group_code' => $code, 'period_key' => $year];
    }

    /**
     * Anfang des extrahierten Texts je Dokumentversion, in der Datenbank gekürzt.
     *
     * @param  Collection<int|string, Document>  $documents
     * @return array<int, string>
     */
    private function texts(Collection $documents): array {
        $versionIds = $documents->pluck('current_version_id')->filter()->map(static fn (mixed $id): int => (int) $id)->values()->all();
        if ($versionIds === []) {
            return [];
        }

        return DocumentVersionText::query()
            ->whereIn('document_version_id', $versionIds)
            ->whereNotNull('text')
            ->get(['document_version_id', DB::raw('SUBSTR(text, 1, ' . self::TEXT_LIMIT . ') AS head')])
            ->mapWithKeys(static fn (DocumentVersionText $row): array => [(int) $row->document_version_id => (string) $row->getAttribute('head')])
            ->all();
    }
}
