<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCategoryTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Organize;

use App\Enums\MailClient\MailCategoryKind;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailCategory, MailFolder, MailMessage};
use App\Models\Platform\{Organization, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeMailProvider;
use Tests\TestCase;

/**
 * MVP-2088, lokale Kategorien: je Postfach, sichtbar mit Lesen, änderbar mit
 * Bearbeiten; Filter der Liste und Entzug der Mitgliedschaft.
 */
final class MailCategoryTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const array DECEMBER = ['from' => '2026-12-01', 'to' => '2026-12-31'];

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        FakeMailProvider::register();
    }

    /** @return array{0: MailAccount, 1: MailFolder} */
    private function shared(User $creator, string $name = 'Team Vertrieb'): array {
        $account = MailAccount::factory()->sharedBy($creator)->create(['name' => $name, 'last_synced_at' => now()]);

        return [$account, MailFolder::factory()->create(['mail_account_id' => $account->id])];
    }

    /** @param  array<string, mixed>  $attributes */
    private function message(MailFolder $folder, array $attributes = []): MailMessage {
        return MailMessage::factory()->create($attributes + ['mail_folder_id' => $folder->id, 'received_at' => now()->subHour(), 'is_read' => true]);
    }

    /** @param  array<string, bool>  $rights */
    private function member(MailAccount $account, User $user, array $rights): MailAccountMember {
        return MailAccountMember::create(['mail_account_id' => $account->id, 'user_id' => $user->id] + $rights);
    }

    /**
     * @param  TestResponse<\Illuminate\Http\Response>  $response
     * @return list<string>
     */
    private function subjects(TestResponse $response): array {
        $messages = $response->viewData('messages');
        $this->assertInstanceOf(LengthAwarePaginator::class, $messages);

        return array_values(array_map(static fn (MailMessage $m): string => (string) $m->subject, $messages->items()));
    }

    public function test_categories_belong_to_one_mailbox_and_need_the_edit_right(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        $clara = $this->orgUser();
        [$account] = $this->shared($anna);
        $this->actingAs($anna);
        $this->member($account, $ben, ['can_read' => true]);

        $this->actingAs($anna)->post(route('mailclient.accounts.categories.store', $account), ['name' => 'Rückruf', 'color' => '#FCA5A5'])
            ->assertRedirect(route('mailclient.accounts.categories.index', $account))
            ->assertSessionHasNoErrors();
        $category = MailCategory::query()->sole();
        $this->assertSame(MailCategoryKind::Local, $category->kind);
        $this->assertSame('#fca5a5', $category->color);
        $this->assertSame((int) $account->organization_id, (int) $category->organization_id);

        // Gleicher Name ohne Rücksicht auf Groß-/Kleinschreibung: abgelehnt.
        $this->actingAs($anna)->post(route('mailclient.accounts.categories.store', $account), ['name' => 'rückruf'])
            ->assertSessionHasErrors(['name' => __('mailclient_organize.error.duplicate')]);
        $this->assertSame(1, MailCategory::query()->count());

        // Ein zweites Postfach hat eigene Kategorien; derselbe Name ist dort frei.
        [$other] = $this->shared($anna, 'Team Einkauf');
        $this->actingAs($anna)->post(route('mailclient.accounts.categories.store', $other), ['name' => 'Rückruf'])->assertSessionHasNoErrors();
        $this->assertSame(2, MailCategory::query()->count());

        // Nur lesen: sehen ja, ändern nein.
        $this->actingAs($ben)->get(route('mailclient.accounts.categories.index', $account))->assertOk()->assertSee('Rückruf');
        $this->actingAs($ben)->get(route('mailclient.accounts.categories.create', $account))->assertForbidden();
        $this->actingAs($ben)->post(route('mailclient.accounts.categories.store', $account), ['name' => 'Ben'])->assertForbidden();
        $this->actingAs($ben)->put(route('mailclient.categories.update', $category), ['name' => 'Ben'])->assertForbidden();
        $this->actingAs($ben)->delete(route('mailclient.categories.destroy', $category))->assertForbidden();

        // Ohne Mitgliedschaft (auch als Admin) und aus anderer Organisation: nicht gefunden.
        $this->actingAs($clara)->get(route('mailclient.accounts.categories.index', $account))->assertNotFound();
        $this->actingAs($this->orgAdmin())->get(route('mailclient.categories.edit', $category))->assertNotFound();
        $stranger = User::factory()->user()->create(['organization_id' => Organization::factory()->create()->id]);
        $this->actingAs($stranger)->get(route('mailclient.categories.edit', $category))->assertNotFound();

        $this->actingAs($anna)->put(route('mailclient.categories.update', $category), ['name' => 'Rückruf heute', 'color' => '#86efac'])->assertSessionHasNoErrors();
        $this->assertSame('Rückruf heute', $category->fresh()?->name);
        $this->actingAs($anna)->delete(route('mailclient.categories.destroy', $category))->assertSessionHas('success');
        $this->assertNull($category->fresh());
    }

    public function test_assigned_categories_filter_the_list_and_show_on_the_message(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        [$account, $inbox] = $this->shared($anna);
        [$other] = $this->shared($anna, 'Team Einkauf');
        $this->actingAs($anna);
        $this->member($account, $ben, ['can_read' => true]);
        $urgent = MailCategory::factory()->create(['mail_account_id' => $account->id, 'name' => 'Eilt']);
        $foreign = MailCategory::factory()->create(['mail_account_id' => $other->id, 'name' => 'Fremde Kategorie']);
        $tagged = $this->message($inbox, ['subject' => 'Rückfrage Lieferung']);
        $this->message($inbox, ['subject' => 'Newsletter']);

        $this->actingAs($anna)->get(route('mailclient.messages.categories.edit', $tagged))->assertOk()->assertSee('Eilt')->assertDontSee('Fremde Kategorie');
        // Eine Kategorie eines anderen Postfachs fällt still weg.
        $this->actingAs($anna)->post(route('mailclient.messages.categories.update', $tagged), ['categories' => [$urgent->sqid, $foreign->sqid]])
            ->assertRedirect(route('mailclient.messages.show', $tagged))
            ->assertSessionHas('success');
        $this->assertDatabaseCount('mail_message_categories', 1);
        $this->assertDatabaseHas('mail_message_categories', ['mail_category_id' => $urgent->id, 'stable_key' => $tagged->stable_key, 'mail_account_id' => $account->id]);

        $this->actingAs($anna)->get(route('mailclient.messages.show', $tagged))->assertOk()->assertSee('data-mail-categories', false)->assertSee('Eilt');

        $page = $this->actingAs($ben)->get(route('mailclient.index', ['account' => $account->sqid, 'category' => $urgent->sqid] + self::DECEMBER))->assertOk();
        $this->assertSame(['Rückfrage Lieferung'], $this->subjects($page));
        $page->assertSee('data-mail-category="' . $urgent->sqid . '"', false);

        // Nur lesen: Dialog und Speichern verweigert, Zuordnung bleibt.
        $this->actingAs($ben)->get(route('mailclient.messages.categories.edit', $tagged))->assertForbidden();
        $this->actingAs($ben)->post(route('mailclient.messages.categories.update', $tagged), ['categories' => []])->assertForbidden();
        $this->assertDatabaseCount('mail_message_categories', 1);

        // Leere Auswahl nimmt alle lokalen Kategorien weg.
        $this->actingAs($anna)->post(route('mailclient.messages.categories.update', $tagged), [])->assertSessionHas('success');
        $this->assertDatabaseCount('mail_message_categories', 0);
    }

    public function test_revoked_membership_removes_category_hits_and_counts(): void {
        $anna = $this->orgUser();
        $ben = $this->orgUser();
        [$account, $inbox] = $this->shared($anna);
        $this->actingAs($anna);
        $member = $this->member($account, $ben, ['can_read' => true, 'can_edit' => true]);
        $category = MailCategory::factory()->create(['mail_account_id' => $account->id, 'name' => 'Eilt']);
        $message = $this->message($inbox, ['subject' => 'Rückfrage Lieferung', 'is_read' => false]);
        $this->actingAs($ben)->post(route('mailclient.messages.categories.update', $message), ['categories' => [$category->sqid]])->assertSessionHas('success');

        $before = $this->actingAs($ben)->get(route('mailclient.index', ['account' => $account->sqid, 'category' => $category->sqid] + self::DECEMBER));
        $this->assertSame(['Rückfrage Lieferung'], $this->subjects($before));

        $member->delete();

        $after = $this->actingAs($ben)->get(route('mailclient.index', ['account' => 'all', 'category' => $category->sqid] + self::DECEMBER))->assertOk();
        $this->assertSame([], $this->subjects($after));
        $this->assertSame(0, $after->viewData('unreadTotal'));
        $this->assertTrue($after->viewData('categoryOptions')->isEmpty());
        $after->assertDontSee('Eilt')->assertDontSee('Rückfrage Lieferung');
        $this->actingAs($ben)->get(route('mailclient.accounts.categories.index', $account))->assertNotFound();
        $this->actingAs($ben)->get(route('mailclient.messages.categories.edit', $message))->assertNotFound();
        $this->actingAs($ben)->get(route('mailclient.messages.show', $message))->assertNotFound();
    }

    public function test_mailboxes_without_provider_categories_offer_only_local_ones(): void {
        $anna = $this->orgUser();
        $account = MailAccount::factory()->personalOf($anna)->create();

        $this->actingAs($anna)->get(route('mailclient.accounts.categories.create', $account))->assertOk()->assertDontSee('name="kind"', false);
        $this->actingAs($anna)->post(route('mailclient.accounts.categories.store', $account), ['name' => 'Wolke', 'kind' => MailCategoryKind::Provider->value])
            ->assertSessionHasErrors(['name' => __('mailclient_organize.error.provider_unsupported')]);
        $this->assertSame(0, MailCategory::query()->count());
    }
}
