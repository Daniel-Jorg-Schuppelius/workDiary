<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\MailClient\Rules;

use App\Enums\MailClient\{MailFolderRole, MailRuleActionType, MailRuleKind, MailRuleOutcome};
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailDispatch, MailFolder, MailMessage, MailMessageBody, MailRule};
use App\Models\Platform\User;
use App\Services\MailClient\Rules\Exceptions\MailRuleRefusedException;
use App\Services\MailClient\Rules\{MailRuleInput, MailRuleRunner, MailRules};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Queue};
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\Support\MailClient\FakeMailProvider;
use Tests\TestCase;

/**
 * Abnahme MVP-2089, Regeln und Schnellaktionen: eine Regel und eine bediente
 * Schnellaktion legen dieselbe Mail nicht doppelt ab, der Probelauf wirkt
 * nicht, Weiterleitungen schaukeln sich nicht auf und brauchen das
 * Senderecht, und die Oberfläche sagt, wo eine Regel läuft.
 */
final class MailRuleTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private FakeMailProvider $provider;

    private User $anna;

    private MailAccount $account;

    private MailFolder $inbox;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        Queue::fake();
        $this->setUpOrganization();
        $this->provider = FakeMailProvider::register();
        $this->anna = $this->orgUser(['name' => 'Anna Regel']);
        $this->account = MailAccount::factory()->personalOf($this->anna)->create(['email_address' => 'anna@example.test']);
        $this->inbox = MailFolder::factory()->create(['mail_account_id' => $this->account->id, 'role' => MailFolderRole::Inbox, 'remote_id' => 'inbox']);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Beispiel Werkstatt GmbH']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function mail(array $attributes = [], ?MailFolder $folder = null): MailMessage {
        static $n = 0;
        $n++;
        $message = MailMessage::factory()->create($attributes + [
            'mail_folder_id' => ($folder ?? $this->inbox)->id,
            'remote_id' => 'r' . $n,
            'internet_message_id' => '<mail-' . $n . '@example.test>',
            'subject' => 'Angebot ' . $n,
            'from_address' => 'kunde@example.test',
            'from_name' => 'Erika Beispiel',
            'received_at' => Carbon::parse('2026-12-18 09:00:00'),
            'is_read' => false,
        ]);
        MailMessageBody::factory()->create(['mail_message_id' => $message->id, 'body_text' => "Guten Tag,\nbitte um ein Angebot."]);

        return $message;
    }

    /**
     * @param  list<array<string, mixed>>  $actions
     * @param  array<string, mixed>|null  $conditions
     */
    private function rule(array $actions, ?array $conditions = null, ?MailAccount $account = null, ?User $owner = null, MailRuleKind $kind = MailRuleKind::Rule): MailRule {
        // Wie in der Anfrage: Rechte gelten im Team der Organisation.
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);

        return app(MailRules::class)->save($owner ?? $this->anna, $account ?? $this->account, null, new MailRuleInput(
            kind: $kind,
            name: 'Regel ' . $kind->value,
            priority: 100,
            isActive: true,
            isFinal: false,
            conditions: $kind === MailRuleKind::Rule ? ($conditions ?? ['all' => [['field' => 'from', 'op' => 'ends_with', 'value' => '@example.test']]]) : null,
            actions: $actions,
        ));
    }

    /** @return list<array<string, mixed>> */
    private function fileAction(): array {
        return [['type' => MailRuleActionType::File->value, 'target_kind' => 'customer', 'target_id' => (int) $this->customer->id]];
    }

    private function runRules(?MailAccount $account = null): int {
        // Wie im Worker: ohne Rechte-Kontext; den setzt der Läufer selbst.
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);

        return app(MailRuleRunner::class)->runAccount((int) ($account ?? $this->account)->id);
    }

    private function notes(): int {
        return CommunicationNote::query()->withoutGlobalScopes()->count();
    }

    public function test_rule_and_quick_action_file_the_same_mail_once(): void {
        $this->rule($this->fileAction());
        $quick = $this->rule($this->fileAction(), kind: MailRuleKind::QuickAction);
        $message = $this->mail();

        $this->assertSame(1, $this->runRules());
        $this->assertSame(1, $this->notes());

        $this->actingAs($this->anna)
            ->post(route('mailclient.messages.quick-actions.run', [$message, $quick]))
            ->assertRedirect(route('mailclient.messages.show', $message))
            ->assertSessionHas('success');
        $this->assertSame(1, $this->notes(), 'Die Schnellaktion legt die schon abgelegte Mail nicht noch einmal ab.');

        // Ein zweiter Klick und ein zweiter Lauf tun nichts mehr.
        $this->actingAs($this->anna)
            ->post(route('mailclient.messages.quick-actions.run', [$message, $quick]))
            ->assertSessionHas('info');
        $this->assertSame(0, $this->runRules());
        $this->assertSame(1, $this->notes());
        $this->assertSame(2, DB::table('mail_rule_applications')->count());
        $this->assertSame(0, DB::table('mail_rule_applications')->where('outcome', '!=', MailRuleOutcome::Applied->value)->count());
    }

    public function test_rule_acts_only_on_mail_after_saving_and_only_in_the_inbox(): void {
        $before = $this->mail();
        $rule = $this->rule([['type' => MailRuleActionType::Read->value]]);
        $archive = MailFolder::factory()->create(['mail_account_id' => $this->account->id, 'role' => MailFolderRole::Archive, 'remote_id' => 'archive']);
        $elsewhere = $this->mail([], $archive);
        $after = $this->mail();

        $this->assertSame(1, $this->runRules());

        $this->assertSame([(string) $after->remote_id], array_column($this->provider->flagCalls, 'message'));
        $this->assertNotContains((string) $before->remote_id, array_column($this->provider->flagCalls, 'message'));
        $this->assertNotContains((string) $elsewhere->remote_id, array_column($this->provider->flagCalls, 'message'));
        $this->assertSame((int) $after->id, (int) $rule->refresh()->checked_message_id);
    }

    public function test_dry_run_shows_matches_without_any_effect(): void {
        $rule = $this->rule($this->fileAction(), ['all' => [['field' => 'subject', 'op' => 'contains', 'value' => 'rechnung']]]);
        $hit = $this->mail(['subject' => 'Rechnung Dezember']);
        $miss = $this->mail(['subject' => 'Einladung']);
        $cursor = (int) $rule->refresh()->checked_message_id;

        $this->actingAs($this->anna)
            ->get(route('mailclient.rules.preview', $rule))
            ->assertOk()
            ->assertSee('data-mail-rule-match="' . $hit->sqid . '"', false)
            ->assertDontSee('data-mail-rule-match="' . $miss->sqid . '"', false);

        $this->assertSame(0, $this->notes());
        $this->assertSame(0, DB::table('mail_rule_applications')->count());
        $this->assertSame([], $this->provider->flagCalls);
        $this->assertSame($cursor, (int) $rule->refresh()->checked_message_id);
        $this->assertFalse((bool) $hit->refresh()->is_read);
    }

    public function test_forwarding_does_not_loop(): void {
        $this->rule([['type' => MailRuleActionType::Forward->value, 'to' => 'extern@example.test']]);
        $first = $this->mail();

        $this->assertSame(1, $this->runRules());
        $dispatch = MailDispatch::query()->withoutGlobalScopes()->sole();

        // Die weitergeleitete Mail kommt zurück, eine eigene Mail ebenfalls: keine neue Weiterleitung.
        $this->mail(['internet_message_id' => $dispatch->internet_message_id, 'from_address' => 'extern@example.test']);
        $this->mail(['from_address' => 'ANNA@example.test']);
        $this->runRules();
        $this->runRules();

        $this->assertSame(1, MailDispatch::query()->withoutGlobalScopes()->count());
        $this->assertSame(1, DB::table('mail_rule_applications')->where('stable_key', $first->stable_key)->count());

        // An die eigene Adresse lässt sich gar nicht erst speichern.
        try {
            $this->rule([['type' => MailRuleActionType::Forward->value, 'to' => 'anna@example.test']]);
            $this->fail('Weiterleitung an das eigene Postfach wurde gespeichert.');
        } catch (MailRuleRefusedException $e) {
            $this->assertSame('forward_loop', $e->reason);
        }
    }

    public function test_forward_needs_send_right_when_saving_and_when_running(): void {
        $shared = MailAccount::factory()->sharedBy($this->anna)->create(['email_address' => 'team@example.test']);
        $sharedInbox = MailFolder::factory()->create(['mail_account_id' => $shared->id, 'role' => MailFolderRole::Inbox, 'remote_id' => 'team-inbox']);
        $ben = $this->orgUser(['name' => 'Ben Beispiel']);
        $member = MailAccountMember::query()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true, 'can_edit' => true, 'can_send' => false]);
        $forward = ['type' => MailRuleActionType::Forward->value, 'to' => 'extern@example.test'];

        $this->assertNotContains(MailRuleActionType::Forward, app(MailRules::class)->actionChoices($ben, $shared));
        $this->actingAs($ben)
            ->post(route('mailclient.accounts.rules.store', $shared), [
                'kind' => MailRuleKind::Rule->value,
                'name' => 'Weiter',
                'match' => 'all',
                'conditions' => [['field' => 'from', 'operator' => 'contains', 'value' => 'kunde']],
                'actions' => ['forward'],
                'forward_to' => 'extern@example.test',
            ])
            ->assertSessionHasErrors('actions');
        $this->assertSame(0, MailRule::query()->withoutGlobalScopes()->count());

        // Gespeichert mit Senderecht, danach entzogen: der Lauf leitet nicht weiter.
        $member->forceFill(['can_send' => true])->save();
        $rule = $this->rule([$forward], account: $shared, owner: $ben);
        $member->forceFill(['can_send' => false])->save();
        $this->mail([], $sharedInbox);

        $this->runRules($shared);

        $this->assertSame(0, MailDispatch::query()->withoutGlobalScopes()->count());
        $this->assertSame('forward:forbidden', DB::table('mail_rule_applications')->where('mail_rule_id', $rule->id)->value('error_code'));
    }

    public function test_page_shows_where_rules_run_and_provider_rules_as_unavailable(): void {
        $rule = $this->rule([['type' => MailRuleActionType::Read->value]]);

        $this->actingAs($this->anna)
            ->get(route('mailclient.accounts.rules.index', $this->account))
            ->assertOk()
            ->assertSee('data-mail-rule="' . $rule->sqid . '"', false)
            ->assertSee('data-mail-rule-runs-at="workdiary"', false)
            ->assertSee('data-mail-server-rules="unsupported"', false)
            ->assertDontSee('data-mail-rule-runs-at="provider"', false);

        $this->actingAs($this->anna)->get(route('mailclient.accounts.rules.create', [$this->account, 'kind' => 'rule']))->assertOk();
        $this->actingAs($this->anna)->get(route('mailclient.rules.edit', $rule))->assertOk();
    }

    public function test_quick_action_shows_at_the_message_of_its_owner_only(): void {
        $quick = $this->rule([['type' => MailRuleActionType::Flag->value]], kind: MailRuleKind::QuickAction);
        $message = $this->mail();
        $ben = $this->orgUser();

        $this->actingAs($this->anna)
            ->post(route('mailclient.messages.quick-actions.run', [$message, $quick]))
            ->assertSessionHas('success');
        $this->assertSame([['message' => (string) $message->remote_id, 'read' => null, 'flagged' => true]], $this->provider->flagCalls);

        $this->actingAs($ben)
            ->post(route('mailclient.messages.quick-actions.run', [$message, $quick]))
            ->assertNotFound();
    }

    public function test_rules_of_an_owner_without_access_rest(): void {
        $shared = MailAccount::factory()->sharedBy($this->anna)->create(['email_address' => 'team@example.test']);
        $sharedInbox = MailFolder::factory()->create(['mail_account_id' => $shared->id, 'role' => MailFolderRole::Inbox, 'remote_id' => 'team-inbox']);
        $ben = $this->orgUser();
        $member = MailAccountMember::query()->create(['mail_account_id' => $shared->id, 'user_id' => $ben->id, 'can_read' => true, 'can_edit' => true]);
        $this->rule([['type' => MailRuleActionType::Read->value]], account: $shared, owner: $ben);
        $member->delete();
        $this->mail([], $sharedInbox);

        $this->runRules($shared);

        $this->assertSame([], $this->provider->flagCalls);
        $this->assertSame(0, DB::table('mail_rule_applications')->count());
    }
}
