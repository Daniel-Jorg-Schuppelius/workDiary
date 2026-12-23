<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientEnumsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\MailClient;

use App\Enums\MailClient\{MailAccountStatus, MailDispatchStatus, MailRight, MailSentCopyStatus};
use PHPUnit\Framework\TestCase;

/** Rechte und Lebenszyklen des Mailclients (MVP-2034). */
final class MailClientEnumsTest extends TestCase {
    public function test_rights_need_read_except_manage(): void {
        $this->assertSame(['can_read'], MailRight::Read->requiredColumns());
        $this->assertSame(['can_read', 'can_edit'], MailRight::Edit->requiredColumns());
        $this->assertSame(['can_read', 'can_send'], MailRight::Send->requiredColumns());
        // Verwalten ohne Lesen: Mitglieder pflegen, ohne Inhalt zu sehen.
        $this->assertSame(['can_manage'], MailRight::Manage->requiredColumns());
    }

    public function test_only_active_accounts_sync(): void {
        $syncing = array_values(array_filter(MailAccountStatus::cases(), static fn (MailAccountStatus $s): bool => $s->allowsSync()));

        $this->assertSame([MailAccountStatus::Active], $syncing);
        $this->assertTrue(MailAccountStatus::Active->canTransitionTo(MailAccountStatus::AuthFailed));
        $this->assertTrue(MailAccountStatus::AuthFailed->canTransitionTo(MailAccountStatus::Active));
        $this->assertFalse(MailAccountStatus::Disconnected->canTransitionTo(MailAccountStatus::AuthFailed));
    }

    public function test_dispatch_never_returns_to_the_queue_once_the_outcome_is_unclear(): void {
        $this->assertSame([MailDispatchStatus::Accepted, MailDispatchStatus::Rejected], MailDispatchStatus::Unknown->allowedTransitions());
        foreach ([MailDispatchStatus::Accepted, MailDispatchStatus::Rejected, MailDispatchStatus::Cancelled] as $final) {
            $this->assertSame([], $final->allowedTransitions(), $final->value);
        }
        $this->assertFalse(MailDispatchStatus::Accepted->canTransitionTo(MailDispatchStatus::Sending));
    }

    public function test_only_the_sent_copy_is_retried(): void {
        $this->assertTrue(MailSentCopyStatus::Failed->canTransitionTo(MailSentCopyStatus::Pending));
        $this->assertSame([], MailSentCopyStatus::Filed->allowedTransitions());
        $this->assertSame([], MailSentCopyStatus::NotNeeded->allowedTransitions());
    }
}
