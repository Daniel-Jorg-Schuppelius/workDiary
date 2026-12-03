<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExpenseReceiptLockTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Expense;

use App\Enums\Expense\ExpenseStatus;
use App\Models\Attachments\Attachment;
use App\Models\Platform\User;
use App\Models\Travel\{Expense, ExpenseCategory, PerDiemTrip};
use App\Services\Attachments\FileAttacher;
use App\Services\Expense\ExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Notification, Storage};
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Belegpflicht der Spese über das Einreichen hinaus (MVP-1914): Der Pflichtbeleg
 * lässt sich nicht löschen, der Kategoriewechsel und die Genehmigung prüfen ihn.
 */
class ExpenseReceiptLockTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $user;

    private User $admin;

    private ExpenseCategory $required;

    private ExpenseCategory $free;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->user = User::factory()->user()->create(['organization_id' => $this->organization->id]);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->organization->id]);
        $this->required = ExpenseCategory::factory()->create(['organization_id' => $this->organization->id, 'requires_receipt' => true]);
        $this->free = ExpenseCategory::factory()->create(['organization_id' => $this->organization->id, 'requires_receipt' => false]);
        Notification::fake();
        Storage::fake('local');
    }

    private function expense(ExpenseStatus $status, ?ExpenseCategory $category = null): Expense {
        return Expense::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'expense_category_id' => ($category ?? $this->required)->id,
            'status' => $status,
        ]);
    }

    private function receipt(Expense $expense, string $name = 'beleg.pdf'): Attachment {
        return app(FileAttacher::class)->storeContent($expense, '%PDF-1.4 Beleg', $name, 'application/pdf', $this->user->id);
    }

    public function test_the_last_required_receipt_cannot_be_deleted_after_submitting(): void {
        $expense = $this->expense(ExpenseStatus::Pending);
        $old = $this->receipt($expense);

        // Weder der Eigentümer noch der Admin.
        foreach ([$this->user, $this->admin] as $actor) {
            $this->actingAs($actor)->delete(route('attachments.destroy', $old))->assertForbidden();
            $this->actingAs($actor)->get(route('expenses.receipt', $expense))->assertOk()
                ->assertDontSee((string) __('Anhang löschen?'))
                ->assertSee((string) __('expenses.receipt.replace_hint'));
        }

        // Ersetzen: erst der neue, dann der alte.
        $this->receipt($expense, 'richtig.pdf');
        $this->actingAs($this->user)->delete(route('attachments.destroy', $old))->assertSessionHas('success');
        $this->assertSame(['richtig.pdf'], $expense->attachments()->pluck('original_name')->all());
    }

    /** Die API umging bisher jede Trägersperre. */
    public function test_the_api_respects_the_lock(): void {
        $expense = $this->expense(ExpenseStatus::Pending);
        $receipt = $this->receipt($expense);

        Sanctum::actingAs($this->admin, ['attachments:write']);
        $this->deleteJson(route('api.attachments.destroy', $receipt))->assertForbidden();

        $expense->forceFill(['status' => ExpenseStatus::Draft])->save();
        $this->deleteJson(route('api.attachments.destroy', $receipt))->assertOk();
    }

    public function test_a_draft_receipt_and_an_optional_one_stay_deletable(): void {
        $draft = $this->receipt($this->expense(ExpenseStatus::Draft));
        $optional = $this->receipt($this->expense(ExpenseStatus::Pending, $this->free));

        $this->actingAs($this->user)->delete(route('attachments.destroy', $draft))->assertSessionHas('success');
        $this->actingAs($this->user)->delete(route('attachments.destroy', $optional))->assertSessionHas('success');
        $this->assertSame(0, Attachment::query()->whereKey([$draft->id, $optional->id])->count());
    }

    public function test_no_receipt_can_be_deleted_after_the_decision(): void {
        foreach ([ExpenseStatus::Approved, ExpenseStatus::Reimbursed, ExpenseStatus::Invoiced] as $status) {
            $expense = $this->expense($status, $this->free);
            $first = $this->receipt($expense);
            $this->receipt($expense, 'zweiter.pdf');

            $this->actingAs($this->user)->delete(route('attachments.destroy', $first))->assertForbidden();
            $this->actingAs($this->admin)->delete(route('attachments.destroy', $first))->assertForbidden();
        }

        // Storniert nach der Genehmigung bleibt Nachweis, ein stornierter Entwurf nicht.
        $cancelled = $this->expense(ExpenseStatus::Cancelled);
        $receipt = $this->receipt($cancelled);
        $cancelled->forceFill(['decided_at' => now()])->save();
        $this->actingAs($this->user)->delete(route('attachments.destroy', $receipt))->assertForbidden();
        $cancelled->forceFill(['decided_at' => null])->save();
        $this->actingAs($this->user)->delete(route('attachments.destroy', $receipt))->assertSessionHas('success');
    }

    public function test_switching_a_submitted_expense_to_a_category_with_receipt_duty_needs_the_receipt(): void {
        $expense = $this->expense(ExpenseStatus::Pending, $this->free);
        $payload = [
            'date' => $expense->date->toDateString(),
            'expense_category_id' => $this->required->sqid,
            'description' => 'Hotel',
            'payment_method' => $expense->payment_method->value,
            'amount_gross' => '119.00',
            'currency' => 'EUR',
        ];

        $this->actingAs($this->user)->put(route('expenses.update', $expense), $payload)
            ->assertSessionHas('warning', (string) __('expenses.error.receipt_required_change', ['category' => $this->required->label]))
            ->assertSessionHas('open_dialog', route('expenses.receipt', $expense));
        $this->assertSame($this->free->id, $expense->refresh()->expense_category_id);
        $this->assertNotSame('Hotel', $expense->description);

        $this->receipt($expense);
        $this->actingAs($this->user)->put(route('expenses.update', $expense), $payload)->assertSessionHas('success');
        $this->assertSame($this->required->id, $expense->refresh()->expense_category_id);
    }

    public function test_approval_checks_the_receipt_again(): void {
        // Altbestand: eingereicht, der Beleg wurde danach gelöscht.
        $missing = $this->expense(ExpenseStatus::Pending);
        $complete = $this->expense(ExpenseStatus::Pending);
        $this->receipt($complete);
        $reason = (string) __('expenses.error.receipt_required_approve', ['category' => $this->required->label]);

        $this->actingAs($this->admin)->post(route('expense-approvals.approve', $missing))->assertSessionHasErrors(['receipt' => $reason]);
        $this->assertSame(ExpenseStatus::Pending, $missing->refresh()->status);

        // Sammelgenehmigung: Der fehlende Beleg hält die übrigen nicht auf.
        $this->actingAs($this->admin)->post(route('expense-approvals.bulk-approve'), ['ids' => [$missing->sqid, $complete->sqid]])
            ->assertSessionHas('warning', $reason);
        $this->assertSame([ExpenseStatus::Pending, ExpenseStatus::Approved], [$missing->refresh()->status, $complete->refresh()->status]);

        // Weiter geht es mit dem Nachreichen.
        $this->receipt($missing);
        $this->assertSame(ExpenseStatus::Approved, app(ExpenseService::class)->approve($missing, $this->admin)->status);
    }

    /** Die Verpflegungspauschale hängt an einer belegpflichtigen Kategorie, hat aber keinen Beleg. */
    public function test_a_per_diem_expense_is_approved_without_a_receipt(): void {
        $expense = $this->expense(ExpenseStatus::Pending);
        PerDiemTrip::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->user->id, 'expense_id' => $expense->id]);

        $this->assertSame(ExpenseStatus::Approved, app(ExpenseService::class)->approve($expense, $this->admin)->status);

        $this->expectException(ValidationException::class);
        app(ExpenseService::class)->approve($this->expense(ExpenseStatus::Pending), $this->admin);
    }
}
