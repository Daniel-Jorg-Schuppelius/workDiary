<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerTaxNoticeEditTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Customer;

use App\Enums\Classification\ClassificationDomain;
use App\Enums\Customer\CustomerDeadlineStatus;
use App\Enums\Diary\Status;
use App\Enums\User\UserRole;
use App\Models\Classification\Classification;
use App\Models\Customer\{Customer, CustomerDeadline, CustomerTaxNotice};
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Services\Customer\Deadlines\{CustomerDeadlineProfileService, CustomerDeadlineRuleSets, CustomerDeadlineService};
use App\Services\Customer\Deadlines\RuleSets\TaxAdvisoryDeadlineRuleSet;
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Bescheid bearbeiten und löschen (Feature 197, MVP-2111): Die Einspruchsfrist
 * rechnet mit der gespeicherten Region neu, solange sie offen und nicht
 * verlängert ist; der Prüfauftrag zieht mit. Löschen nur bei offener Frist —
 * die Frist entfällt mit Grund und bleibt lesbar. Kunden sind erfunden.
 */
final class CustomerTaxNoticeEditTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $anna;

    private User $ben;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2025-05-20 09:00:00');
        $this->setUpOrganization(['settings' => ['holidays' => ['provider' => 'Germany\\Berlin']]]);
        $admin = $this->orgAdmin();
        $this->anna = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Anna Beispiel']);
        $this->ben = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Ben Muster']);
        foreach (['einkommensteuer' => 'Einkommensteuer', 'umsatzsteuer' => 'Umsatzsteuer'] as $code => $label) {
            Classification::factory()->create(['organization_id' => $this->organization->id, 'domain' => ClassificationDomain::ProductGroup->value, 'code' => $code, 'label' => $label]);
        }
        app(CustomerDeadlineRuleSets::class)->enable($this->organization, [TaxAdvisoryDeadlineRuleSet::KEY]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Talweg Probe']);
        $ruleSet = app(CustomerDeadlineRuleSets::class)->get($this->organization, TaxAdvisoryDeadlineRuleSet::KEY);
        $this->assertNotNull($ruleSet);
        app(CustomerDeadlineProfileService::class)->save($this->customer, $ruleSet, ['vat_interval' => 'none', 'wage_tax_interval' => 'none', 'tax_office_state' => 'Germany\\NorthRhineWestphalia'], CarbonImmutable::parse('2025-01-01'), $this->anna, $admin);
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Bescheid vom 15.05.2025: Bekanntgabe 19.05., Frist 20.06.2025 (Fronleichnam in NRW), Prüfauftrag für Ben. */
    private function record(): CustomerTaxNotice {
        $this->actingAs($this->anna)->post(route('customer-deadlines.notices.store'), [
            'customer' => $this->customer->sqid,
            'product_group_code' => 'einkommensteuer',
            'period_key' => '2024',
            'issued_on' => '2025-05-15',
            'posted_on' => '',
            'note' => 'Werbungskosten gekürzt',
            'responsible_user_id' => $this->ben->sqid,
            'review_order' => '1',
        ])->assertSessionHasNoErrors();

        return CustomerTaxNotice::query()->where('customer_id', $this->customer->id)->sole();
    }

    private function objectionOf(CustomerTaxNotice $notice): CustomerDeadline {
        return CustomerDeadline::query()->where('customer_tax_notice_id', $notice->id)->sole();
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function editInput(array $overrides = []): array {
        return $overrides + [
            'product_group_code' => 'einkommensteuer',
            'period_key' => '2024',
            'issued_on' => '2025-05-15',
            'posted_on' => '2025-05-22',
            'note' => 'Werbungskosten gekürzt',
        ];
    }

    private function warnDays(): int {
        return app(CustomerDeadlineRuleSets::class)->warnDays($this->organization, CustomerDeadline::RULE_SET_TAX_NOTICE);
    }

    public function test_a_later_posting_date_recalculates_the_open_deadline_and_the_review_order_follows(): void {
        $notice = $this->record();
        $deadline = $this->objectionOf($notice);
        $deadline->forceFill(['warned_at' => now()])->save();

        $this->actingAs($this->anna)->get(route('customer-deadlines.notices.edit', $notice) . '?dialog=1')
            ->assertOk()
            ->assertSee(__('customer_deadline.notice.edit.title'))
            ->assertSee('Werbungskosten gekürzt')
            ->assertSee('data-tax-notice-delete', false);
        $this->actingAs($this->anna)->get(route('customer-deadlines.edit', $deadline) . '?dialog=1')
            ->assertOk()
            ->assertSee(route('customer-deadlines.notices.edit', $notice), false)
            ->assertSee(route('customer-deadlines.notices.delete', $notice), false);

        // Aufgabe Donnerstag 22.05. → Bekanntgabe Montag 26.05. → Ende 26.06.2025.
        $this->actingAs($this->anna)->put(route('customer-deadlines.notices.update', $notice), $this->editInput(['period_key' => '2023', 'product_group_code' => 'umsatzsteuer']))
            ->assertSessionHasNoErrors();

        $notice->refresh();
        $this->assertSame('2025-05-22', $notice->posted_on->toDateString());
        $this->assertSame('2025-05-26', $notice->notified_on->toDateString());
        $this->assertSame('Germany\\NorthRhineWestphalia', $notice->holiday_region);
        $this->assertSame('umsatzsteuer', $notice->product_group_code);

        $deadline->refresh();
        $this->assertSame(CustomerDeadlineStatus::Open, $deadline->status);
        $this->assertSame('2025-06-26', $deadline->due_on->toDateString());
        $this->assertSame('2025-06-26', $deadline->original_due_on->toDateString());
        $this->assertSame('2023', $deadline->period_key->key());
        $this->assertNull($deadline->warned_at, 'Der neue Termin warnt neu.');

        $entry = $deadline->journal()->where('event', 'notice_updated')->sole();
        $this->assertSame('2025-06-20', $entry->payloadData()['from']);
        $this->assertSame('2025-06-26', $entry->payloadData()['to']);
        $this->assertContains('posted_on', $entry->payloadData()['fields']);
        $this->assertContains('product_group_code', $entry->payloadData()['fields']);
        $this->assertSame(__('journal.customer.notice_updated'), $entry->label());
        $this->assertStringContainsString('26.06.2025', (string) session('success'));

        $order = DiaryEntry::query()->findOrFail($notice->diary_entry_id);
        $this->assertSame(CarbonImmutable::parse('2025-06-26')->subDays($this->warnDays())->toDateString(), CarbonImmutable::parse((string) $order->due_date)->toDateString());
        $this->assertStringContainsString('Umsatzsteuer', (string) $order->title);
        $this->assertStringContainsString('2023', (string) $order->title);
        $this->assertStringContainsString('26.06.2025', (string) $order->content);
        $this->assertSame('umsatzsteuer', $order->productGroupCode());
    }

    public function test_an_extended_deadline_keeps_its_date_and_a_hand_edited_order_keeps_its_text(): void {
        $notice = $this->record();
        $deadline = $this->objectionOf($notice);
        app(CustomerDeadlineService::class)->extend($deadline, CarbonImmutable::parse('2025-07-15'), 'Fristverlängerung beantragt', $this->anna);
        $order = DiaryEntry::query()->findOrFail($notice->diary_entry_id);
        $order->update(['title' => 'Bescheid mit Mandant besprechen']);

        $this->actingAs($this->anna)->put(route('customer-deadlines.notices.update', $notice), $this->editInput())
            ->assertSessionHasNoErrors();

        $deadline->refresh();
        $this->assertSame(CustomerDeadlineStatus::Extended, $deadline->status);
        $this->assertSame('2025-07-15', $deadline->due_on->toDateString(), 'Von Hand verschoben bleibt verschoben.');
        $this->assertSame('2025-06-26', $deadline->original_due_on->toDateString(), 'Der berechnete Termin folgt immer.');
        $entry = $deadline->journal()->where('event', 'notice_updated')->sole();
        $this->assertArrayNotHasKey('to', $entry->payloadData());
        $flash = (string) session('success');
        $this->assertStringContainsString('15.07.2025', $flash);
        $this->assertStringContainsString(CustomerDeadlineStatus::Extended->label(), $flash);

        $order->refresh();
        $this->assertSame('Bescheid mit Mandant besprechen', $order->title);
        $this->assertStringContainsString('26.06.2025', (string) $order->content);
    }

    public function test_saving_unchanged_facts_writes_no_journal_entry(): void {
        $notice = $this->record();

        $this->actingAs($this->anna)->put(route('customer-deadlines.notices.update', $notice), $this->editInput(['posted_on' => '2025-05-15']))
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $this->objectionOf($notice)->journal()->where('event', 'notice_updated')->count());
    }

    public function test_deleting_waives_the_open_deadline_with_its_reason_and_keeps_the_review_order(): void {
        $notice = $this->record();
        $deadline = $this->objectionOf($notice);
        $order = DiaryEntry::query()->findOrFail($notice->diary_entry_id);
        $label = __('customer_deadline.kind.objection_of', ['tax' => 'Einkommensteuer']);

        $this->actingAs($this->anna)->get(route('customer-deadlines.notices.delete', $notice) . '?dialog=1')
            ->assertOk()
            ->assertSee(__('customer_deadline.notice.delete.waives'))
            ->assertSee('data-tax-notice-review-order', false)
            ->assertSee((string) $order->title);

        $this->actingAs($this->anna)->delete(route('customer-deadlines.notices.destroy', $notice), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertNotNull(CustomerTaxNotice::query()->find($notice->id));

        $this->actingAs($this->anna)->delete(route('customer-deadlines.notices.destroy', $notice), ['reason' => 'Doppelt erfasst'])
            ->assertSessionHasNoErrors();

        $this->assertNull(CustomerTaxNotice::query()->find($notice->id));
        $deadline->refresh();
        $this->assertSame(CustomerDeadlineStatus::Waived, $deadline->status);
        $this->assertNull($deadline->customer_tax_notice_id);
        $this->assertSame($label, $deadline->title);
        $entry = $deadline->journal()->where('event', 'notice_deleted')->sole();
        $this->assertSame('Doppelt erfasst', $entry->payloadData()['text']);
        $this->assertSame(__('journal.customer.notice_deleted'), $entry->label());
        $this->assertSame(Status::Open, $order->refresh()->status, 'Der Prüfauftrag bleibt bestehen.');

        $this->actingAs($this->anna)->get(route('customer-deadlines.edit', $deadline) . '?dialog=1')
            ->assertOk()
            ->assertSee($label)
            ->assertSee('Doppelt erfasst');
    }

    public function test_a_completed_deadline_keeps_the_notice_as_evidence(): void {
        $notice = $this->record();
        app(CustomerDeadlineService::class)->complete($this->objectionOf($notice), $this->anna);

        $this->actingAs($this->anna)->get(route('customer-deadlines.notices.delete', $notice) . '?dialog=1')
            ->assertOk()
            ->assertSee('data-tax-notice-kept', false)
            ->assertDontSee(route('customer-deadlines.notices.destroy', $notice), false);
        $this->actingAs($this->anna)->get(route('customer-deadlines.notices.edit', $notice) . '?dialog=1')
            ->assertOk()
            ->assertDontSee('data-tax-notice-delete', false);

        $this->actingAs($this->anna)->delete(route('customer-deadlines.notices.destroy', $notice), ['reason' => 'Aufräumen'])
            ->assertSessionHasErrors('notice');
        $this->assertNotNull(CustomerTaxNotice::query()->find($notice->id));
        $this->assertSame(CustomerDeadlineStatus::Completed, $this->objectionOf($notice)->status);
    }

    public function test_editing_and_deleting_need_the_manage_right_and_the_same_organisation(): void {
        $notice = $this->record();
        $worker = $this->userWithRole(UserRole::User->value);

        $this->actingAs($worker)->get(route('customer-deadlines.notices.edit', $notice) . '?dialog=1')->assertForbidden();
        $this->actingAs($worker)->put(route('customer-deadlines.notices.update', $notice), $this->editInput())->assertForbidden();
        $this->actingAs($worker)->get(route('customer-deadlines.notices.delete', $notice) . '?dialog=1')->assertForbidden();
        $this->actingAs($worker)->delete(route('customer-deadlines.notices.destroy', $notice), ['reason' => 'Fremd'])->assertForbidden();

        $foreign = Organization::factory()->create();
        $stranger = $this->userWithRole(UserRole::Teamleitung->value, $foreign);
        app()->instance('currentOrganization', $foreign);
        $this->actingAs($stranger)->put(route('customer-deadlines.notices.update', $notice), $this->editInput())->assertNotFound();
        $this->actingAs($stranger)->delete(route('customer-deadlines.notices.destroy', $notice), ['reason' => 'Fremd'])->assertNotFound();

        app()->instance('currentOrganization', $this->organization);
        $this->assertSame('2025-05-15', $notice->refresh()->posted_on->toDateString());
        $this->assertSame(CustomerDeadlineStatus::Open, $this->objectionOf($notice)->status);
    }
}
