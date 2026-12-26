<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderDocumentRequestFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Diary;

use App\Enums\Diary\DocumentRequestStatus;
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erwartete, noch nicht angeforderte Unterlage an einem Auftrag. Die Ampel
 * des Auftrags führt nur der Dienst nach; Tests rufen ihn danach auf.
 *
 * @extends Factory<OrderDocumentRequest>
 */
class OrderDocumentRequestFactory extends Factory {
    protected $model = OrderDocumentRequest::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'diary_entry_id' => DiaryEntry::factory(),
            'organization_id' => static fn (array $attributes) => (int) DiaryEntry::query()->withoutGlobalScopes()->whereKey($attributes['diary_entry_id'])->value('organization_id'),
            'title' => $this->faker->randomElement(['Kontoauszüge Dezember', 'Belege Kasse', 'Aufmaß', 'Zugangsdaten']),
            'note' => null,
            'is_important' => false,
            'status' => DocumentRequestStatus::Expected,
            'sort_order' => 0,
            'reminder_count' => 0,
            'is_park_trigger' => false,
        ];
    }

    public function requested(): static {
        return $this->state(['status' => DocumentRequestStatus::Requested, 'requested_at' => now()]);
    }

    public function important(): static {
        return $this->state(['is_important' => true]);
    }
}
