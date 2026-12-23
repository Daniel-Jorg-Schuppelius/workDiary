<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderMailTagTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Enums\Diary\{Mode, Status};
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Services\Diary\Documents\{DocumentRequestMailer, OrderDocumentChecklist};
use App\Services\Mail\{MailReferenceMatcher, OrderMailTag};
use App\Support\{MorphMap, SqidEncoder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Kennung eines Auftrags im Betreff (Feature 215, MVP-2062): Format, Kürzung,
 * Auflösung nur in der eigenen Organisation und nur mit gültigem Prüfwert.
 * Namen und Adressen sind erfunden.
 */
final class OrderMailTagTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $worker;

    private Customer $customer;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->worker = $this->orgAdmin();
        $this->customer = Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Muster Werkstatt GmbH', 'email' => 'post@muster-werkstatt.example.test']);
    }

    private function order(?Organization $organization = null, ?Customer $customer = null): DiaryEntry {
        $organization ??= $this->organization;

        return DiaryEntry::factory()->for($this->worker)->create([
            'organization_id' => $organization->id,
            'customer_id' => ($customer ?? $this->customer)->id,
            'title' => 'Jahresabschluss 2026',
            'status' => Status::Open,
            'mode' => Mode::Backlog,
        ]);
    }

    public function test_tag_survives_reply_prefixes_and_resolves_in_the_own_organization(): void {
        $order = $this->order();
        $subject = OrderMailTag::append('Unterlagen für den Jahresabschluss', $order);
        $sqid = app(SqidEncoder::class)->encode(DiaryEntry::class, (int) $order->id);

        $this->assertMatchesRegularExpression('/ \[#' . preg_quote($sqid, '/') . '-[0-9a-f]{8}\]$/', $subject);
        $this->assertSame($subject, OrderMailTag::append($subject, $order), 'Eine vorhandene Kennung wird nicht verdoppelt.');

        $matcher = app(MailReferenceMatcher::class);
        $this->assertTrue($matcher->order($this->organization, 'AW: WG: ' . $subject)?->is($order));
        $this->assertTrue($matcher->order($this->organization, 'Re: ' . $subject)?->is($order));
    }

    public function test_long_subject_is_shortened_before_the_tag(): void {
        $order = $this->order();
        $subject = OrderMailTag::append(str_repeat('Lange Betreffzeile ', 20), $order);

        $this->assertLessThanOrEqual(OrderMailTag::MAX_SUBJECT, mb_strlen($subject));
        $this->assertTrue(str_ends_with($subject, OrderMailTag::for($order)));
    }

    public function test_tag_of_another_organization_resolves_to_nothing(): void {
        $other = Organization::factory()->create();
        $foreignCustomer = Customer::factory()->create(['organization_id' => $other->id, 'name' => 'Fremd AG']);
        $foreign = $this->order($other, $foreignCustomer);

        $subject = OrderMailTag::append('Ihre Unterlagen', $foreign);

        $this->assertNull(app(MailReferenceMatcher::class)->order($this->organization, $subject));
        $this->assertTrue(app(MailReferenceMatcher::class)->order($other, $subject)?->is($foreign));
    }

    public function test_forged_or_mixed_tags_resolve_to_nothing(): void {
        $order = $this->order();
        $second = $this->order();
        $sqid = app(SqidEncoder::class)->encode(DiaryEntry::class, (int) $order->id);
        $matcher = app(MailReferenceMatcher::class);

        $this->assertNull($matcher->order($this->organization, 'Unterlagen [#' . $sqid . '-00000000]'), 'Ohne gültigen Prüfwert keine Zuordnung.');
        $this->assertNull($matcher->order($this->organization, 'Unterlagen ' . OrderMailTag::for($order) . ' ' . OrderMailTag::for($second)), 'Zwei Aufträge sind kein sicherer Treffer.');
        $this->assertSame([], OrderMailTag::parse('Rechnung [#12]'));
    }

    public function test_tag_from_a_previous_app_key_still_resolves(): void {
        $order = $this->order();
        $subject = OrderMailTag::append('Ihre Unterlagen', $order);

        config(['app.previous_keys' => [config('app.key')], 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);

        $this->assertTrue(app(MailReferenceMatcher::class)->order($this->organization, $subject)?->is($order));
    }

    public function test_document_request_carries_the_tag_in_the_subject(): void {
        Mail::fake();
        $order = $this->order();
        $position = app(OrderDocumentChecklist::class)->add($order, ['title' => 'Kontoauszüge Dezember'], $this->worker);

        app(DocumentRequestMailer::class)->request($order, $this->worker, [$position->id], 'post@muster-werkstatt.example.test', 'Unterlagen für Sie', 'Bitte senden Sie uns die Kontoauszüge.');

        $note = CommunicationNote::query()->where('notable_type', MorphMap::alias(DiaryEntry::class))->where('notable_id', $order->id)->firstOrFail();
        $this->assertTrue(str_ends_with((string) $note->subject, OrderMailTag::for($order)));
    }
}
