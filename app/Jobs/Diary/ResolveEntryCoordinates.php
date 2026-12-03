<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ResolveEntryCoordinates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs\Diary;

use App\Jobs\Concerns\ResolvesCoordinates;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Support\OrganizationContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\{ShouldBeUniqueUntilProcessing, ShouldQueue};
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\DB;

/** Ergänzt die Koordinaten des Einsatzorts, wenn der Auftrag ohne sie gespeichert wurde. */
final class ResolveEntryCoordinates implements ShouldBeUniqueUntilProcessing, ShouldQueue {
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use ResolvesCoordinates;
    use SerializesModels;

    public function __construct(public readonly int $entryId) {}

    public static function queueIfMissing(DiaryEntry $entry): void {
        if (self::queueAvailable() && ! $entry->hasCoordinates() && self::address($entry) !== '') {
            self::dispatch((int) $entry->id)->afterCommit();
        }
    }

    public function uniqueId(): string {
        return (string) $this->entryId;
    }

    public function handle(): void {
        $entry = $this->entry();
        $organization = $entry !== null ? Organization::query()->find($entry->organization_id) : null;
        if ($entry === null || ! $organization instanceof Organization || $entry->hasCoordinates()) {
            return;
        }
        $address = self::address($entry);
        // Die Dienst-Adresse ist eine Einstellung der Organisation.
        $result = $address !== '' ? OrganizationContext::run($organization, fn () => $this->locate($address)) : null;
        if ($result === null) {
            return;
        }

        DB::transaction(function () use ($address, $result): void {
            $entry = $this->entry(lock: true);
            // Während des Abrufs geändert: der neue Stand hat seinen eigenen Auftrag in der Warteschlange.
            if ($entry === null || $entry->hasCoordinates() || self::address($entry) !== $address) {
                return;
            }
            $entry->timestamps = false;
            $entry->forceFill(['address_lat' => $result->lat, 'address_lng' => $result->lng])->saveQuietly();
        });
    }

    private function entry(bool $lock = false): ?DiaryEntry {
        return DiaryEntry::query()->withoutGlobalScope(OrganizationScope::class)
            ->when($lock, static fn ($query) => $query->lockForUpdate())
            ->find($this->entryId);
    }

    /** Dieselbe Reihenfolge wie im Formular (app.js), damit der Zwischenspeicher trifft. */
    private static function address(DiaryEntry $entry): string {
        // Ort oder Straße muss dastehen: PLZ oder Land allein träfen irgendeinen Punkt.
        if (trim($entry->address_line . $entry->address_city) === '') {
            return '';
        }

        return implode(', ', array_filter(array_map(
            static fn (?string $part): string => trim((string) $part),
            [$entry->address_line, $entry->address_zip, $entry->address_city, $entry->address_country],
        ), static fn (string $part): bool => $part !== ''));
    }
}
