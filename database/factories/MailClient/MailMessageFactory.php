<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\MailClient;

use App\Models\MailClient\{MailFolder, MailMessage};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Nachricht im Zwischenspeicher; Adressen erfunden.
 *
 * @extends Factory<MailMessage>
 */
class MailMessageFactory extends Factory {
    protected $model = MailMessage::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        $remote = (string) fake()->unique()->numberBetween(1, 9999999);

        return [
            'mail_folder_id' => MailFolder::factory(),
            'mail_account_id' => static fn (array $a) => MailFolder::query()->withoutGlobalScopes()->findOrFail($a['mail_folder_id'])->mail_account_id,
            'organization_id' => static fn (array $a) => MailFolder::query()->withoutGlobalScopes()->findOrFail($a['mail_folder_id'])->organization_id,
            'remote_id' => $remote,
            'stable_key' => hash('sha256', '<' . $remote . '@example.test>'),
            'internet_message_id' => '<' . $remote . '@example.test>',
            'thread_key' => hash('sha256', '<' . $remote . '@example.test>'),
            'subject' => 'Anfrage ' . $remote,
            'from_address' => 'absender@example.test',
            'from_name' => 'Erika Beispiel',
            'to_addresses' => [['address' => 'empfang@example.test', 'name' => null]],
            'received_at' => now()->subHour(),
            'snippet' => 'Guten Tag, anbei die Unterlagen.',
            'is_read' => false,
            'is_flagged' => false,
            'has_attachments' => false,
            'size_bytes' => 2048,
        ];
    }
}
