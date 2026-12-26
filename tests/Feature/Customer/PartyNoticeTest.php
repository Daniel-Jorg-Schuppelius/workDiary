<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PartyNoticeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Customer;

use App\Enums\Customer\PartyNoticeLevel;
use App\Enums\User\UserRole;
use App\Models\Customer\{Customer, PartyNotice, PartyNoticeAcknowledgement};
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Models\Timeline\SubjectVisit;
use App\Services\Customer\Demo\PartyNoticeDemoBlock;
use App\Services\Customer\Notices\PartyNotices;
use App\Services\Demo\Contracts\DemoSeedContext;
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Gate};
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Kundenhinweise (Feature 213, MVP-2054): Pflege mit Recht, Banner auf Partei
 * und Vorgang, Tagesdialog mit „Verstanden“ je Person, Tag und Fassung,
 * Ablauf und Abgrenzung (Portal, fremde Organisation).
 */
final class PartyNoticeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $manager;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-03-02 09:00:00');
        $this->setUpOrganization();
        $this->manager = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Anna Beispiel']);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Musterbau Probe GmbH']);
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{party_type: string, party: string} */
    private function params(?object $party = null): array {
        return PartyNotices::partyParams($party ?? $this->customer);
    }

    private function notice(PartyNoticeLevel $level, string $body, ?string $validUntil = null, ?object $party = null): PartyNotice {
        return app(PartyNotices::class)->create($party ?? $this->customer, $level, $body, $validUntil !== null ? CarbonImmutable::parse($validUntil, 'UTC') : null, $this->manager);
    }

    public function test_manager_maintains_notices_in_the_dialog(): void {
        $this->actingAs($this->manager)->get(route('party-notices.create', $this->params()))->assertOk()->assertSee(__('party_notice.action.create'));

        $this->actingAs($this->manager)->post(route('party-notices.store'), $this->params() + [
            'level' => PartyNoticeLevel::Warning->value,
            'body' => 'Bitte nur schriftlich kontaktieren.',
            'valid_until' => '2026-03-31',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $notice = PartyNotice::query()->sole();
        $this->assertSame(PartyNoticeLevel::Warning, $notice->level);
        $this->assertSame('Bitte nur schriftlich kontaktieren.', $notice->body);
        $this->assertSame(1, $notice->version);
        $this->assertSame($this->manager->id, $notice->created_by);
        $this->assertNotSame('Bitte nur schriftlich kontaktieren.', DB::table('party_notices')->value('body'), 'Der Text liegt verschlüsselt.');

        $this->actingAs($this->manager)->get(route('party-notices.edit', $notice))->assertOk()->assertSee('Bitte nur schriftlich kontaktieren.');

        $update = ['level' => PartyNoticeLevel::Warning->value, 'body' => 'Bitte nur schriftlich kontaktieren.', 'valid_until' => '2026-03-31'];
        $this->actingAs($this->manager)->put(route('party-notices.update', $notice), $update)->assertRedirect();
        $this->assertSame(1, $notice->fresh()?->version, 'Ohne Änderung keine neue Fassung.');

        $this->actingAs($this->manager)->put(route('party-notices.update', $notice), ['body' => 'Nur per Brief.'] + $update)->assertRedirect();
        $this->assertSame(2, $notice->fresh()?->version);

        $this->actingAs($this->manager)->delete(route('party-notices.destroy', $notice))->assertRedirect();
        $this->assertSame(0, PartyNotice::query()->count());
    }

    public function test_validation_rejects_past_expiry_and_unknown_level(): void {
        $this->actingAs($this->manager)->post(route('party-notices.store'), $this->params() + [
            'level' => 'urgent',
            'body' => '',
            'valid_until' => '2026-03-01',
        ])->assertSessionHasErrors(['level', 'body', 'valid_until']);

        $this->assertSame(0, PartyNotice::query()->count());
    }

    public function test_reading_follows_the_party_and_maintaining_needs_the_right(): void {
        $this->notice(PartyNoticeLevel::Info, 'Ansprechpartnerin ist Frau Probe.');
        $worker = $this->userWithRole(UserRole::Support->value);

        $this->actingAs($worker)->get(route('customers.show', $this->customer))
            ->assertOk()
            ->assertSee('Ansprechpartnerin ist Frau Probe.')
            ->assertDontSee(route('party-notices.create', $this->params()), false);
        $this->actingAs($worker)->get(route('party-notices.create', $this->params()))->assertForbidden();
        $this->actingAs($worker)->post(route('party-notices.store'), $this->params() + ['level' => 'info', 'body' => 'x'])->assertForbidden();
        $this->actingAs($worker)->get(route('party-notices.briefing', $this->params()))->assertOk()->assertSee('Ansprechpartnerin ist Frau Probe.');
    }

    public function test_portal_users_and_other_organisations_see_nothing(): void {
        $this->notice(PartyNoticeLevel::Stop, 'Keine Arbeiten ohne Freigabe.');
        $portal = $this->userWithRole(UserRole::Kunde->value, attributes: ['customer_id' => $this->customer->id]);

        $this->assertFalse(Gate::forUser($portal)->allows('viewParty', [PartyNotice::class, $this->customer]));
        $this->assertTrue(app(PartyNotices::class)->activeFor($this->customer, $portal)->isEmpty());

        $foreign = Organization::factory()->create();
        $stranger = $this->userWithRole(UserRole::Teamleitung->value, $foreign);
        $this->actingAs($stranger)->get(route('party-notices.briefing', $this->params()))->assertNotFound();
        $this->actingAs($stranger)->post(route('party-notices.acknowledge'), $this->params())->assertNotFound();
        $this->assertSame(0, PartyNoticeAcknowledgement::query()->count());
    }

    /** Abnahme 1: Stopp im Tagesdialog beim ersten Öffnen, nach „Verstanden“ nicht mehr; Bestätigung mit Person und Zeit. */
    public function test_stop_notice_opens_the_daily_dialog_until_it_is_acknowledged(): void {
        $notice = $this->notice(PartyNoticeLevel::Stop, 'Keine Arbeiten vor Ausgleich der offenen Rechnung.');
        $worker = $this->userWithRole(UserRole::Support->value, attributes: ['name' => 'Ben Muster']);

        $this->actingAs($worker)->get(route('customers.show', $this->customer))->assertOk()->assertSee('data-party-briefing-open', false);
        $this->actingAs($worker)->get(route('customers.show', $this->customer))->assertSee('data-party-briefing-open', false);
        $this->actingAs($worker)->get(route('party-notices.briefing', $this->params()))
            ->assertOk()
            ->assertSee('Keine Arbeiten vor Ausgleich der offenen Rechnung.')
            ->assertSee(route('party-notices.acknowledge'), false);

        Carbon::setTestNow('2026-03-02 09:15:00');
        $this->actingAs($worker)->post(route('party-notices.acknowledge'), $this->params())->assertRedirect();

        $ack = PartyNoticeAcknowledgement::query()->sole();
        $this->assertSame($worker->id, $ack->user_id);
        $this->assertSame($notice->id, $ack->party_notice_id);
        $this->assertSame(1, $ack->notice_version);
        $this->assertSame('2026-03-02 09:15:00', $ack->acknowledged_at->format('Y-m-d H:i:s'));

        $this->actingAs($worker)->get(route('customers.show', $this->customer))->assertOk()->assertDontSee('data-party-briefing-open', false);
        $this->actingAs($this->manager)->get(route('party-notices.edit', $notice))->assertOk()->assertSee('Ben Muster');

        // Ein zweites „Verstanden“ am selben Tag legt nichts an.
        $this->actingAs($worker)->post(route('party-notices.acknowledge'), $this->params())->assertRedirect();
        $this->assertSame(1, PartyNoticeAcknowledgement::query()->count());

        // Am nächsten Tag ist die Bestätigung neu fällig.
        Carbon::setTestNow('2026-03-03 08:00:00');
        $this->actingAs($worker)->get(route('customers.show', $this->customer))->assertSee('data-party-briefing-open', false);
    }

    public function test_a_new_version_needs_a_new_acknowledgement(): void {
        $notice = $this->notice(PartyNoticeLevel::Stop, 'Nur mit Vorkasse.');
        $service = app(PartyNotices::class);
        $this->assertSame(1, $service->acknowledge($this->customer, $this->manager));
        $this->assertTrue($service->unacknowledgedStops($service->activeFor($this->customer, $this->manager), $this->manager)->isEmpty());

        $service->update($notice, PartyNoticeLevel::Stop, 'Nur mit Vorkasse und Auftragsbestätigung.', null, $this->manager);

        $open = $service->unacknowledgedStops($service->activeFor($this->customer, $this->manager), $this->manager);
        $this->assertSame([$notice->id], $open->modelKeys());
        $this->assertSame(1, $service->acknowledge($this->customer, $this->manager));
        $this->assertSame([1, 2], PartyNoticeAcknowledgement::query()->orderBy('notice_version')->pluck('notice_version')->all());
    }

    public function test_info_notice_opens_the_dialog_only_on_the_first_visit_of_the_day(): void {
        $this->notice(PartyNoticeLevel::Info, 'Geschäftsführer im Urlaub, Kontakt über die Prokuristin.');

        $this->actingAs($this->manager)->get(route('customers.show', $this->customer))->assertSee('data-party-briefing-open', false);
        $this->actingAs($this->manager)->get(route('customers.show', $this->customer))
            ->assertDontSee('data-party-briefing-open', false)
            ->assertSee('Geschäftsführer im Urlaub, Kontakt über die Prokuristin.');
        $this->assertSame(1, SubjectVisit::query()->count());
    }

    public function test_without_notices_and_news_no_dialog_opens(): void {
        Carbon::setTestNow('2025-10-01 09:00:00');
        $quiet = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Altkunde Probe']);
        Carbon::setTestNow('2026-03-02 09:00:00');

        $this->actingAs($this->manager)->get(route('customers.show', $quiet))
            ->assertOk()
            ->assertDontSee('data-party-briefing-open', false)
            ->assertDontSee('data-party-notice=', false);
    }

    /** Abnahme 2: Ein abgelaufener Hinweis erscheint nirgends mehr. */
    public function test_expired_notice_appears_nowhere(): void {
        $this->notice(PartyNoticeLevel::Stop, 'Abgelaufener Stopp-Hinweis.', '2026-03-01');
        $this->notice(PartyNoticeLevel::Warning, 'Heute noch gültig.', '2026-03-02');
        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'user_id' => $this->manager->id]);

        $this->actingAs($this->manager)->get(route('customers.show', $this->customer))
            ->assertOk()
            ->assertDontSee('Abgelaufener Stopp-Hinweis.')
            ->assertSee('Heute noch gültig.')
            ->assertSee(__('party_notice.action.expired', ['count' => 1]));
        $this->actingAs($this->manager)->get(route('diary.show', $order))
            ->assertOk()
            ->assertDontSee('Abgelaufener Stopp-Hinweis.')
            ->assertSee('Heute noch gültig.');
        $this->actingAs($this->manager)->get(route('party-notices.briefing', $this->params()))
            ->assertOk()
            ->assertDontSee('Abgelaufener Stopp-Hinweis.')
            ->assertDontSee(route('party-notices.acknowledge'), false);
        $this->actingAs($this->manager)->get(route('party-notices.expired', $this->params()))
            ->assertOk()
            ->assertSee('Abgelaufener Stopp-Hinweis.');

        Carbon::setTestNow('2026-03-03 08:00:00');
        $this->actingAs($this->manager)->get(route('customers.show', $this->customer))->assertDontSee('Heute noch gültig.');
    }

    public function test_notice_shows_on_the_orders_of_the_customer_with_acknowledgement(): void {
        $this->notice(PartyNoticeLevel::Stop, 'Keine Arbeiten ohne schriftliche Freigabe.');
        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id, 'user_id' => $this->manager->id]);

        $this->actingAs($this->manager)->get(route('diary.show', $order))
            ->assertOk()
            ->assertSee('Keine Arbeiten ohne schriftliche Freigabe.')
            ->assertSee('Musterbau Probe GmbH')
            ->assertSee('data-party-notice-ack', false)
            ->assertDontSee(route('party-notices.create', $this->params()), false);
    }

    public function test_supplier_notices_and_party_resolution(): void {
        $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Lieferwerk Probe']);
        $this->notice(PartyNoticeLevel::Warning, 'Lieferungen nur vormittags annehmen.', party: $supplier);

        $this->actingAs($this->manager)->get(route('suppliers.show', $supplier))
            ->assertOk()
            ->assertSee('Lieferungen nur vormittags annehmen.')
            ->assertSee('data-party-briefing-open', false);
        $this->actingAs($this->manager)->get(route('party-notices.briefing', $this->params($supplier)))
            ->assertOk()
            ->assertSee('Lieferungen nur vormittags annehmen.')
            ->assertDontSee('data-party-briefing-news', false);

        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => $this->customer->id]);
        $resolved = app(PartyNotices::class)->partyOf($order);
        $this->assertTrue($resolved instanceof Customer && $resolved->is($this->customer));
        $this->assertNull(app(PartyNotices::class)->partyOf(DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'customer_id' => null])));
    }

    public function test_demo_block_seeds_and_purges_only_its_notices(): void {
        $own = $this->notice(PartyNoticeLevel::Info, 'Eigener Hinweis bleibt.');
        $block = app(PartyNoticeDemoBlock::class);
        $context = new DemoSeedContext($this->organization, $this->manager, collect([$this->manager]), [], null, null, null, $this->customer);

        $this->assertTrue($block->supports($context));
        $this->assertSame(['party_notices' => 2], $block->seed($context));
        $stop = PartyNotice::query()->where('level', PartyNoticeLevel::Stop->value)->sole();
        $this->assertSame('2026-03-16', $stop->valid_until?->format('Y-m-d'));

        $block->purge($this->organization);
        $this->assertSame([$own->id], PartyNotice::query()->pluck('id')->all());
    }

    public function test_deleting_the_party_removes_notices_and_visits(): void {
        $notice = $this->notice(PartyNoticeLevel::Stop, 'Wird mit dem Kunden gelöscht.');
        app(PartyNotices::class)->acknowledge($this->customer, $this->manager);
        $this->actingAs($this->manager)->get(route('customers.show', $this->customer))->assertOk();
        $this->assertSame(1, SubjectVisit::query()->count());

        $this->customer->delete();

        $this->assertNull(PartyNotice::query()->find($notice->id));
        $this->assertSame(0, PartyNoticeAcknowledgement::query()->count());
        $this->assertSame(0, SubjectVisit::query()->count());
    }
}
