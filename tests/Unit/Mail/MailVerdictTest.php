<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailVerdictTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Mail;

use App\Enums\Mail\{MailToneLevel, MailTrustLevel, MailTrustReason};
use App\Services\Mail\Dto\{MailToneVerdict, MailTrustVerdict};
use PHPUnit\Framework\TestCase;

final class MailVerdictTest extends TestCase {
    public function test_trust_verdict_survives_the_snapshot(): void {
        $verdict = new MailTrustVerdict(MailTrustLevel::Red, ['reply_to_differs'], ['att-2']);
        $snapshot = ['subject' => 'x'] + $verdict->toSnapshot();

        $read = MailTrustVerdict::fromSnapshot(json_decode((string) json_encode($snapshot), true));

        $this->assertNotNull($read);
        $this->assertSame(MailTrustLevel::Red, $read->level);
        $this->assertSame(['reply_to_differs'], $read->reasons);
        $this->assertSame(['att-2'], $read->blockedAttachments);
    }

    public function test_automation_needs_a_readable_green_verdict(): void {
        $this->assertTrue(MailTrustVerdict::allowsAutomation((new MailTrustVerdict(MailTrustLevel::Green))->toSnapshot()));
        $this->assertFalse(MailTrustVerdict::allowsAutomation((new MailTrustVerdict(MailTrustLevel::Yellow))->toSnapshot()));
        $this->assertFalse(MailTrustVerdict::allowsAutomation([]), 'ohne Urteil keine Automatik');
        $this->assertFalse(MailTrustVerdict::allowsAutomation(['trust' => ['level' => 'unbekannt']]));
        $this->assertFalse(MailTrustVerdict::allowsAutomation(['trust' => 'green']));
        $this->assertFalse(MailTrustVerdict::allowsAutomation(null));
    }

    public function test_worst_level_wins(): void {
        $this->assertSame(MailTrustLevel::Green, MailTrustLevel::worst());
        $this->assertSame(MailTrustLevel::Yellow, MailTrustLevel::worst(MailTrustLevel::Green, MailTrustLevel::Yellow));
        $this->assertSame(MailTrustLevel::Red, MailTrustLevel::worst(MailTrustLevel::Red, MailTrustLevel::Yellow, MailTrustLevel::Green));
    }

    public function test_tone_verdict_survives_the_snapshot_and_rejects_garbage(): void {
        $verdict = new MailToneVerdict(MailToneLevel::Yellow, 'Frist wird angemahnt.', MailToneVerdict::SOURCE_KEYWORDS);

        $read = MailToneVerdict::fromSnapshot($verdict->toSnapshot());

        $this->assertNotNull($read);
        $this->assertSame(MailToneLevel::Yellow, $read->level);
        $this->assertSame('Frist wird angemahnt.', $read->reason);
        $this->assertSame(MailToneVerdict::SOURCE_KEYWORDS, $read->source);
        $this->assertNull(MailToneVerdict::fromSnapshot(['tone' => ['level' => 7]]));
        $this->assertNull(MailToneVerdict::fromSnapshot('tone'));
    }

    public function test_only_doubts_about_the_sender_stop_the_handlers(): void {
        $this->assertFalse(MailTrustReason::blocksHandlers([]));
        $this->assertFalse(MailTrustReason::blocksHandlers(['auth_not_configured', 'iban_changed', 'iban_own_domain']));
        $this->assertTrue(MailTrustReason::blocksHandlers(['iban_changed', 'lookalike_own_domain']));
        $this->assertTrue(MailTrustReason::blocksHandlers(['attachment_executable']));
        $this->assertTrue(MailTrustReason::blocksHandlers(['unbekannt']));
    }
}
