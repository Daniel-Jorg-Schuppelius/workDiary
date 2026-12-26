<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionApprovalWorkItemSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai\WorkQueue;

use App\Enums\Ai\AiInstructionStatus;
use App\Enums\User\Permission;
use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\Ai\AiInstructionVersion;
use App\Models\Platform\{Organization, User};
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

/**
 * Entwürfe der Anweisungsbibliothek, die auf Freigabe warten (MVP-2076) — nur
 * für Personen mit `ai.instructions.approve` und nie die eigenen Fassungen.
 */
final class AiInstructionApprovalWorkItemSource implements WorkItemSource {
    private const string ROUTE = 'admin.ai.instructions';

    public function __construct(private readonly FeatureFlagResolver $features) {}

    public function key(): string {
        return 'ai_instruction_approval';
    }

    public function label(): string {
        return (string) __('work-queue.source.ai_instruction_approval');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Approval;
    }

    public function available(User $viewer): bool {
        return $this->features->routeEnabled(self::ROUTE) && Gate::forUser($viewer)->allows(Permission::AiInstructionsApprove->value);
    }

    public function items(User $viewer, Organization $organization): iterable {
        $drafts = AiInstructionVersion::query()
            ->where('organization_id', $organization->id)
            ->where('status', AiInstructionStatus::Draft->value)
            ->with('instruction')
            ->orderBy('updated_at')
            ->get();

        foreach ($drafts as $draft) {
            if ($draft->instruction === null || $draft->isWrittenBy($viewer)) {
                continue;
            }

            yield new WorkItem(
                source: $this->key(),
                key: $draft->getMorphClass() . ':' . $draft->id . ':approval',
                title: (string) __('work-queue.item.ai_instruction_approval', ['label' => $draft->label()]),
                url: route(self::ROUTE),
                detail: $draft->instruction->capability->label(),
                movedAt: $draft->updated_at !== null ? CarbonImmutable::instance($draft->updated_at) : null,
            );
        }
    }
}
