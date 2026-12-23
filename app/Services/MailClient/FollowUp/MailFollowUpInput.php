<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFollowUpInput.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\FollowUp;

use App\Enums\Task\TaskPriority;
use Carbon\CarbonImmutable;

/**
 * Eingaben der Nachverfolgung (MVP-2087). `takeSubject` und `takeText` sind die
 * bewusste Freigabe, Betreff bzw. Text der Mail zu übernehmen; ohne sie gelangt
 * nichts aus der Mail in das Objekt.
 */
final readonly class MailFollowUpInput {
    public function __construct(
        public ?string $title,
        public CarbonImmutable $dueAt,
        public bool $takeSubject = false,
        public bool $takeText = false,
        public bool $flag = false,
        public TaskPriority $priority = TaskPriority::Medium,
        public ?int $assigneeId = null,
        public ?string $note = null,
    ) {}
}
