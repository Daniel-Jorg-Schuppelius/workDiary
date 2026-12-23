<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQuestionFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\WorkQueue;

use App\Enums\WorkQueue\WorkQuestionStatus;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Models\WorkQueue\WorkQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Offene Frage an einem Auftrag; Personen und Text erfunden.
 *
 * @extends Factory<WorkQuestion>
 */
class WorkQuestionFactory extends Factory {
    protected $model = WorkQuestion::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'organization_id' => Organization::factory(),
            'subject_type' => (new DiaryEntry)->getMorphClass(),
            'subject_id' => DiaryEntry::factory(),
            'addressee_user_id' => User::factory(),
            'question' => 'Sind die Unterlagen vollständig?',
            'status' => WorkQuestionStatus::Open,
            'created_by' => User::factory(),
        ];
    }

    public function on(DiaryEntry $entry): static {
        return $this->state(fn (): array => [
            'organization_id' => $entry->organization_id,
            'subject_type' => $entry->getMorphClass(),
            'subject_id' => $entry->id,
        ]);
    }
}
