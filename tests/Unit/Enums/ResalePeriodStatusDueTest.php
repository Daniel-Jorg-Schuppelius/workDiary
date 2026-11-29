<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ResalePeriodStatusDueTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\Reselling\PeriodStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** „Noch zu berechnen“ steht einmal im Enum: offen oder teilweise gedeckt. */
final class ResalePeriodStatusDueTest extends TestCase {
    #[DataProvider('cases')]
    public function test_is_due_per_case(PeriodStatus $status, bool $due): void {
        $this->assertSame($due, $status->isDue());
        $this->assertSame($due, in_array($status->value, PeriodStatus::dueValues(), true));
    }

    /** @return array<string, array{PeriodStatus, bool}> */
    public static function cases(): array {
        return [
            'offen' => [PeriodStatus::Open, true],
            'teilweise' => [PeriodStatus::Partial, true],
            'berechnet' => [PeriodStatus::Billed, false],
            'verzichtet' => [PeriodStatus::Waived, false],
            'strittig' => [PeriodStatus::Disputed, false],
        ];
    }

    public function test_the_provider_covers_every_case_and_the_values_are_the_due_ones(): void {
        $this->assertCount(count(PeriodStatus::cases()), self::cases());
        $this->assertSame(['open', 'partial'], PeriodStatus::dueValues());
    }
}
