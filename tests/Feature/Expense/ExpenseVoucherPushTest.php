<?php
/*
 * Created on   : Tue Aug 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExpenseVoucherPushTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Expense;

use App\Enums\Expense\{ExpenseStatus, PaymentMethod};
use App\Models\Platform\{PluginSetting, User};
use App\Models\Travel\{Expense, ExpenseCategory};
use App\Plugins\Lexoffice\LexofficePlugin;
use App\Plugins\Lexoffice\Models\LexofficeVoucher;
use App\Plugins\Lexoffice\Services\LexofficeExpenseLinkProvider;
use App\Plugins\PluginManager;
use App\Services\Billing\NullExpenseLinkProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithOrganization;
use Tests\Support\FakePluginHttp;
use Tests\TestCase;

/**
 * Aktiver Auslagen-Belegpush (Feature 106).
 *
 * Kern der Prüfung: **Der Push ist terminal** — nur genehmigte Auslagen, ohne
 * Kategorie-Zuordnung kein Push, ein zweiter Klick erzeugt keinen zweiten
 * Beleg, und die entstandene Verknüpfung lässt sich nicht lösen.
 */
final class ExpenseVoucherPushTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    private ExpenseCategory $category;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->organization->id);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);

        PluginSetting::query()->create([
            'organization_id' => $this->organization->id,
            'plugin_id' => LexofficePlugin::ID,
            'enabled' => true,
            'settings' => ['api_key' => 'test-key'],
        ]);

        $this->category = ExpenseCategory::query()->create([
            'organization_id' => $this->organization->id,
            'slug' => 'fuel',
            'label' => 'Kraftstoff',
            'color' => 'primary',
            'accounting_category_id' => 'cat-uuid-1',
        ]);
    }

    private function expense(string $status = 'approved', ?int $categoryId = null): Expense {
        return Expense::query()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->admin->id,
            'expense_category_id' => $categoryId ?? $this->category->id,
            'date' => '2026-08-10',
            'vendor' => 'Tankstelle Nord',
            'description' => 'Diesel Firmenwagen',
            'payment_method' => PaymentMethod::PrivatePaid->value,
            'currency' => 'EUR',
            'amount_net' => '50.00',
            'tax_rate' => '19.00',
            'tax_amount' => '9.50',
            'amount_gross' => '59.50',
            'status' => $status,
        ]);
    }

    private function fakeCreate(): FakePluginHttp {
        return FakePluginHttp::fake([
            'https://api.lexware.io/v1/vouchers*' => FakePluginHttp::response([
                'id' => 'voucher-new-1',
                'resourceUri' => 'https://api.lexware.io/v1/vouchers/voucher-new-1',
            ], 200),
        ]);
    }

    public function test_push_creates_the_voucher_and_links_it(): void {
        $this->fakeCreate();
        $expense = $this->expense();

        $this->actingAs($this->admin)
            ->post(route('expenses.push-voucher', $expense))
            ->assertRedirect();

        $voucher = LexofficeVoucher::query()->firstOrFail();
        $this->assertSame('voucher-new-1', $voucher->external_id);
        $this->assertSame('purchaseinvoice', $voucher->voucher_type);
        // Bis MVP-1112 schrieb der Push `total_gross`, das die Spiegeltabelle nicht kennt.
        $this->assertSame('59.50', $voucher->total_amount?->getAmount());

        // Die Verknüpfung trägt das pushed-Kennzeichen: aktiver Push, keine
        // nachträgliche Zuordnung.
        $this->assertNotNull(app(LexofficeExpenseLinkProvider::class)->voucherFor($expense));
        $this->assertTrue(app(LexofficeExpenseLinkProvider::class)->wasPushed($expense));
    }

    /**
     * Die Quittung hängt am Beleg (`vouchers/{id}/files`). `POST /files` mit
     * `type=voucher` legte bis MVP-1112 einen zweiten Beleg an. Scheitert der
     * Anhang, holt der nächste Klick nur die Datei nach.
     */
    public function test_push_attaches_the_receipt_and_retries_only_the_file(): void {
        Storage::fake('local');
        $uploads = 0;
        $http = FakePluginHttp::fake([
            'https://api.lexware.io/v1/vouchers/*/files' => function () use (&$uploads): \GuzzleHttp\Psr7\Response {
                return ++$uploads === 1 ? FakePluginHttp::response(['message' => 'kaputt'], 400) : FakePluginHttp::response(['id' => 'file-1'], 202);
            },
            'https://api.lexware.io/v1/vouchers' => FakePluginHttp::response(['id' => 'voucher-new-1', 'resourceUri' => 'https://api.lexware.io/v1/vouchers/voucher-new-1'], 201),
        ]);
        $expense = $this->expense();
        Storage::disk('local')->put('attachments/quittung.pdf', '%PDF-1.4 Quittung');
        $expense->attachments()->create([
            'organization_id' => $this->organization->id, 'user_id' => $this->admin->id, 'disk' => 'local',
            'path' => 'attachments/quittung.pdf', 'original_name' => 'quittung.pdf', 'mime' => 'application/pdf', 'size' => 17,
        ]);
        $push = app(LexofficeExpenseLinkProvider::class);

        // Der Beleg steht: kein „es wurde kein Beleg angelegt“, sondern der Hinweis auf die fehlende Datei.
        $this->actingAs($this->admin)->post(route('expenses.push-voucher', $expense))
            ->assertSessionHas('success')
            ->assertSessionHas('warning', __('expenses.receipt.files_pending'));
        $this->assertSame(1, LexofficeVoucher::query()->count());
        $this->assertFalse($push->referenceFor($expense)?->payload['files_attached']);
        $this->actingAs($this->admin)->get(route('expenses.receipt', $expense))->assertOk()->assertSee(__('expenses.receipt.files_retry'));

        $this->actingAs($this->admin)->post(route('expenses.push-voucher', $expense))->assertSessionHas('success')->assertSessionMissing('warning');
        $this->assertSame(1, $expense->auditLogs()->where('event', 'expense.voucher_pushed')->count());

        $this->assertSame(2, $uploads);
        $this->assertTrue($push->referenceFor($expense)?->payload['files_attached']);
        $creates = array_filter($http->recorded(), static fn (array $call): bool => $call['request']->getMethod() === 'POST' && str_ends_with($call['request']->getUri()->getPath(), '/vouchers'));
        $this->assertCount(1, $creates);
        $http->assertNotSent(static fn ($request): bool => str_ends_with($request->getUri()->getPath(), '/v1/files'));
    }

    /** Was Lexware wegen Format oder Größe nie annimmt, wird genannt statt endlos wiederholt. */
    public function test_files_lexware_does_not_accept_are_named(): void {
        Storage::fake('local');
        $http = FakePluginHttp::fake([
            'https://api.lexware.io/v1/vouchers/*/files' => FakePluginHttp::response(['id' => 'file-1'], 202),
            'https://api.lexware.io/v1/vouchers' => FakePluginHttp::response(['id' => 'voucher-new-1', 'resourceUri' => 'https://api.lexware.io/v1/vouchers/voucher-new-1'], 201),
        ]);
        $expense = $this->expense();
        foreach (['quittung.pdf' => '%PDF-1.4 Quittung', 'foto.gif' => 'GIF89a', 'scan.pdf' => '%PDF-1.4 ' . str_repeat('x', 5 * 1024 * 1024)] as $name => $content) {
            Storage::disk('local')->put('attachments/' . $name, $content);
            $expense->attachments()->create([
                'organization_id' => $this->organization->id, 'user_id' => $this->admin->id, 'disk' => 'local',
                'path' => 'attachments/' . $name, 'original_name' => $name, 'mime' => 'application/octet-stream', 'size' => strlen($content),
            ]);
            // Anhänge kommen neueste zuerst; ohne Abstand entschiede der Sekundenwechsel über die Reihenfolge.
            $this->travel(1)->minutes();
        }

        $this->actingAs($this->admin)->post(route('expenses.push-voucher', $expense))
            ->assertSessionHas('success')
            ->assertSessionHas('warning', __('expenses.receipt.files_rejected', ['files' => 'scan.pdf, foto.gif']));

        $uploads = array_filter($http->recorded(), static fn (array $call): bool => str_ends_with($call['request']->getUri()->getPath(), '/files'));
        $this->assertCount(1, $uploads);
        $this->actingAs($this->admin)->get(route('expenses.receipt', $expense))->assertOk()->assertSee('scan.pdf, foto.gif')->assertDontSee(__('expenses.receipt.files_retry'));
    }

    /** Nur eine Absage belegt, dass kein Beleg entstanden ist; nach einem Serverfehler ist es offen. */
    public function test_message_tells_a_refusal_from_an_unclear_outcome(): void {
        $expense = $this->expense();
        foreach ([400 => __('Die Übergabe an die Buchhaltung ist fehlgeschlagen — es wurde kein Beleg angelegt.'), 500 => __('expenses.receipt.push_unclear')] as $status => $message) {
            FakePluginHttp::fake(['https://api.lexware.io/v1/vouchers' => FakePluginHttp::response(['message' => 'nein'], $status)]);
            $this->actingAs($this->admin)->post(route('expenses.push-voucher', $expense))->assertSessionHas('error', $message);
        }
        $this->assertSame(0, LexofficeVoucher::query()->count());
    }

    /** Der zweite Klick findet den Beleg des ersten — kein zweiter Beleg. */
    public function test_push_is_idempotent(): void {
        $this->fakeCreate();
        $expense = $this->expense();
        $push = app(LexofficeExpenseLinkProvider::class);

        $first = $push->pushVoucher($expense);
        $second = $push->pushVoucher($expense);

        $this->assertSame($first->externalId, $second->externalId);
        $this->assertSame(1, LexofficeVoucher::query()->count());
    }

    // ── Korrektur per Gegenbeleg (MVP-802) ─────────────────────────────

    private function fakePushAndCounter(): FakePluginHttp {
        return FakePluginHttp::fake([
            'https://api.lexware.io/v1/vouchers*' => [
                FakePluginHttp::response(['id' => 'voucher-new-1', 'resourceUri' => 'https://api.lexware.io/v1/vouchers/voucher-new-1'], 200),
                FakePluginHttp::response(['id' => 'voucher-counter-1', 'resourceUri' => 'https://api.lexware.io/v1/vouchers/voucher-counter-1'], 200),
            ],
        ]);
    }

    public function test_correction_pushes_a_credit_note_and_creates_a_linked_draft(): void {
        $http = $this->fakePushAndCounter();
        $expense = $this->expense();
        app(LexofficeExpenseLinkProvider::class)->pushVoucher($expense);

        $this->actingAs($this->admin)
            ->post(route('expenses.correct', $expense), ['correction_reason' => 'Betrag falsch abgelesen'])
            ->assertRedirect(route('expenses.index'))
            ->assertSessionHas('success');

        $counter = LexofficeVoucher::query()->where('external_id', 'voucher-counter-1')->sole();
        $this->assertSame('purchasecreditnote', $counter->voucher_type);
        // Der Belegtyp muss im Request stehen: Bis MVP-802 schrieb der Mapper `voucherType`,
        // das die SDK-Entität verwarf — Push und Gegenbeleg gingen ohne Typ hinaus.
        $http->assertSent(fn ($request): bool => str_contains((string) $request->getBody(), '"type":"purchaseinvoice"'));
        $http->assertSent(fn ($request): bool => str_contains((string) $request->getBody(), '"type":"purchasecreditnote"')
            && str_contains((string) $request->getBody(), 'Betrag falsch abgelesen'));

        // Genehmigt, aber nicht erstattet: das Original wird storniert, sonst würden beide ausgezahlt.
        $this->assertSame(ExpenseStatus::Cancelled, $expense->fresh()?->status);
        $draft = Expense::query()->where('corrects_expense_id', $expense->id)->sole();
        $this->assertSame(ExpenseStatus::Draft, $draft->status);
        $this->assertSame('59.50', $draft->amount_gross?->getAmount());
        $this->assertSame('Betrag falsch abgelesen', $draft->correction_reason);
        $this->assertSame(1, $expense->auditLogs()->where('event', 'expense.corrected')->count());

        // Doppelt abgeschickt: kein zweiter Gegenbeleg, keine zweite Korrektur.
        $this->actingAs($this->admin)->post(route('expenses.correct', $expense), ['correction_reason' => 'Betrag falsch abgelesen']);
        $this->assertSame(1, Expense::query()->where('corrects_expense_id', $expense->id)->count());
        $this->assertSame(2, LexofficeVoucher::query()->count());
    }

    public function test_expense_that_was_not_pushed_is_not_corrected_by_counter_voucher(): void {
        $this->fakePushAndCounter();
        $expense = $this->expense();

        $this->actingAs($this->admin)
            ->post(route('expenses.correct', $expense), ['correction_reason' => 'Irrtum beim Erfassen'])
            ->assertSessionHas('error');

        $this->assertSame(0, Expense::query()->where('corrects_expense_id', $expense->id)->count());
        $this->assertSame(0, LexofficeVoucher::query()->count());
    }

    public function test_reimbursed_original_keeps_its_status_and_the_draft_warns(): void {
        $this->fakePushAndCounter();
        $expense = $this->expense();
        app(LexofficeExpenseLinkProvider::class)->pushVoucher($expense);
        $expense->forceFill(['status' => ExpenseStatus::Reimbursed->value, 'reimbursed_at' => now()])->save();

        $this->actingAs($this->admin)->post(route('expenses.correct', $expense), ['correction_reason' => 'Falsche Kategorie'])->assertRedirect();

        $this->assertSame(ExpenseStatus::Reimbursed, $expense->fresh()?->status);
        $draft = Expense::query()->where('corrects_expense_id', $expense->id)->sole();
        $this->actingAs($this->admin)->get(route('expenses.edit', $draft))
            ->assertOk()
            ->assertSee(__('Die ursprüngliche Auslage wurde bereits erstattet — bei der Erstattung dieser Korrektur nur die Differenz auszahlen.'));
        $this->actingAs($this->admin)->get(route('expenses.receipt', $expense))
            ->assertOk()
            ->assertSee(__('Gegenbeleg übergeben'));
    }

    /** Der Push ist unwiderruflich — die Freigabe steht davor. */
    public function test_unapproved_expense_is_refused(): void {
        $this->fakeCreate();
        $expense = $this->expense(ExpenseStatus::Draft->value);

        $this->expectException(\RuntimeException::class);
        app(LexofficeExpenseLinkProvider::class)->pushVoucher($expense);
    }

    /** Ohne Kategorie-Zuordnung kein Push — Fehlermeldung statt Rateweg. */
    public function test_missing_category_mapping_is_refused(): void {
        $this->fakeCreate();
        $bare = ExpenseCategory::query()->create([
            'organization_id' => $this->organization->id,
            'slug' => 'misc',
            'label' => 'Sonstiges',
            'color' => 'neutral',
        ]);
        $expense = $this->expense(categoryId: (int) $bare->id);

        $this->expectException(\RuntimeException::class);
        app(LexofficeExpenseLinkProvider::class)->pushVoucher($expense);
    }

    /** Der Beleg existiert unwiderruflich — die Verknüpfung bleibt. */
    public function test_pushed_link_cannot_be_removed(): void {
        $this->fakeCreate();
        $expense = $this->expense();
        app(LexofficeExpenseLinkProvider::class)->pushVoucher($expense);

        $this->actingAs($this->admin)
            ->delete(route('expenses.unlink-voucher', $expense))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNotNull(app(LexofficeExpenseLinkProvider::class)->voucherFor($expense));
    }

    /**
     * Ohne angebundene Buchhaltung greift der {@see NullExpenseLinkProvider}
     * (Vollscan 2026-08-23, B9): keine Vorschläge, kein Push — und der Dialog
     * sagt das klar, statt „kein passender Beleg gefunden" vorzutäuschen.
     */
    public function test_without_accounting_plugin_the_null_provider_answers(): void {
        PluginSetting::query()->where('plugin_id', LexofficePlugin::ID)->update(['enabled' => false]);
        app(PluginManager::class)->flushRuntimeCaches();
        $expense = $this->expense();

        $this->actingAs($this->admin)
            ->get(route('expenses.receipt', $expense))
            ->assertOk()
            ->assertSee(__('expenses.receipt.no_provider'));

        $this->actingAs($this->admin)
            ->post(route('expenses.push-voucher', $expense))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, LexofficeVoucher::query()->count(), 'Ohne Provider entsteht kein Beleg.');
    }

    /** Der Null-Provider antwortet leer statt zu raten. */
    public function test_null_provider_offers_nothing(): void {
        $provider = new NullExpenseLinkProvider();
        $expense = $this->expense();

        $this->assertFalse($provider->isAvailable());
        $this->assertNull($provider->label());
        $this->assertNull($provider->voucherFor($expense));
        $this->assertTrue($provider->suggestionsFor($expense)->isEmpty());
        $this->assertFalse($provider->canPush($expense));
        $this->assertFalse($provider->wasPushed($expense));

        $this->expectException(\RuntimeException::class);
        $provider->pushVoucher($expense);
    }

    /** Mit aktiviertem Plugin trägt der Lexoffice-Provider — kein Null-Hinweis. */
    public function test_enabled_plugin_keeps_the_lexoffice_provider(): void {
        $expense = $this->expense();

        $this->actingAs($this->admin)
            ->get(route('expenses.receipt', $expense))
            ->assertOk()
            ->assertDontSee(__('expenses.receipt.no_provider'));
    }

    /** Eine bloß ZUGEORDNETE Verknüpfung (MVP-551) bleibt dagegen lösbar. */
    public function test_manually_linked_voucher_can_still_be_unlinked(): void {
        $expense = $this->expense();
        $voucher = LexofficeVoucher::query()->create([
            'organization_id' => $this->organization->id,
            'external_id' => 'voucher-manual',
            'voucher_type' => 'purchaseinvoice',
            'currency' => 'EUR',
        ]);
        app(LexofficeExpenseLinkProvider::class)->link($expense, (string) $voucher->sqid);

        $this->actingAs($this->admin)
            ->delete(route('expenses.unlink-voucher', $expense))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull(app(LexofficeExpenseLinkProvider::class)->voucherFor($expense));
    }
}
