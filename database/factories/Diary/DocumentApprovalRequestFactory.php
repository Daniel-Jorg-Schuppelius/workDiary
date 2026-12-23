<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentApprovalRequestFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Diary;

use App\Enums\Diary\{DocumentApprovalChannel, DocumentApprovalStatus};
use App\Models\Diary\{DiaryEntry, DocumentApprovalRequest};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Offene Portal-Vorlage ohne Datei; Tests mit Datei legen die Vorlage über
 * den Dienst an, damit Fassung und Prüfsumme stimmen.
 *
 * @extends Factory<DocumentApprovalRequest>
 */
class DocumentApprovalRequestFactory extends Factory {
    protected $model = DocumentApprovalRequest::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'diary_entry_id' => DiaryEntry::factory(),
            'organization_id' => static fn (array $attributes) => (int) DiaryEntry::query()->withoutGlobalScopes()->whereKey($attributes['diary_entry_id'])->value('organization_id'),
            'customer_id' => static fn (array $attributes) => DiaryEntry::query()->withoutGlobalScopes()->whereKey($attributes['diary_entry_id'])->value('customer_id'),
            'version_no' => 1,
            'file_name' => 'Entwurf.pdf',
            'sha256' => hash('sha256', 'Entwurf'),
            'channel' => DocumentApprovalChannel::Portal,
            'status' => DocumentApprovalStatus::Open,
        ];
    }
}
