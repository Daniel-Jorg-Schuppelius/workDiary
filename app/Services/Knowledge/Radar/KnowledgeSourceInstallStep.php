<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeSourceInstallStep.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Knowledge\Radar;

use App\Models\Knowledge\KnowledgeSource;
use App\Models\Platform\{Organization, User};
use App\Services\Classification\Contracts\{ProfileInstallStep, ProfileUninstallStep};
use App\Support\{BranchProfileFiles, UrlSafety};
use CommonToolkit\Helper\Data\StringHelper;

/**
 * Branchenprofil-Schlüssel `knowledge_sources` (Feature 191, MVP-2078):
 * Fachquellen des Wissens-Radars mit `key`, `publisher`, `feed_url` und
 * optionalen `keywords`. Sie kommen abgeschaltet an — ob workDiary nach außen
 * abruft, entscheidet die Organisation. Ergänzt nur fehlende Schlüssel bzw.
 * Adressen; eigene und geänderte Quellen bleiben.
 */
final class KnowledgeSourceInstallStep implements ProfileInstallStep, ProfileUninstallStep {
    public const string KEY = 'knowledge_sources';

    public function key(): string {
        return self::KEY;
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @return array{created: int, skipped: int}
     */
    public function install(Organization $organization, array $rows, ?User $actor): array {
        $created = 0;
        $skipped = 0;
        $existing = KnowledgeSource::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->get(['profile_key', 'feed_url']);
        $keys = $existing->pluck('profile_key')->filter()->flip()->all();
        $urls = $existing->pluck('feed_url')->flip()->all();

        foreach ($rows as $row) {
            $key = is_array($row) && is_string($row['key'] ?? null) ? mb_substr(trim($row['key']), 0, 64) : '';
            $url = is_array($row) && is_string($row['feed_url'] ?? null) ? trim($row['feed_url']) : '';
            $publisher = is_array($row) && is_string($row['publisher'] ?? null) ? StringHelper::normalizeWhitespace($row['publisher']) : '';
            if ($key === '' || $publisher === '' || ! UrlSafety::isAcceptableExternalHttpUrl($url) || isset($keys[$key]) || isset($urls[$url])) {
                $skipped++;

                continue;
            }
            $keywords = array_values(array_filter(
                array_map(static fn (mixed $word): string => is_string($word) ? StringHelper::normalizeWhitespace($word) : '', (array) ($row['keywords'] ?? [])),
                static fn (string $word): bool => $word !== '',
            ));
            KnowledgeSource::query()->create([
                'organization_id' => $organization->id,
                'publisher' => mb_substr($publisher, 0, 160),
                'feed_url' => $url,
                'keywords' => $keywords === [] ? null : array_slice($keywords, 0, KnowledgeSource::MAX_KEYWORDS),
                'is_active' => false,
                'profile_key' => $key,
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]);
            $keys[$key] = true;
            $urls[$url] = true;
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Entfernt nur unberührte Vorschläge: abgeschaltet, Adresse wie im Profil,
     * ohne Treffer und von keinem verbleibenden Profil genannt.
     *
     * @param  array<mixed>  $rows
     * @param  list<string>  $remainingProfileCodes
     * @return array{removed: int, kept: int}
     */
    public function uninstall(Organization $organization, array $rows, array $remainingProfileCodes): array {
        $stillDeclared = [];
        foreach ($remainingProfileCodes as $profileCode) {
            foreach ((array) (BranchProfileFiles::profile($profileCode)[self::KEY] ?? []) as $row) {
                if (is_array($row) && is_string($row['key'] ?? null)) {
                    $stillDeclared[trim($row['key'])] = true;
                }
            }
        }
        $removed = 0;
        $kept = 0;
        foreach ($rows as $row) {
            $key = is_array($row) && is_string($row['key'] ?? null) ? trim($row['key']) : '';
            if ($key === '' || isset($stillDeclared[$key])) {
                continue;
            }
            $source = KnowledgeSource::query()->withoutGlobalScopes()
                ->where('organization_id', $organization->id)
                ->where('profile_key', $key)
                ->first();
            if (! $source instanceof KnowledgeSource) {
                continue;
            }
            if ($source->is_active || $source->feed_url !== trim((string) ($row['feed_url'] ?? '')) || $source->hits()->exists()) {
                $kept++;

                continue;
            }
            $source->delete();
            $removed++;
        }

        return ['removed' => $removed, 'kept' => $kept];
    }
}
