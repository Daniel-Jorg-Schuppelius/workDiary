<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeSourceFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Knowledge;

use App\Models\Knowledge\KnowledgeSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fachquelle des Wissens-Radars mit erfundenem Herausgeber und Feed.
 *
 * @extends Factory<KnowledgeSource>
 */
class KnowledgeSourceFactory extends Factory {
    protected $model = KnowledgeSource::class;

    public function definition(): array {
        $slug = fake()->unique()->lexify('quelle-????');

        return [
            'publisher' => 'Fachverlag ' . ucfirst($slug),
            'feed_url' => 'https://' . $slug . '.example.test/feed',
            'keywords' => [],
            'is_active' => true,
            'failure_count' => 0,
        ];
    }

    public function inactive(): self {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
