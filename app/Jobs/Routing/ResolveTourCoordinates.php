<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ResolveTourCoordinates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs\Routing;

use App\Jobs\Concerns\ResolvesCoordinates;
use App\Jobs\Contracts\ModuleJob;
use App\Models\Diary\Tour;
use App\Models\Platform\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Support\OrganizationContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\{ShouldBeUniqueUntilProcessing, ShouldQueue};
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\DB;

/** Ergänzt die Koordinaten von Start und Ziel einer Tour, die ohne sie gespeichert wurden. */
final class ResolveTourCoordinates implements ModuleJob, ShouldBeUniqueUntilProcessing, ShouldQueue {
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use ResolvesCoordinates;
    use SerializesModels;

    private const array ANCHORS = ['start', 'end'];

    public function __construct(public readonly int $tourId) {}

    public static function queueIfMissing(Tour $tour): void {
        if (self::queueAvailable() && self::missing($tour) !== []) {
            self::dispatch((int) $tour->id)->afterCommit();
        }
    }

    public function uniqueId(): string {
        return (string) $this->tourId;
    }

    public function organizationId(): ?int {
        $id = Tour::query()->withoutGlobalScopes()->whereKey($this->tourId)->value('organization_id');

        return $id !== null ? (int) $id : null;
    }

    public function handle(): void {
        $tour = $this->tour();
        $organization = $tour !== null ? Organization::query()->find($tour->organization_id) : null;
        if ($tour === null || ! $organization instanceof Organization) {
            return;
        }
        foreach (self::missing($tour) as $anchor => $address) {
            // Die Dienst-Adresse ist eine Einstellung der Organisation.
            $result = OrganizationContext::run($organization, fn () => $this->locate($address));
            if ($result === null) {
                if ($this->job?->isReleased()) {
                    return;
                }

                continue;
            }
            DB::transaction(function () use ($anchor, $address, $result): void {
                $tour = $this->tour(lock: true);
                if ($tour === null || (self::missing($tour)[$anchor] ?? null) !== $address) {
                    return;
                }
                $tour->timestamps = false;
                $tour->forceFill([$anchor . '_lat' => $result->lat, $anchor . '_lng' => $result->lng])->saveQuietly();
            });
        }
    }

    private function tour(bool $lock = false): ?Tour {
        return Tour::query()->withoutGlobalScope(OrganizationScope::class)
            ->when($lock, static fn ($query) => $query->lockForUpdate())
            ->find($this->tourId);
    }

    /** @return array<string, string> Anker ohne Koordinaten => Adresse */
    private static function missing(Tour $tour): array {
        $missing = [];
        foreach (self::ANCHORS as $anchor) {
            $address = trim((string) $tour->getAttribute($anchor . '_address'));
            if ($address !== '' && ($tour->getAttribute($anchor . '_lat') === null || $tour->getAttribute($anchor . '_lng') === null)) {
                $missing[$anchor] = $address;
            }
        }

        return $missing;
    }
}
