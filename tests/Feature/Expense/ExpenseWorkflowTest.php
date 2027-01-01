<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExpenseWorkflowTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Expense;

use App\Enums\Expense\ExpenseStatus;
use App\Models\Platform\User;
use App\Models\Travel\{Expense, ExpenseCategory};
use App\Notifications\Expense\{ExpenseDecidedNotification, ExpenseSubmittedNotification};
use App\Services\Expense\ExpenseService;
use App\Support\Tz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

class ExpenseWorkflowTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $user;

    private User $admin;

    private ExpenseCategory $category;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->category = ExpenseCategory::factory()->create(['organization_id' => $this->organization->id]);

        Notification::fake();
    }

    public function test_index_renders(): void {
        $this->actingAs($this->user);
        $this->get(route('expenses.index'))->assertOk();
    }

    public function test_create_stores_expense_as_draft(): void {
        $this->actingAs($this->user);

        $service = app(ExpenseService::class);
        $expense = $service->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $this->category->id,
            'date' => Tz::today()->toDateString(),
            'vendor' => 'Restaurant Müller',
            'description' => 'Geschäftsessen',
            'payment_method' => \App\Enums\Expense\PaymentMethod::PrivatePaid->value,
            'amount_net' => '100.00',
            'tax_rate' => '19.00',
        ]);

        $this->assertSame(ExpenseStatus::Draft, $expense->status);
        $this->assertEquals(19.00, $expense->tax_amount?->toFloat());
        $this->assertEquals(119.00, $expense->amount_gross?->toFloat());
    }

    /**
     * Wertobjekt-Audit 2026-09-19: (string) auf dem Percentage-Default der Kategorie
     * ergab „7.00 %" — der Cast las es als null (Netto = Brutto), MariaDB strict
     * lehnte den Rohwert in der DECIMAL-Spalte ab.
     */
    public function test_tax_rate_falls_back_to_the_category_default(): void {
        $this->actingAs($this->user);
        $this->category->update(['default_tax_rate' => '7.00']);

        $expense = app(ExpenseService::class)->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $this->category->id,
            'date' => Tz::today()->toDateString(),
            'vendor' => 'Buchhandlung',
            'description' => 'Fachbuch',
            'payment_method' => \App\Enums\Expense\PaymentMethod::PrivatePaid->value,
            'amount_gross' => '107.00',
        ]);

        $expense->refresh();
        $this->assertSame('7.00', $expense->tax_rate?->getNumericValue());
        $this->assertEquals(100.00, $expense->amount_net?->toFloat());
    }

    public function test_submit_changes_status_and_sends_notification(): void {
        $expense = Expense::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $this->category->id,
        ]);

        app(ExpenseService::class)->submitForApproval($expense);

        $this->assertSame(ExpenseStatus::Pending, $expense->fresh()?->status);
        Notification::assertSentTo($this->admin, ExpenseSubmittedNotification::class);
    }

    /** Vollscan 2026-10-21: genehmigte, noch nicht erstattete Spesen lassen sich stornieren; davor bleibt Löschen. */
    public function test_approved_expense_can_be_cancelled_from_the_list(): void {
        // Datum fest im laufenden Monat: die Liste filtert nach Zeitraum, die Factory würfelt 30 Tage zurück.
        $expense = Expense::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $this->category->id,
            'date' => Tz::today(),
        ]);
        app(ExpenseService::class)->submitForApproval($expense);
        $this->actingAs($this->user)->get(route('expenses.index'))->assertOk()
            ->assertDontSee(route('expenses.cancel', $expense), false);
        app(ExpenseService::class)->approve($expense->fresh(), $this->admin);

        $this->actingAs($this->user)->get(route('expenses.index'))->assertOk()
            ->assertSee(route('expenses.cancel', $expense), false);
        $this->post(route('expenses.cancel', $expense))->assertRedirect();
        $this->assertSame(ExpenseStatus::Cancelled, $expense->fresh()?->status);
    }

    public function test_approve_sets_status_and_decided_metadata(): void {
        $expense = Expense::factory()->pending()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $this->category->id,
        ]);

        $approved = app(ExpenseService::class)->approve($expense, $this->admin);

        $this->assertSame(ExpenseStatus::Approved, $approved->status);
        $this->assertSame($this->admin->id, $approved->decided_by);
        $this->assertNotNull($approved->decided_at);
        Notification::assertSentTo($this->user, ExpenseDecidedNotification::class);
    }

    public function test_reject_stores_reason(): void {
        $expense = Expense::factory()->pending()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $this->category->id,
        ]);

        $rejected = app(ExpenseService::class)->reject($expense, $this->admin, 'Beleg fehlt');

        $this->assertSame(ExpenseStatus::Rejected, $rejected->status);
        $this->assertSame('Beleg fehlt', $rejected->reject_reason);
    }

    public function test_mark_reimbursed_sets_timestamp_and_reference(): void {
        $expense = Expense::factory()->approved()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $this->category->id,
        ]);

        $reimbursed = app(ExpenseService::class)->markReimbursed($expense, 'TX-2026-001');

        $this->assertSame(ExpenseStatus::Reimbursed, $reimbursed->status);
        $this->assertNotNull($reimbursed->reimbursed_at);
        $this->assertSame('TX-2026-001', $reimbursed->reimbursement_reference);
    }

    public function test_owner_cannot_edit_after_approval(): void {
        $expense = Expense::factory()->approved()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $this->category->id,
        ]);

        $this->actingAs($this->user)
            ->get(route('expenses.edit', $expense))
            ->assertForbidden();
    }

    public function test_other_user_cannot_view_expense(): void {
        $other = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $expense = Expense::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $this->category->id,
        ]);

        $this->actingAs($other)
            ->get(route('expenses.edit', $expense))
            ->assertForbidden();
    }

    /** MVP-1619 (H1-04): Belegpflicht der Kategorie wirkt beim Einreichen, nicht beim Speichern. */
    public function test_category_requiring_a_receipt_blocks_submission_until_one_is_attached(): void {
        $category = ExpenseCategory::factory()->create(['organization_id' => $this->organization->id, 'requires_receipt' => true]);
        $expense = Expense::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $category->id,
        ]);

        $this->actingAs($this->user)
            ->post(route('expenses.submit', $expense))
            ->assertRedirect()
            ->assertSessionHas('warning')
            ->assertSessionHas('open_dialog', route('expenses.receipt', $expense));
        $this->assertSame(ExpenseStatus::Draft, $expense->fresh()?->status);

        app(\App\Services\Attachments\FileAttacher::class)->storeContent($expense, '%PDF-1.4 Beleg', 'beleg.pdf', 'application/pdf', $this->user->id);

        $this->actingAs($this->user)->post(route('expenses.submit', $expense))->assertSessionHas('success');
        $this->assertSame(ExpenseStatus::Pending, $expense->fresh()?->status);
    }

    public function test_saving_with_submit_keeps_the_draft_when_the_receipt_is_missing(): void {
        $category = ExpenseCategory::factory()->create(['organization_id' => $this->organization->id, 'requires_receipt' => true]);

        $this->actingAs($this->user)->post(route('expenses.store'), [
            'date' => Tz::today()->toDateString(),
            'expense_category_id' => $category->sqid,
            'description' => 'Parkhaus',
            'payment_method' => \App\Enums\Expense\PaymentMethod::PrivatePaid->value,
            'amount_gross' => '12.00',
            'currency' => 'EUR',
            'submit_after_save' => '1',
        ])->assertSessionHas('warning');

        $expense = Expense::query()->where('user_id', $this->user->id)->latest('id')->firstOrFail();
        $this->assertSame(ExpenseStatus::Draft, $expense->status);
    }

    /** MVP-1932: Einreichen nur aus Entwurf oder nach Ablehnung, auch für Admins. */
    public function test_only_drafts_and_rejected_expenses_can_be_submitted(): void {
        $make = fn (User $owner, ExpenseStatus $status): Expense => Expense::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $owner->id,
            'expense_category_id' => $this->category->id,
            'date' => Tz::today(),
            'status' => $status,
        ]);

        foreach ([$this->user, $this->admin] as $actor) {
            foreach ([ExpenseStatus::Pending, ExpenseStatus::Approved, ExpenseStatus::Reimbursed, ExpenseStatus::Invoiced, ExpenseStatus::Cancelled] as $status) {
                $expense = $make($actor, $status);
                $this->actingAs($actor)->post(route('expenses.submit', $expense))->assertForbidden();
                $this->actingAs($actor)->get(route('expenses.index'))->assertOk()
                    ->assertDontSee(route('expenses.submit', $expense), false);
                $this->assertSame($status, $expense->refresh()->status);
            }

            foreach ([ExpenseStatus::Draft, ExpenseStatus::Rejected] as $status) {
                $expense = $make($actor, $status);
                $this->actingAs($actor)->get(route('expenses.index'))->assertSee(route('expenses.submit', $expense), false);
                $this->actingAs($actor)->post(route('expenses.submit', $expense))->assertSessionHas('success');
                $this->assertSame(ExpenseStatus::Pending, $expense->refresh()->status);
            }
        }

        $approved = $make($this->user, ExpenseStatus::Approved);
        try {
            app(ExpenseService::class)->submitForApproval($approved);
            $this->fail('Eine genehmigte Spese darf nicht erneut eingereicht werden.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame([(string) __('expenses.error.not_submittable', ['status' => $approved->status->label()])], $e->errors()['status'] ?? null);
        }
        $this->assertSame(ExpenseStatus::Approved, $approved->refresh()->status);
    }

    /** MVP-1932: Das Häkchen im Formular einer abgelehnten Spese reichte bisher nichts ein. */
    public function test_saving_a_rejected_expense_with_the_checkbox_submits_it_again(): void {
        $expense = Expense::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $this->category->id,
            'status' => ExpenseStatus::Rejected,
            'reject_reason' => 'Beleg unleserlich',
        ]);

        $this->actingAs($this->user)->put(route('expenses.update', $expense), [
            'date' => $expense->date->toDateString(),
            'expense_category_id' => $this->category->sqid,
            'description' => 'Parkhaus',
            'payment_method' => \App\Enums\Expense\PaymentMethod::PrivatePaid->value,
            'amount_gross' => '12.00',
            'currency' => 'EUR',
            'submit_after_save' => '1',
        ])->assertSessionHas('success');

        $expense->refresh();
        $this->assertSame([ExpenseStatus::Pending, null], [$expense->status, $expense->reject_reason]);
    }

    public function test_category_without_receipt_duty_submits_without_attachment(): void {
        $expense = Expense::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => $this->category->id,
        ]);

        app(ExpenseService::class)->submitForApproval($expense);

        $this->assertSame(ExpenseStatus::Pending, $expense->fresh()?->status);
    }

    public function test_editing_the_gross_amount_of_an_expense_is_kept(): void {
        $this->actingAs($this->user);
        $base = ['organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'expense_category_id' => $this->category->id,
            'date' => Tz::today()->toDateString(), 'description' => 'Bahnfahrt', 'payment_method' => \App\Enums\Expense\PaymentMethod::PrivatePaid->value, 'tax_rate' => '19.00'];
        $expense = app(ExpenseService::class)->create($base + ['amount_gross' => '50.00']);
        $this->assertSame('42.02', $expense->amount_net?->getAmount());

        // Formular wie vorbelegt: Netto steht drin, geändert wird nur das Brutto.
        $this->put(route('expenses.update', $expense), ['date' => $expense->date->toDateString(), 'expense_category_id' => $this->category->sqid,
            'description' => 'Bahnfahrt', 'payment_method' => 'private_paid', 'currency' => 'EUR', 'amount_gross' => '60.00', 'tax_rate' => '19.00', 'amount_net' => '42.02']);

        $this->assertSame('60.00', $expense->refresh()->amount_gross?->getAmount());
    }

    public function test_an_expense_entered_as_gross_keeps_its_receipt_amount(): void {
        $this->actingAs($this->user);
        $receipt = app(ExpenseService::class)->create(['organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'expense_category_id' => $this->category->id,
            'date' => Tz::today()->toDateString(), 'description' => 'Porto', 'payment_method' => \App\Enums\Expense\PaymentMethod::PrivatePaid->value, 'tax_rate' => '19.00', 'amount_gross' => '10.05']);

        $this->assertSame('10.05', $receipt->amount_gross?->getAmount());
    }

    public function test_changing_only_the_tax_rate_keeps_the_receipt_amount(): void {
        $expense = $this->receipt('119.00');

        $this->saveForm($expense, ['tax_rate' => '7.00']);

        $expense->refresh();
        $this->assertSame('119.00', $expense->amount_gross?->getAmount());
        $this->assertSame('111.21', $expense->amount_net?->getAmount());
        $this->assertSame('7.79', $expense->tax_amount?->getAmount());
    }

    public function test_changing_only_the_net_amount_moves_the_gross_amount(): void {
        $expense = $this->receipt('119.00');

        $this->saveForm($expense, ['amount_net' => '200.00']);

        $expense->refresh();
        $this->assertSame('238.00', $expense->amount_gross?->getAmount());
        $this->assertSame('38.00', $expense->tax_amount?->getAmount());
    }

    public function test_a_net_amount_that_contradicts_the_new_receipt_amount_is_recalculated(): void {
        $expense = $this->receipt('119.00');

        $this->saveForm($expense, ['amount_gross' => '60.00', 'amount_net' => '10.00']);

        $expense->refresh();
        $this->assertSame('60.00', $expense->amount_gross?->getAmount());
        $this->assertSame('50.42', $expense->amount_net?->getAmount());
        $this->assertSame('9.58', $expense->tax_amount?->getAmount());
    }

    public function test_an_emptied_net_field_is_calculated_from_the_receipt_amount(): void {
        $expense = $this->receipt('119.00');

        $this->saveForm($expense, ['amount_net' => '']);

        $expense->refresh();
        $this->assertSame('119.00', $expense->amount_gross?->getAmount());
        $this->assertSame('100.00', $expense->amount_net?->getAmount());
    }

    public function test_net_and_tax_always_add_up_to_the_receipt_amount(): void {
        foreach (['19.00', '7.00'] as $rate) {
            foreach (['0.99', '10.05', '33.33', '100.01', '1234.56'] as $gross) {
                $expense = $this->receipt($gross, $rate);

                $this->assertSame($gross, $expense->amount_gross?->getAmount(), "Brutto {$gross} bei {$rate} %");
                $this->assertTrue($expense->amount_net->plus($expense->tax_amount)->equals($expense->amount_gross), "Netto + Steuer bei {$gross} und {$rate} %");
            }
        }
    }

    private function receipt(string $gross, string $rate = '19.00'): Expense {
        $this->actingAs($this->user);

        return app(ExpenseService::class)->create(['organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'expense_category_id' => $this->category->id,
            'date' => Tz::today()->toDateString(), 'description' => 'Bahnfahrt', 'payment_method' => \App\Enums\Expense\PaymentMethod::PrivatePaid->value, 'tax_rate' => $rate, 'amount_gross' => $gross]);
    }

    /**
     * Sendet das Formular so, wie es vorbelegt ist: Brutto, Netto und Satz stehen immer drin.
     *
     * @param  array<string, string>  $changed
     */
    private function saveForm(Expense $expense, array $changed): void {
        $this->put(route('expenses.update', $expense), $changed + ['date' => $expense->date->toDateString(), 'expense_category_id' => $this->category->sqid,
            'description' => 'Bahnfahrt', 'payment_method' => 'private_paid', 'currency' => 'EUR', 'amount_gross' => $expense->amount_gross->getAmount(),
            'amount_net' => $expense->amount_net->getAmount(), 'tax_rate' => '19.00'])->assertSessionHasNoErrors();
    }
}
