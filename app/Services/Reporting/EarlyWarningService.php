<?php
/*
 * Created on   : Fri Sep 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EarlyWarningService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Reporting;

use App\Models\Platform\{Organization, User};
use App\Services\Licensing\ModuleExtensions;
use App\Services\Reporting\Contracts\EarlyWarningSource;
use App\Services\Reporting\Dto\EarlyWarning;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\{Cache, Log};
use Throwable;

/**
 * Sammelt die Frühwarnungen aller Module einer Organisation (MVP-889). Eine
 * fehlerhafte Quelle fällt einzeln aus, statt die übrigen zu verdecken.
 */
final class EarlyWarningService {
    public function __construct(private readonly ModuleExtensions $extensions) {}

    /**
     * Mit Betrachter nur die Quellen, deren Leserecht er trägt; ohne (Fristenscan) alle.
     *
     * @return list<EarlyWarning>
     */
    public function collect(Organization $organization, ?User $viewer = null): array {
        return OrganizationContext::run($organization, function () use ($organization, $viewer): array {
            $all = [];
            foreach ($this->extensions->activeFor(EarlyWarningSource::class, $organization) as $class) {
                try {
                    /** @var EarlyWarningSource $source */
                    $source = app($class);
                    if ($viewer !== null && ! self::sees($viewer, $source->requiredAbility())) {
                        continue;
                    }
                    $ability = $source->requiredAbility();
                    array_push($all, ...array_map(static fn (EarlyWarning $w): EarlyWarning => $w->withAbility($ability), $source->warnings($organization)));
                } catch (Throwable $e) {
                    Log::warning('early warning source failed', ['source' => $class, 'organization_id' => $organization->id, 'error' => $e->getMessage()]);
                }
            }

            return $all;
        });
    }

    /**
     * Für die Dashboard-Kachel: eine Stunde je Organisation zwischengespeichert, je Betrachter nach Leserecht gefiltert.
     *
     * @return list<array{kind: string, title: string, detail: string, recommendation: string, url: ?string, params: array<string, scalar>}>
     */
    public function cached(Organization $organization, User $viewer): array {
        $key = 'early-warnings:2:' . $organization->id;
        $rows = Cache::get($key);
        if (! is_array($rows)) {
            $rows = OrganizationContext::run($organization, function () use ($organization): array {
                $rows = [];
                foreach ($this->extensions->activeFor(EarlyWarningSource::class, $organization) as $class) {
                    try {
                        /** @var EarlyWarningSource $source */
                        $source = app($class);
                        foreach ($source->warnings($organization) as $w) {
                            $rows[] = ['ability' => $source->requiredAbility(), 'kind' => $w->kind, 'title' => $w->title, 'detail' => $w->detail, 'recommendation' => $w->recommendation, 'url' => $w->url, 'params' => $w->params];
                        }
                    } catch (Throwable $e) {
                        Log::warning('early warning source failed', ['source' => $class, 'organization_id' => $organization->id, 'error' => $e->getMessage()]);
                    }
                }

                return $rows;
            });
            Cache::put($key, $rows, 3600);
        }

        $visible = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! self::sees($viewer, is_string($row['ability'] ?? null) ? $row['ability'] : null)) {
                continue;
            }
            unset($row['ability']);
            $visible[] = $row;
        }

        /** @var list<array{kind: string, title: string, detail: string, recommendation: string, url: ?string, params: array<string, scalar>}> $visible */
        return $visible;
    }

    private static function sees(User $viewer, ?string $ability): bool {
        return $ability === null || $viewer->isAdmin() || $viewer->can($ability);
    }
}
