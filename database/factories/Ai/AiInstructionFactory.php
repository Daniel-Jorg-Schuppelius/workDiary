<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Ai;

use App\Enums\Ai\AiInstructionCapability;
use App\Models\Ai\AiInstruction;
use App\Models\Platform\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiInstruction>
 */
class AiInstructionFactory extends Factory {
    protected $model = AiInstruction::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'organization_id' => Organization::factory(),
            'capability' => AiInstructionCapability::Summary,
            'purpose' => 'Kurz und mit Fristen zuerst',
            'is_default' => false,
        ];
    }

    public function capability(AiInstructionCapability $capability): static {
        return $this->state(fn (): array => ['capability' => $capability]);
    }

    public function asDefault(): static {
        return $this->state(fn (): array => ['is_default' => true]);
    }
}
