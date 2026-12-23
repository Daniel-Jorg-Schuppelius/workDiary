<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderFlowEnumsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\Diary\{DocumentReceiptSource, DocumentRequestStatus, OrderReadiness, ParkReason};
use Tests\TestCase;

/** Startklar-Ampel, Positionsstatus und Parkgrund (Features 210/211). */
final class OrderFlowEnumsTest extends TestCase {
    public function test_readiness_is_empty_without_positions(): void {
        $this->assertNull(OrderReadiness::assess(0, 0, 0));
    }

    public function test_readiness_is_red_when_an_important_position_is_open(): void {
        $this->assertSame(OrderReadiness::Missing, OrderReadiness::assess(3, 2, 1));
    }

    public function test_readiness_is_yellow_while_something_is_open(): void {
        $this->assertSame(OrderReadiness::Partial, OrderReadiness::assess(3, 1, 0));
    }

    public function test_readiness_is_green_when_nothing_is_open(): void {
        $this->assertSame(OrderReadiness::Ready, OrderReadiness::assess(3, 0, 0));
    }

    public function test_readiness_values_stay_sortable(): void {
        $this->assertSame([1, 2, 3], array_map(static fn (OrderReadiness $case): int => $case->value, OrderReadiness::cases()));
        $this->assertSame('COALESCE(diary_entries.readiness, 1)', OrderReadiness::orderExpression());
    }

    public function test_position_transitions(): void {
        $this->assertTrue(DocumentRequestStatus::Expected->canTransitionTo(DocumentRequestStatus::Requested));
        $this->assertTrue(DocumentRequestStatus::Expected->canTransitionTo(DocumentRequestStatus::Received));
        $this->assertTrue(DocumentRequestStatus::Requested->canTransitionTo(DocumentRequestStatus::Waived));
        $this->assertTrue(DocumentRequestStatus::Received->canTransitionTo(DocumentRequestStatus::Expected));
        $this->assertFalse(DocumentRequestStatus::Requested->canTransitionTo(DocumentRequestStatus::Expected));
        $this->assertFalse(DocumentRequestStatus::Received->canTransitionTo(DocumentRequestStatus::Waived));
        $this->assertSame(['expected', 'requested'], DocumentRequestStatus::openValues());
    }

    public function test_labels_come_from_the_language_files(): void {
        foreach ([...ParkReason::cases(), ...DocumentRequestStatus::cases(), ...DocumentReceiptSource::cases(), ...OrderReadiness::cases()] as $case) {
            $this->assertStringNotContainsString('enums.', $case->label());
            $this->assertStringNotContainsString('diary.readiness', $case->label());
        }
    }
}
