<?php
/*
 * Created on   : Fri May 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExpenseFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Database\Factories\Travel;

use App\Enums\Expense\{ExpenseStatus, PaymentMethod};
use App\Models\Platform\User;
use App\Models\Travel\{Expense, ExpenseCategory};
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\ValueObjects\{Money, Percentage};
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory {
    protected $model = Expense::class;

    public function definition(): array {
        // Steuer und Brutto folgen einem überschriebenen Netto oder Satz: Am Modell führt der Belegbetrag.
        $tax = static fn (array $attributes): Money => Percentage::of((string) $attributes['tax_rate'])
            ->amountOf(Money::of((string) $attributes['amount_net'], CurrencyCode::Euro));

        return [
            'organization_id' => null,
            'user_id' => User::factory(),
            'expense_category_id' => ExpenseCategory::factory(),
            'project_id' => null,
            'customer_id' => null,
            'task_id' => null,
            'attendance_id' => null,
            'date' => Carbon::instance(fake()->dateTimeBetween('-30 days', 'now'))->startOfDay(),
            'vendor' => fake()->company(),
            'description' => fake()->sentence(4),
            'payment_method' => PaymentMethod::PrivatePaid->value,
            'currency' => 'EUR',
            'amount_net' => (string) fake()->randomFloat(2, 5, 500),
            'tax_rate' => '19',
            'tax_amount' => static fn (array $attributes): string => $tax($attributes)->getAmount(),
            'amount_gross' => static fn (array $attributes): string => Money::of((string) $attributes['amount_net'], CurrencyCode::Euro)->plus($tax($attributes))->getAmount(),
            'billable' => false,
            'status' => ExpenseStatus::Draft->value,
        ];
    }

    public function pending(): self {
        return $this->state(['status' => ExpenseStatus::Pending->value]);
    }

    public function approved(): self {
        return $this->state(fn() => [
            'status' => ExpenseStatus::Approved->value,
            'decided_at' => now(),
        ]);
    }

    public function billable(): self {
        return $this->state(['billable' => true]);
    }
}
