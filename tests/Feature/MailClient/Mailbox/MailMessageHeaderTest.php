<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageHeaderTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Mailbox;

use App\Enums\User\UserRole;
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Models\Platform\{Organization, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Kopfansicht einer Nachricht (MVP-2038): Von, An, Cc, Datum, Betreff und
 * Vorschau nur mit Mitgliedschaft; sonst wie eine unbekannte Nachricht (404).
 */
final class MailMessageHeaderTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
    }

    /** @param  array<string, mixed>  $attributes */
    private function messageOf(User $owner, array $attributes = []): MailMessage {
        $account = MailAccount::factory()->personalOf($owner)->create(['name' => 'Annas Postfach']);
        $folder = MailFolder::factory()->create(['mail_account_id' => $account->id]);

        return MailMessage::factory()->create($attributes + [
            'mail_folder_id' => $folder->id,
            'subject' => 'Abnahme Bauabschnitt 2',
            'from_address' => 'bauleitung@example.test',
            'from_name' => 'Erika Beispiel',
            'to_addresses' => [['address' => 'anna@example.test', 'name' => 'Anna Muster']],
            'cc_addresses' => [['address' => 'projekt@example.test', 'name' => null]],
            'snippet' => 'Guten Tag, anbei das Protokoll der Abnahme.',
            'received_at' => '2026-12-16 09:00:00',
        ]);
    }

    public function test_member_sees_the_header_and_preview(): void {
        $anna = $this->orgUser();
        $message = $this->messageOf($anna);

        $this->actingAs($anna)->get(route('mailclient.messages.show', $message))
            ->assertOk()
            ->assertSee('Abnahme Bauabschnitt 2')
            ->assertSee('Erika Beispiel &lt;bauleitung@example.test&gt;', false)
            ->assertSee('Anna Muster &lt;anna@example.test&gt;', false)
            ->assertSee('projekt@example.test')
            // 09:00 UTC ist 10:00 Uhr in Berlin.
            ->assertSee('16.12.2026 10:00')
            ->assertSee('Guten Tag, anbei das Protokoll der Abnahme.')
            ->assertSee('Annas Postfach')
            ->assertSee(__('mailclient.message.back'));
    }

    public function test_foreign_messages_answer_not_found(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $message = $this->messageOf($anna);

        $this->actingAs($ben)->get(route('mailclient.messages.show', $message))->assertNotFound();
        $this->actingAs($this->orgAdmin())->get(route('mailclient.messages.show', $message))->assertNotFound();

        $stranger = User::factory()->user()->create(['organization_id' => Organization::factory()->create()->id]);
        $this->actingAs($stranger)->get(route('mailclient.messages.show', $message))->assertNotFound();
    }

    public function test_remotely_deleted_message_is_gone_and_module_right_is_required(): void {
        $anna = $this->orgUser();
        $deleted = $this->messageOf($anna, ['remote_deleted_at' => now()]);
        $this->actingAs($anna)->get(route('mailclient.messages.show', $deleted))->assertNotFound();

        $support = $this->userWithRole(UserRole::Support->value);
        $own = $this->messageOf($support);
        $this->actingAs($support)->get(route('mailclient.messages.show', $own))->assertForbidden();
    }
}
