<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingDecision.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication\Mail\AutoFiling;

use App\Enums\Communication\MailFilingReason;
use App\Enums\Mail\{MailToneLevel, MailTrustLevel};
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;

/** Sicherer Treffer der automatischen Ablage (MVP-2061): Auftrag, Kunde, Empfänger, Grund und Wert. */
final readonly class MailFilingDecision {
    public function __construct(
        public DiaryEntry $order,
        public ?Customer $customer,
        public int $recipientUserId,
        public MailFilingReason $reason,
        public int $score,
        public ?MailTrustLevel $trust,
        public ?MailToneLevel $tone,
    ) {}
}
