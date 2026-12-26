<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PartyNoticeFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Customer;

use App\Enums\Customer\PartyNoticeLevel;
use App\Models\Customer\{Customer, PartyNotice};
use App\Models\Platform\Organization;
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * Info-Hinweis ohne Ablauf an einem erfundenen Kunden.
 *
 * @extends Factory<PartyNotice>
 */
class PartyNoticeFactory extends Factory {
    protected $model = PartyNotice::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'organization_id' => Organization::factory(),
            'party_type' => MorphMap::alias(Customer::class),
            'party_id' => static fn (array $attributes) => Customer::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'level' => PartyNoticeLevel::Info,
            'body' => 'Bitte nur schriftlich kontaktieren.',
            'valid_until' => null,
            'version' => 1,
        ];
    }

    public function forParty(Model $party): static {
        return $this->state([
            'organization_id' => $party->getAttribute('organization_id'),
            'party_type' => $party->getMorphClass(),
            'party_id' => $party->getKey(),
        ]);
    }

    public function stop(): static {
        return $this->state(['level' => PartyNoticeLevel::Stop, 'body' => 'Keine Arbeiten vor Ausgleich der offenen Rechnung.']);
    }
}
