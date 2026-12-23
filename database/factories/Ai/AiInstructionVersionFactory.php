<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionVersionFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Ai;

use App\Enums\Ai\AiInstructionStatus;
use App\Models\Ai\{AiInstruction, AiInstructionVersion};
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<AiInstructionVersion>
 */
class AiInstructionVersionFactory extends Factory {
    protected $model = AiInstructionVersion::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'ai_instruction_id' => AiInstruction::factory(),
            'organization_id' => static fn (array $attributes): int => (int) AiInstruction::query()->withoutGlobalScopes()->whereKey($attributes['ai_instruction_id'])->value('organization_id'),
            'version_no' => 1,
            'body' => 'Fristen und Beträge zuerst, dann der Rest in Stichpunkten.',
            'status' => AiInstructionStatus::Draft,
        ];
    }

    /** Freigegeben; die freigebende Person muss eine andere sein als die verfassende. */
    public function approved(?int $approverId = null): static {
        return $this->state(fn (): array => [
            'status' => AiInstructionStatus::Approved,
            'approved_by' => $approverId,
            'approved_at' => Carbon::now(),
        ]);
    }

    public function withdrawn(): static {
        return $this->state(fn (): array => [
            'status' => AiInstructionStatus::Withdrawn,
            'withdrawn_at' => Carbon::now(),
        ]);
    }
}
