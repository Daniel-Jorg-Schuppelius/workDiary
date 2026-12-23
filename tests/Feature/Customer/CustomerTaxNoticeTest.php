<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerTaxNoticeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Customer;

use App\Enums\Classification\ClassificationDomain;
use App\Enums\Communication\{MailFilingReason, MailFilingStatus};
use App\Enums\Customer\CustomerDeadlineStatus;
use App\Enums\Diary\{Mode, Status};
use App\Enums\User\UserRole;
use App\Models\Classification\Classification;
use App\Models\Communication\MailFiling;
use App\Models\Customer\{Customer, CustomerDeadline, CustomerTaxNotice};
use App\Models\Diary\DiaryEntry;
use App\Models\Document\{Document, DocumentVersion, DocumentVersionText};
use App\Models\Platform\{Organization, User};
use App\Services\Customer\Deadlines\{CustomerDeadlineGenerator, CustomerDeadlineProfileService, CustomerDeadlineRuleSets};
use App\Services\Customer\Deadlines\RuleSets\TaxAdvisoryDeadlineRuleSet;
use App\Services\Privacy\SubjectData\CustomerDeadlineSection;
use App\Services\WorkQueue\Dto\WorkItem;
use App\Services\WorkQueue\WorkQueue;
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Bescheide, Einspruchsfrist und eigene Kundenfristen (Feature 197,
 * MVP-2070): Erfassen mit Rechenweg und Prüfauftrag, Region nach dem
 * Finanzamt, Rechte und Mandantentrennung, eigene Vorwarnung, Vorschlag aus
 * der Mail-Ablage, Auskunft — und der Jahreslauf lässt beides unberührt.
 * Termine: `tests/Fixtures/filing-deadlines/tax-notice-objection.php`.
 * Kunden und Personen sind erfunden.
 */
final class CustomerTaxNoticeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private User $anna;

    private User $ben;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        // Dienstag; Fronleichnam (19.06.2025) ist Feiertag in Nordrhein-Westfalen, nicht in Berlin.
        Carbon::setTestNow('2025-05-20 09:00:00');
        $this->setUpOrganization(['settings' => ['holidays' => ['provider' => 'Germany\\Berlin']]]);
        $this->admin = $this->orgAdmin();
        $this->anna = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Anna Beispiel']);
        $this->ben = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Ben Muster']);
        foreach (['einkommensteuer' => 'Einkommensteuer', 'umsatzsteuer' => 'Umsatzsteuer'] as $code => $label) {
            Classification::factory()->create(['organization_id' => $this->organization->id, 'domain' => ClassificationDomain::ProductGroup->value, 'code' => $code, 'label' => $label]);
        }
        app(CustomerDeadlineRuleSets::class)->enable($this->organization, [TaxAdvisoryDeadlineRuleSet::KEY]);
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Rheinland Probe']);
        $ruleSet = app(CustomerDeadlineRuleSets::class)->get($this->organization, TaxAdvisoryDeadlineRuleSet::KEY);
        $this->assertNotNull($ruleSet);
        app(CustomerDeadlineProfileService::class)->save($this->customer, $ruleSet, ['vat_interval' => 'none', 'wage_tax_interval' => 'none', 'tax_office_state' => 'Germany\\NorthRhineWestphalia'], CarbonImmutable::parse('2025-01-01'), $this->anna, $this->admin);
    }

    protected function tearDown(): void {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function noticeInput(array $overrides = []): array {
        return $overrides + [
            'customer' => $this->customer->sqid,
            'product_group_code' => 'einkommensteuer',
            'period_key' => '2024',
            'issued_on' => '2025-05-15',
            'posted_on' => '',
            'note' => 'Werbungskosten gekürzt',
            'responsible_user_id' => $this->ben->sqid,
            'review_order' => '1',
        ];
    }

    private function objectionOf(CustomerTaxNotice $notice): CustomerDeadline {
        return CustomerDeadline::query()->where('customer_tax_notice_id', $notice->id)->sole();
    }

    /** @return list<WorkItem> */
    private function queue(User $viewer): array {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $queue = app(WorkQueue::class);
        $queue->forget($viewer, $this->organization);

        return array_values(array_filter($queue->itemsFor($viewer, $this->organization), static fn (WorkItem $item): bool => $item->source === 'customer_deadline'));
    }

    public function test_recording_a_notice_creates_the_objection_deadline_with_its_calculation_and_a_review_order(): void {
        $this->actingAs($this->anna)->get(route('customer-deadlines.notices.create', ['customer' => $this->customer->sqid, 'dialog' => 1]))
            ->assertOk()
            ->assertSee(__('customer_deadline.notice.title'))
            ->assertSee('Einkommensteuer')
            ->assertSee(__('customer_deadline.notice.calculation_hint'));

        $response = $this->actingAs($this->anna)->post(route('customer-deadlines.notices.store'), $this->noticeInput());
        $response->assertSessionHasNoErrors();

        $notice = CustomerTaxNotice::query()->where('customer_id', $this->customer->id)->sole();
        $this->assertSame('2025-05-15', $notice->posted_on->toDateString(), 'Aufgabe zur Post: Vorgabe Bescheiddatum');
        $this->assertSame('2025-05-19', $notice->notified_on->toDateString());
        $this->assertSame('Germany\\NorthRhineWestphalia', $notice->holiday_region);
        $this->assertFalse($notice->is_region_assumed);
        $this->assertSame((int) $this->anna->id, (int) $notice->created_by);

        // Ende 19.06.2025 fällt auf Fronleichnam am Ort des Finanzamts (§ 108 Abs. 3 AO).
        $deadline = $this->objectionOf($notice);
        $this->assertSame(CustomerDeadline::RULE_SET_TAX_NOTICE, $deadline->rule_set);
        $this->assertSame(CustomerDeadline::KIND_OBJECTION . ':' . $notice->id, $deadline->kind);
        $this->assertSame('2024', $deadline->period_key->key());
        $this->assertSame('2025-06-20', $deadline->due_on->toDateString());
        $this->assertTrue((bool) $deadline->is_due_fixed);
        $this->assertSame((int) $this->ben->id, (int) $deadline->responsible_user_id);
        $this->assertTrue($deadline->isManual());

        $flash = (string) session('success');
        $this->assertStringContainsString('15.05.2025', $flash);
        $this->assertStringContainsString('19.05.2025 (' . __('customer_deadline.notice.explain.rule_4') . ')', $flash);
        $this->assertStringContainsString('20.06.2025', $flash);
        $this->assertStringContainsString('19.06.2025', $flash);
        $this->assertStringContainsString('Fronleichnam', $flash);

        // Prüfauftrag für die zuständige Person, fällig zu Beginn der Vorwarnung.
        $order = DiaryEntry::query()->findOrFail($notice->diary_entry_id);
        $this->assertSame((int) $order->id, (int) $deadline->diary_entry_id);
        $this->assertSame((int) $this->ben->id, (int) $order->assigned_user_id);
        $this->assertSame((int) $this->customer->id, (int) $order->customer_id);
        $this->assertSame(Status::Open, $order->status);
        $this->assertSame(Mode::Deadline, $order->mode);
        $warnDays = app(CustomerDeadlineRuleSets::class)->warnDays($this->organization, CustomerDeadline::RULE_SET_TAX_NOTICE);
        $this->assertSame(CarbonImmutable::parse('2025-06-20')->subDays($warnDays)->toDateString(), CarbonImmutable::parse((string) $order->due_date)->toDateString());
        $this->assertSame('einkommensteuer', $order->productGroupCode());
        $this->assertStringContainsString('Einkommensteuer', (string) $order->title);
        $this->assertContains('order.createdFromTaxNotice', $order->journal()->pluck('event')->all());

        $this->actingAs($this->anna)->get(route('customer-deadlines.edit', $deadline) . '?dialog=1')
            ->assertOk()
            ->assertSee('data-tax-notice-explanation', false)
            ->assertSee('Fronleichnam')
            ->assertSee('Werbungskosten gekürzt')
            ->assertSee(__('customer_deadline.kind.objection_of', ['tax' => 'Einkommensteuer']));

        $this->actingAs($this->anna)->get(route('customer-deadlines.index', ['status' => 'all', 'from' => '2025-06-01', 'to' => '2025-06-30']))
            ->assertOk()
            ->assertSee(__('customer_deadline.kind.objection_of', ['tax' => 'Einkommensteuer']));
    }

    public function test_without_a_tax_office_state_the_organisation_region_is_assumed(): void {
        $other = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Spree Probe']);

        $this->actingAs($this->anna)->post(route('customer-deadlines.notices.store'), $this->noticeInput([
            'customer' => $other->sqid,
            'posted_on' => '2025-05-16',
            'review_order' => '0',
        ]))->assertSessionHasNoErrors();

        $notice = CustomerTaxNotice::query()->where('customer_id', $other->id)->sole();
        $this->assertSame('Germany\\Berlin', $notice->holiday_region);
        $this->assertTrue($notice->is_region_assumed);
        $this->assertNull($notice->diary_entry_id);
        $deadline = $this->objectionOf($notice);
        // Aufgabe Fr 16.05. → Bekanntgabe Di 20.05. → Ende Fr 20.06.2025; in Berlin kein Feiertag dazwischen.
        $this->assertSame('2025-06-20', $deadline->due_on->toDateString());
        $this->assertTrue((bool) $deadline->is_region_assumed);
        $this->assertSame(0, DiaryEntry::query()->where('customer_id', $other->id)->count());
    }

    public function test_input_is_validated(): void {
        $this->actingAs($this->anna)->post(route('customer-deadlines.notices.store'), $this->noticeInput(['period_key' => '2024-13']))->assertSessionHasErrors('period_key');
        $this->actingAs($this->anna)->post(route('customer-deadlines.notices.store'), $this->noticeInput(['posted_on' => '2025-05-14']))->assertSessionHasErrors('posted_on');
        $this->actingAs($this->anna)->post(route('customer-deadlines.notices.store'), $this->noticeInput(['product_group_code' => 'hundesteuer']))->assertSessionHasErrors('product_group_code');
        $this->assertSame(0, CustomerTaxNotice::query()->count());
        $this->assertSame(0, CustomerDeadline::query()->whereIn('rule_set', CustomerDeadline::MANUAL_RULE_SETS)->count());
    }

    /** Ohne Recht „für andere anlegen“ bekommt die erfassende Person den Prüfauftrag selbst. */
    public function test_the_review_order_goes_to_the_actor_without_the_right_to_create_for_others(): void {
        $carla = $this->userWithRole(UserRole::User->value, attributes: ['name' => 'Carla Klein']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $carla->givePermissionTo('customer.deadline.manage');
        $this->assertFalse($carla->can('diary.create-for-others'));
        $this->assertTrue($carla->can('diary.create'));

        $this->actingAs($carla)->post(route('customer-deadlines.notices.store'), $this->noticeInput())->assertSessionHasNoErrors();

        $notice = CustomerTaxNotice::query()->sole();
        $order = DiaryEntry::query()->findOrFail($notice->diary_entry_id);
        $this->assertSame((int) $carla->id, (int) $order->assigned_user_id);
        $this->assertSame((int) $this->ben->id, (int) $this->objectionOf($notice)->responsible_user_id, 'Zuständig für die Frist bleibt die gewählte Person');
    }

    public function test_people_without_permission_and_other_organisations_cannot_record(): void {
        $worker = $this->userWithRole(UserRole::User->value);
        $this->actingAs($worker)->get(route('customer-deadlines.notices.create', ['customer' => $this->customer->sqid, 'dialog' => 1]))->assertForbidden();
        $this->actingAs($worker)->post(route('customer-deadlines.notices.store'), $this->noticeInput())->assertForbidden();
        $this->actingAs($worker)->get(route('customer-deadlines.custom.create', ['dialog' => 1]))->assertForbidden();
        $this->actingAs($worker)->post(route('customer-deadlines.custom.store'), ['customer' => $this->customer->sqid, 'title' => 'Fremd', 'due_on' => '2025-06-01'])->assertForbidden();

        $foreign = Organization::factory()->create();
        $foreignDocument = Document::factory()->create(['organization_id' => $foreign->id]);
        $stranger = $this->userWithRole(UserRole::Teamleitung->value, $foreign);
        $foreignUser = $this->userWithRole(UserRole::Teamleitung->value, $foreign);

        // Fremde Person, Dokument einer fremden Organisation: abgewiesen bzw. nicht verknüpft.
        $this->actingAs($this->anna)->post(route('customer-deadlines.notices.store'), $this->noticeInput(['responsible_user_id' => $foreignUser->sqid]))->assertSessionHasErrors('responsible_user_id');
        $this->actingAs($this->anna)->post(route('customer-deadlines.notices.store'), $this->noticeInput(['document' => $foreignDocument->sqid, 'review_order' => '0']))->assertSessionHasNoErrors();
        $this->assertNull(CustomerTaxNotice::query()->sole()->document_id);

        app()->instance('currentOrganization', $foreign);
        $this->actingAs($stranger)->get(route('customer-deadlines.notices.create', ['customer' => $this->customer->sqid, 'dialog' => 1]))->assertNotFound();
        $this->actingAs($stranger)->post(route('customer-deadlines.notices.store'), $this->noticeInput(['responsible_user_id' => '']))->assertNotFound();
        $this->actingAs($stranger)->post(route('customer-deadlines.custom.store'), ['customer' => $this->customer->sqid, 'title' => 'Fremd', 'due_on' => '2025-06-01'])->assertNotFound();
        $this->assertSame(1, CustomerTaxNotice::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, CustomerDeadline::query()->withoutGlobalScopes()->where('rule_set', CustomerDeadline::RULE_SET_CUSTOM)->count());
    }

    public function test_a_custom_deadline_uses_its_own_lead_time(): void {
        $this->actingAs($this->anna)->get(route('customer-deadlines.custom.create', ['customer' => $this->customer->sqid, 'dialog' => 1]))
            ->assertOk()
            ->assertSee(__('customer_deadline.custom.title'));
        $this->actingAs($this->anna)->post(route('customer-deadlines.custom.store'), ['customer' => $this->customer->sqid, 'title' => 'Zu lang', 'due_on' => '2025-05-23', 'lead_days' => 91])->assertSessionHasErrors('lead_days');
        $this->actingAs($this->anna)->post(route('customer-deadlines.custom.store'), ['customer' => $this->customer->sqid, 'title' => '', 'due_on' => '2025-05-23'])->assertSessionHasErrors('title');

        $this->actingAs($this->anna)->post(route('customer-deadlines.custom.store'), [
            'customer' => $this->customer->sqid, 'title' => 'Gesellschafterversammlung vorbereiten', 'due_on' => '2025-05-23', 'lead_days' => 2,
            'responsible_user_id' => $this->anna->sqid, 'note' => 'Einladung prüfen',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', __('customer_deadline.flash.custom_created'));
        $this->actingAs($this->anna)->post(route('customer-deadlines.custom.store'), [
            'customer' => $this->customer->sqid, 'title' => 'Unterlagen anfordern', 'due_on' => '2025-05-24', 'lead_days' => 5,
            'responsible_user_id' => $this->anna->sqid,
        ])->assertSessionHasNoErrors();

        $short = CustomerDeadline::query()->where('title', 'Gesellschafterversammlung vorbereiten')->sole();
        $this->assertSame(CustomerDeadline::RULE_SET_CUSTOM, $short->rule_set);
        $this->assertSame('2025-05', $short->period_key->key());
        $this->assertSame(2, $short->lead_days);
        $this->assertSame((int) $this->anna->id, (int) $short->responsible_user_id);
        // Eigene Vorwarnung geht vor: 2 Tage vor dem 23.05. ist am 20.05. noch grün, mit 7 Tagen gelb.
        $this->assertSame('success', $short->trafficLight(CarbonImmutable::parse('2025-05-20'), 7));
        $this->assertSame('warning', $short->trafficLight(CarbonImmutable::parse('2025-05-21'), 7));

        $this->actingAs($this->anna)->get(route('customer-deadlines.index', ['status' => 'due_soon']))
            ->assertOk()
            ->assertSee('Unterlagen anfordern')
            ->assertDontSee('Gesellschafterversammlung vorbereiten');

        // Arbeitsvorrat bis Sonntag: beide eigenen Fristen mit ihrem Titel.
        $titles = array_map(static fn (WorkItem $item): string => $item->title, $this->queue($this->anna));
        $this->assertCount(2, array_filter($titles, static fn (string $title): bool => str_contains($title, 'Gesellschafterversammlung vorbereiten') || str_contains($title, 'Unterlagen anfordern')));
        $this->assertSame([], $this->queue($this->ben));
    }

    /** Der Jahreslauf der Regelsätze löscht und ändert Bescheid- und eigene Fristen nie. */
    public function test_the_rule_set_sync_never_deletes_or_rewrites_notice_and_custom_deadlines(): void {
        $this->actingAs($this->anna)->post(route('customer-deadlines.notices.store'), $this->noticeInput(['review_order' => '0']))->assertSessionHasNoErrors();
        $this->actingAs($this->anna)->post(route('customer-deadlines.custom.store'), ['customer' => $this->customer->sqid, 'title' => 'Jahresgespräch', 'due_on' => '2025-07-01'])->assertSessionHasNoErrors();
        $manual = CustomerDeadline::query()->whereIn('rule_set', CustomerDeadline::MANUAL_RULE_SETS)->orderBy('id')->get();
        $this->assertCount(2, $manual);
        $before = $manual->map(static fn (CustomerDeadline $d): array => $d->only(['id', 'rule_set', 'kind', 'period_key', 'due_on', 'status', 'responsible_user_id', 'title', 'updated_at']))->all();

        $ruleSet = app(CustomerDeadlineRuleSets::class)->get($this->organization, TaxAdvisoryDeadlineRuleSet::KEY);
        $this->assertNotNull($ruleSet);
        Carbon::setTestNow('2025-05-21 09:00:00');
        // Neue Fassung mit anderem Bundesland, voller Jahreslauf und der geplante Befehl.
        app(CustomerDeadlineProfileService::class)->save($this->customer, $ruleSet, ['vat_interval' => 'monthly', 'wage_tax_interval' => 'none', 'tax_office_state' => 'Germany\\Berlin'], CarbonImmutable::parse('2025-01-01'), $this->ben, $this->admin);
        app(CustomerDeadlineGenerator::class)->syncCustomer($this->customer, $ruleSet, [2024, 2025, 2026]);
        $this->assertSame(0, Artisan::call('customer-deadlines:sync', ['--organization' => (string) $this->organization->id]));

        $after = CustomerDeadline::query()->whereIn('rule_set', CustomerDeadline::MANUAL_RULE_SETS)->orderBy('id')->get()
            ->map(static fn (CustomerDeadline $d): array => $d->only(['id', 'rule_set', 'kind', 'period_key', 'due_on', 'status', 'responsible_user_id', 'title', 'updated_at']))->all();
        $this->assertEquals($before, $after);
        $this->assertSame(CustomerDeadlineStatus::Open, CustomerDeadline::query()->where('rule_set', CustomerDeadline::RULE_SET_TAX_NOTICE)->sole()->status);
        $this->assertGreaterThan(0, CustomerDeadline::query()->where('rule_set', TaxAdvisoryDeadlineRuleSet::KEY)->count(), 'der Regelsatz läuft');
    }

    /** Die Ablage schlägt „Bescheid erfassen“ vorbelegt vor — erfasst wird nie von selbst. */
    public function test_the_mail_filing_suggests_a_prefilled_notice(): void {
        $document = $this->documentWithText('Scan 0815', "Finanzamt Musterstadt\nBescheid für 2024 über Einkommensteuer und Solidaritätszuschlag");
        $filing = $this->filing($this->customer, $this->anna, [$document->id]);
        $neighbour = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Nachbar Probe']);
        $otherFiling = $this->filing($neighbour, $this->anna, [$this->documentWithText('Scan 0816', 'Bescheid für 2023 über Umsatzsteuer')->id]);
        $secret = $this->documentWithText('Scan 0817', 'Bescheid für 2024 über Einkommensteuer', ['confidential' => true]);
        $secretFiling = $this->filing($this->customer, $this->anna, [$secret->id]);

        $this->assertSame(0, CustomerTaxNotice::query()->count(), 'nie automatisch erfassen');

        $index = $this->actingAs($this->anna)->get(route('mail-filings.index'))->assertOk();
        $html = (string) $index->getContent();
        $this->assertStringContainsString(route('customer-deadlines.notices.create', ['customer' => $this->customer->sqid, 'filing' => $filing->sqid, 'dialog' => 1]), html_entity_decode($html));
        $this->assertStringNotContainsString('filing=' . $secretFiling->sqid, html_entity_decode($html));
        $this->assertStringContainsString('filing=' . $otherFiling->sqid, html_entity_decode($html));

        $prefilled = $this->actingAs($this->anna)->get(route('customer-deadlines.notices.create', ['customer' => $this->customer->sqid, 'filing' => $filing->sqid, 'dialog' => 1]))
            ->assertOk()
            ->assertSee('value="einkommensteuer" selected', false)
            ->assertSee('name="document" value="' . $document->sqid . '"', false);
        $this->assertSame('2024', $this->periodInput((string) $prefilled->getContent()));

        // Ablage eines anderen Kunden belegt nichts vor.
        $foreignPrefill = $this->actingAs($this->anna)->get(route('customer-deadlines.notices.create', ['customer' => $this->customer->sqid, 'filing' => $otherFiling->sqid, 'dialog' => 1]))
            ->assertOk()
            ->assertDontSee('value="umsatzsteuer" selected', false)
            ->assertDontSee('name="document"', false);
        $this->assertSame('', $this->periodInput((string) $foreignPrefill->getContent()));

        // Ohne Pflegerecht der Kundenfristen kein Vorschlag.
        $worker = $this->userWithRole(UserRole::User->value);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $worker->givePermissionTo('communication.viewAny');
        $this->filing($this->customer, $worker, [$document->id]);
        $this->actingAs($worker)->get(route('mail-filings.index'))->assertOk()->assertDontSee('data-tax-notice-suggestion', false);
    }

    public function test_the_subject_access_section_lists_notices_and_custom_deadlines_of_this_customer_only(): void {
        $this->actingAs($this->anna)->post(route('customer-deadlines.notices.store'), $this->noticeInput(['review_order' => '0']))->assertSessionHasNoErrors();
        $this->actingAs($this->anna)->post(route('customer-deadlines.custom.store'), ['customer' => $this->customer->sqid, 'title' => 'Jahresgespräch', 'due_on' => '2025-07-01', 'note' => 'Wunsch der Inhaberin'])->assertSessionHasNoErrors();
        $neighbour = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Nachbar Probe']);
        $this->actingAs($this->anna)->post(route('customer-deadlines.custom.store'), ['customer' => $neighbour->sqid, 'title' => 'Frist des Nachbarn', 'due_on' => '2025-07-01'])->assertSessionHasNoErrors();

        $lists = (new CustomerDeadlineSection)->build($this->customer->refresh())['lists'] ?? [];

        $notices = $lists[(string) __('customer_deadline.rule_set.tax_notice')];
        $this->assertCount(1, $notices);
        $this->assertSame('Werbungskosten gekürzt', $notices[0][(string) __('customer_deadline.dsar.note')]);
        $this->assertSame('2025-05-19', $notices[0][(string) __('customer_deadline.notice.notified_on')]);
        $custom = $lists[(string) __('customer_deadline.rule_set.custom')];
        $this->assertSame(['Jahresgespräch'], array_column($custom, (string) __('customer_deadline.custom.field_title')));
        $this->assertSame('Wunsch der Inhaberin', $custom[0][(string) __('customer_deadline.dsar.note')]);
    }

    /** Wert des Zeitraum-Felds im Dialog. */
    private function periodInput(string $html): string {
        if (preg_match('/<input[^>]*name="period_key"[^>]*>/', $html, $tag) !== 1 || preg_match('/value="([^"]*)"/', $tag[0], $value) !== 1) {
            $this->fail('Zeitraum-Feld fehlt');
        }

        return $value[1];
    }

    /** @param array<string, mixed> $attributes */
    private function documentWithText(string $title, string $text, array $attributes = []): Document {
        $document = Document::factory()->create($attributes + ['organization_id' => $this->organization->id, 'title' => $title, 'created_by_user_id' => $this->anna->id]);
        $version = DocumentVersion::factory()->create(['document_id' => $document->id, 'uploaded_by_user_id' => $this->anna->id]);
        $document->forceFill(['current_version_id' => $version->id])->save();
        DocumentVersionText::factory()->create(['document_version_id' => $version->id, 'text' => $text]);

        return $document;
    }

    /** @param list<int> $documentIds */
    private function filing(Customer $customer, User $recipient, array $documentIds): MailFiling {
        return MailFiling::query()->create([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'recipient_user_id' => $recipient->id,
            'status' => MailFilingStatus::Filed,
            'reason' => MailFilingReason::Sender,
            'score' => 90,
            'subject' => 'Post vom Finanzamt',
            'document_ids' => $documentIds,
            'filed_at' => now(),
        ]);
    }
}
