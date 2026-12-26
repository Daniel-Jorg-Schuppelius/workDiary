<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CircularListTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Communication;

use App\Mail\CustomerCircularMail;
use App\Models\Communication\{CircularList, CustomerCircular, CustomerCircularRecipient};
use App\Models\Contacts\ContactArea;
use App\Models\Customer\Customer;
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Communication\CustomerCircularService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Benannte Verteiler und formatierte Rundschreiben (Feature 119/217, MVP-2068):
 * nur Kunden der eigenen Organisation, Empfänger je Bereich, eine Mail je
 * Empfänger mit bereinigtem HTML und Textteil.
 */
class CircularListTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
        ContactArea::factory()->create(['organization_id' => $this->organization->id, 'key' => ContactArea::ACCOUNTING, 'label' => 'Buchhaltung']);
    }

    public function test_list_takes_only_customers_of_the_own_organization(): void {
        $alpha = $this->customer('Alpha GmbH', 'alpha@example.test');
        $beta = $this->customer('Beta GmbH', 'beta@example.test');
        $foreign = Customer::factory()->create(['organization_id' => Organization::factory()->create()->id, 'name' => 'Fremd GmbH']);
        $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Liefer AG']);

        $this->actingAs($this->admin)->get(route('circulars.lists.create'))->assertOk()->assertSee('Alpha GmbH')->assertDontSee('Fremd GmbH')->assertDontSee('Liefer AG');
        $this->actingAs($this->admin)->post(route('circulars.lists.store'), [
            'name' => 'Jahresabschluss-Kunden',
            'included' => [$alpha->sqid, $foreign->sqid, $supplier->sqid, 'unsinn'],
            'excluded' => [$beta->sqid],
            'area' => ContactArea::ACCOUNTING,
        ])->assertSessionHasNoErrors()->assertRedirect(route('circulars.index'));

        $list = CircularList::query()->firstOrFail();
        $this->assertSame([$alpha->id], $list->included_customer_ids);
        $this->assertSame([$beta->id], $list->excluded_customer_ids);
        $this->assertSame(ContactArea::ACCOUNTING, $list->contact_area_key);

        $this->actingAs($this->admin)->post(route('circulars.lists.store'), ['name' => 'Falscher Bereich', 'area' => 'unbekannt'])
            ->assertSessionHasErrors('area');
    }

    public function test_audience_of_a_list_honours_includes_and_excludes(): void {
        $alpha = $this->customer('Alpha GmbH', 'alpha@example.test', ['address_city' => 'Hannover']);
        $beta = $this->customer('Beta GmbH', 'beta@example.test', ['address_city' => 'Hannover']);
        $gamma = $this->customer('Gamma GmbH', 'gamma@example.test', ['address_city' => 'Berlin']);
        $service = app(CustomerCircularService::class);

        $onlyIncluded = $this->list(['included_customer_ids' => [$gamma->id]]);
        $this->assertSame(['Gamma GmbH'], $service->audience($onlyIncluded->audienceFilters())->pluck('name')->all());

        $filtered = $this->list(['filters' => ['city' => 'Hannover'], 'included_customer_ids' => [$gamma->id], 'excluded_customer_ids' => [$beta->id]]);
        $this->assertSame(['Alpha GmbH', 'Gamma GmbH'], $service->audience($filtered->audienceFilters())->pluck('name')->all());

        $this->actingAs($this->admin)->get(route('circulars.index'))->assertOk()->assertSee($filtered->name);
        $this->assertNotNull($alpha);
    }

    public function test_circular_from_list_keeps_its_audience_when_the_list_changes(): void {
        $alpha = $this->customer('Alpha GmbH', 'alpha@example.test');
        $beta = $this->customer('Beta GmbH', 'beta@example.test');
        $list = $this->list(['included_customer_ids' => [$alpha->id]]);

        $this->actingAs($this->admin)->post(route('circulars.store'), [
            'subject' => 'Belege 2026',
            'body_html' => '<p>Guten Tag :ansprechpartner</p>',
            'circular_list' => $list->sqid,
        ])->assertSessionHasNoErrors();

        $circular = CustomerCircular::query()->firstOrFail();
        $this->assertSame($list->id, (int) $circular->circular_list_id);
        $list->update(['included_customer_ids' => [$beta->id]]);

        $this->assertSame(['Alpha GmbH'], app(CustomerCircularService::class)->audience((array) $circular->fresh()?->filters)->pluck('name')->all());
    }

    public function test_area_contact_receives_the_mail_and_preview_names_them(): void {
        Mail::fake();
        $alpha = $this->customer('Alpha GmbH', 'alpha@example.test', ['contact_persons' => [
            ['name' => 'Anna Allgemein', 'email' => 'anna@example.test'],
            ['salutation' => 'Frau', 'first_name' => 'Berta', 'last_name' => 'Beleg', 'email' => 'beleg@example.test', 'areas' => [ContactArea::ACCOUNTING]],
        ]]);
        $this->customer('Beta GmbH', 'beta@example.test');

        $this->actingAs($this->admin)->post(route('circulars.store'), [
            'subject' => 'Belege 2026',
            'body_html' => '<p>Guten Tag :ansprechpartner,</p><p>bitte <strong>bis Freitag</strong>: <a href="https://example.test/upload">Upload</a></p><script>alert(1)</script>',
            'area' => ContactArea::ACCOUNTING,
        ])->assertSessionHasNoErrors();
        $circular = CustomerCircular::query()->firstOrFail();

        $this->assertStringNotContainsString('<script', (string) $circular->body_html);
        $this->assertStringContainsString('<strong>bis Freitag</strong>', (string) $circular->body_html);
        $this->assertStringContainsString('https://example.test/upload', (string) $circular->body);
        $this->assertStringNotContainsString('<p>', (string) $circular->body);

        $this->actingAs($this->admin)->get(route('circulars.show', $circular))
            ->assertOk()->assertSee('beleg@example.test')->assertSee('beta@example.test')->assertSee('Buchhaltung');

        app(CustomerCircularService::class)->send($circular, $this->admin);

        Mail::assertSent(CustomerCircularMail::class, 2);
        Mail::assertSent(CustomerCircularMail::class, function (CustomerCircularMail $mail): bool {
            if (! $mail->hasTo('beleg@example.test')) {
                return false;
            }
            $this->assertCount(1, $mail->to);
            $this->assertSame([], $mail->bcc);
            $this->assertStringContainsString('Berta Beleg', (string) $mail->bodyHtml);
            $this->assertStringContainsString('Berta Beleg', $mail->body);

            return true;
        });
        $this->assertSame('beleg@example.test', CustomerCircularRecipient::query()->where('customer_id', $alpha->id)->value('email'));
    }

    public function test_placeholders_are_escaped_in_the_html_part(): void {
        Mail::fake();
        $this->customer('Müller & <Söhne>', 'mueller@example.test', ['company' => 'Müller & <Söhne>']);
        $circular = CustomerCircular::query()->create([
            'organization_id' => $this->organization->id, 'subject' => 'Hinweis', 'created_by' => $this->admin->id,
            'body' => 'Guten Tag :firma', 'body_html' => '<p>Guten Tag :firma</p>',
        ]);

        app(CustomerCircularService::class)->send($circular, $this->admin);

        Mail::assertSent(CustomerCircularMail::class, function (CustomerCircularMail $mail): bool {
            $this->assertStringContainsString('Müller &amp; &lt;Söhne&gt;', (string) $mail->bodyHtml);
            $this->assertStringContainsString('Müller & <Söhne>', $mail->body);

            return true;
        });
    }

    public function test_lists_are_edited_and_deleted_only_within_the_organization(): void {
        $list = $this->list();
        $foreign = CircularList::factory()->create(['organization_id' => Organization::factory()->create()->id, 'name' => 'Fremder Verteiler']);

        $this->actingAs($this->admin)->get(route('circulars.lists.edit', $list))->assertOk()->assertSee($list->name);
        $this->actingAs($this->admin)->patch(route('circulars.lists.update', $list), ['name' => 'Umbenannt'])->assertSessionHasNoErrors();
        $this->assertSame('Umbenannt', $list->fresh()?->name);

        $this->actingAs($this->admin)->get(route('circulars.lists.edit', $foreign))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('circulars.lists.destroy', $foreign))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('circulars.lists.destroy', $list))->assertRedirect();
        $this->assertNull($list->fresh());
        $this->assertNotNull(CircularList::query()->withoutGlobalScopes()->find($foreign->id));
    }

    /** @param array<string, mixed> $attributes */
    private function list(array $attributes = []): CircularList {
        return CircularList::factory()->create(['organization_id' => $this->organization->id, ...$attributes]);
    }

    /** @param array<string, mixed> $attributes */
    private function customer(string $name, string $email, array $attributes = []): Customer {
        return Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => $name, 'company' => $name, 'email' => $email, ...$attributes]);
    }
}
