<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LeadIntakeLinkFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Sales;

use App\Models\Sales\{LeadIntake, LeadIntakeLink};
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\{Carbon, Str};

/**
 * Offener Link zu einer Aufnahmeakte; das Klartext-Token kennt der Test nicht
 * — wer es braucht, legt den Link über den Dienst an.
 *
 * @extends Factory<LeadIntakeLink>
 */
class LeadIntakeLinkFactory extends Factory {
    protected $model = LeadIntakeLink::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'lead_intake_id' => LeadIntake::factory(),
            'organization_id' => static fn (array $attributes): int => (int) LeadIntake::query()->withoutGlobalScopes()->whereKey($attributes['lead_intake_id'])->value('organization_id'),
            'token_hash' => (string) CryptoHelper::hash(Str::random(48)),
            'expires_at' => Carbon::now()->addDays(14),
        ];
    }
}
