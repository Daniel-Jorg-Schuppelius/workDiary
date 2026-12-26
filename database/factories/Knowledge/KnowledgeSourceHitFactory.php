<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeSourceHitFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceHitStatus;
use App\Models\Knowledge\KnowledgeSourceHit;
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Offener Radar-Treffer; Quelle und Seite setzt der Test.
 *
 * @extends Factory<KnowledgeSourceHit>
 */
class KnowledgeSourceHitFactory extends Factory {
    protected $model = KnowledgeSourceHit::class;

    public function definition(): array {
        $key = fake()->unique()->uuid();

        return [
            'item_hash' => (string) CryptoHelper::hash($key),
            'title' => fake()->sentence(6),
            'url' => 'https://fachquelle.example.test/beitrag/' . $key,
            'publisher' => 'Fachquelle',
            'summary' => fake()->sentence(12),
            'matched_keywords' => [],
            'published_at' => now()->subDay(),
            'status' => KnowledgeSourceHitStatus::Open,
        ];
    }
}
