<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextBlockControllerTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Invoicing;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Models\Invoicing\{InvoiceMailTemplate, TextBlock};
use App\Models\Platform\{Organization, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Feature 186 (MVP-2007/2008): Pflege der Textbausteine, feste Platzhalter, Vorschau. */
final class TextBlockControllerTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $user;

    protected function setUp(): void {
        parent::setUp();
        $this->org = Organization::factory()->create(['locale' => 'de']);
        app()->instance('currentOrganization', $this->org);
        $this->user = User::factory()->buchhaltung()->create(['organization_id' => $this->org->id]);
        $this->actingAs($this->user);
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array {
        return array_replace([
            'name' => 'Angebot: Einleitung',
            'key' => '',
            'slot' => 'intro',
            'document_kinds' => ['quote'],
            'texts' => ['de' => "{{salutation}},\r\nwir bieten an:", 'en' => 'We offer:'],
            'is_default' => '1',
            'is_active' => '1',
            'sort_order' => '10',
        ], $overrides);
    }

    public function test_accounting_creates_edits_and_removes_a_block(): void {
        $this->get(route('settings.hub'))->assertOk()->assertSee(route('admin.text-blocks.index'));
        $this->get(route('admin.text-blocks.index'))->assertOk()->assertSee(__('textblocks.empty_hint'));
        $this->get(route('admin.text-blocks.create'))->assertOk()->assertSee('<code>&#123;&#123;salutation&#125;&#125;</code>', false);

        $this->post(route('admin.text-blocks.store'), $this->payload())->assertSessionHasNoErrors()->assertRedirect();
        $block = TextBlock::query()->sole();
        $this->assertSame('angebot_einleitung', $block->key, 'Ohne Eingabe entsteht der Schlüssel aus dem Namen.');
        $this->assertSame($this->org->id, $block->organization_id);
        $this->assertSame("{{salutation}},\nwir bieten an:", $block->texts['de']);
        $this->assertTrue($block->is_default);

        $this->put(route('admin.text-blocks.update', $block), [])->assertStatus(405);
        $this->patch(route('admin.text-blocks.update', $block), $this->payload(['key' => 'anderer', 'name' => 'Begrüßung', 'texts' => ['de' => 'Neu']]))->assertSessionHasNoErrors();
        $block->refresh();
        $this->assertSame(['angebot_einleitung', 'Begrüßung', ['de' => 'Neu']], [$block->key, $block->name, $block->texts]);

        $this->get(route('admin.text-blocks.index', ['document' => 'quote', 'slot' => 'intro', 'q' => 'einleitung']))->assertOk()->assertSee('Begrüßung');
        $this->get(route('admin.text-blocks.index', ['document' => 'invoice']))->assertOk()->assertDontSee('Begrüßung');

        $this->post(route('admin.text-blocks.toggle', $block))->assertRedirect();
        $this->assertFalse($block->refresh()->is_active);

        $this->delete(route('admin.text-blocks.destroy', $block))->assertRedirect();
        $this->assertSame(0, TextBlock::query()->count());
    }

    public function test_second_block_of_the_same_name_gets_its_own_key(): void {
        $this->post(route('admin.text-blocks.store'), $this->payload())->assertSessionHasNoErrors();
        $this->post(route('admin.text-blocks.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertCount(2, TextBlock::query()->pluck('key')->unique());

        $this->post(route('admin.text-blocks.store'), $this->payload(['key' => 'angebot_einleitung']))->assertSessionHasErrors('key');
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalid(): array {
        return [
            'unbekannter Platzhalter' => [['texts' => ['de' => 'Zahlbar bis {{due_date}}']], 'texts.de'],
            'Platzhalter fehlt einer der Belegarten' => [['document_kinds' => ['invoice', 'quote'], 'texts' => ['de' => '{{service_period}}']], 'texts.de'],
            'Position gibt es an der Belegart nicht' => [['slot' => 'line', 'document_kinds' => ['dunning'], 'texts' => ['de' => 'x']], 'document_kinds'],
            'kein Text' => [['texts' => ['de' => ' ', 'en' => '']], 'texts'],
            'keine Belegart' => [['document_kinds' => []], 'document_kinds'],
            'Schlüssel mit Sonderzeichen' => [['key' => 'Mein Schlüssel'], 'key'],
            'Positionstext zu lang' => [['slot' => 'line', 'texts' => ['de' => 'LANG']], 'texts.de'],
        ];
    }

    /** @param array<string, mixed> $overrides */
    #[DataProvider('invalid')]
    public function test_invalid_blocks_are_rejected(array $overrides, string $field): void {
        if (($overrides['texts']['de'] ?? '') === 'LANG') {
            $overrides['texts']['de'] = str_repeat('x', 501);
        }
        $this->post(route('admin.text-blocks.store'), $this->payload($overrides))->assertSessionHasErrors($field);
        $this->assertSame(0, TextBlock::query()->count());
    }

    public function test_block_named_in_a_mail_template_cannot_be_deleted(): void {
        $block = TextBlock::factory()->forSlot(TextBlockSlot::Mail, TextBlockDocument::Invoice, ['de' => 'Danke'])->create(['organization_id' => $this->org->id, 'key' => 'dank']);
        InvoiceMailTemplate::create(['organization_id' => $this->org->id, 'name' => 'Versand', 'document_kind' => 'invoice', 'subject' => 'S', 'body_html' => '<p>{{block:dank}}</p>', 'body_text' => 'x']);

        $this->delete(route('admin.text-blocks.destroy', $block))->assertSessionHas('error');
        $this->assertModelExists($block);
    }

    public function test_mail_template_names_only_existing_blocks(): void {
        TextBlock::factory()->forSlot(TextBlockSlot::Mail, TextBlockDocument::Invoice, ['de' => 'Danke'])->create(['organization_id' => $this->org->id, 'key' => 'dank']);
        $template = ['name' => 'Versand', 'document_kind' => 'invoice', 'subject' => 'Rechnung', 'body_html' => '<p>{{block:dank}}</p>', 'body_text' => '{{block:fehlt}}'];

        $this->get(route('admin.invoice-mail-templates.create'))->assertOk()->assertSee('block:dank');
        $this->post(route('admin.invoice-mail-templates.store'), $template)->assertSessionHasErrors('body_text')->assertSessionDoesntHaveErrors('body_html');
        $this->post(route('admin.invoice-mail-templates.store'), ['body_text' => '{{ block:dank }}'] + $template)->assertSessionHasNoErrors();
    }

    public function test_preview_fills_sample_values_in_each_language(): void {
        $block = TextBlock::factory()->forSlot(TextBlockSlot::Terms, TextBlockDocument::Quote, ['de' => 'Zahlbar in {{payment_terms_days}} Tagen', 'en' => 'Dear {{customer_name}}'])->create(['organization_id' => $this->org->id]);

        $this->get(route('admin.text-blocks.preview', $block))->assertOk()
            ->assertSee('Zahlbar in 14 Tagen')
            ->assertSee('Dear ' . __('textblocks.sample.customer', [], 'en'))
            ->assertDontSee('{{payment_terms_days}}');

        $pdf = $this->get(route('admin.text-blocks.preview-pdf', ['textBlock' => $block, 'document' => 'quote', 'locale' => 'en']));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $this->get(route('admin.text-blocks.preview-pdf', ['textBlock' => $block, 'document' => 'invoice']))->assertNotFound();
    }

    public function test_employees_and_other_organizations_stay_out(): void {
        $block = TextBlock::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs(User::factory()->create(['organization_id' => $this->org->id]));
        $this->get(route('admin.text-blocks.index'))->assertForbidden();
        $this->post(route('admin.text-blocks.store'), $this->payload())->assertForbidden();
        $this->delete(route('admin.text-blocks.destroy', $block))->assertForbidden();

        $other = Organization::factory()->create();
        app()->instance('currentOrganization', $other);
        $this->actingAs(User::factory()->buchhaltung()->create(['organization_id' => $other->id]));
        $this->get(route('admin.text-blocks.edit', $block))->assertNotFound();
        $this->get(route('admin.text-blocks.index'))->assertOk()->assertDontSee($block->name);
    }
}
