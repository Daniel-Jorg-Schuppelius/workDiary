<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeInboxSubject.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\PortalChanges;

use App\Enums\Customer\PortalChangeRequestStatus;
use App\Enums\User\Permission;
use App\Models\Approval\Approval;
use App\Models\Customer\PortalChangeRequest;
use App\Models\Platform\User;
use App\Services\Approval\Contracts\ApprovalInboxSubject;
use App\Services\Approval\Dto\ApprovalInboxEntry;
use Illuminate\Database\Eloquent\Model;

/**
 * Änderungsmeldungen aus dem Portal im Genehmigungs-Eingang (MVP-2071). Nach
 * der ersten Bestätigung einer Bankverbindung gilt die bestätigende Person
 * als Antragsteller: sie sieht die zweite Stufe nicht und kann sie nicht
 * entscheiden. Eine Abweichung des Stamms lässt sich nur auf der Prüfseite
 * bewusst bestätigen — im Eingang wird die Freigabe dann abgewiesen.
 */
final class PortalChangeInboxSubject implements ApprovalInboxSubject {
    public function __construct(private readonly PortalChangeReview $review) {}

    public function approvableClass(): string {
        return PortalChangeRequest::class;
    }

    public function eagerLoad(): array {
        return ['customer:id,name,organization_id'];
    }

    public function awaitsDecision(Model $approvable): bool {
        return $approvable instanceof PortalChangeRequest && $approvable->status->isOpen();
    }

    public function requesterId(Model $approvable): ?int {
        if (! $approvable instanceof PortalChangeRequest) {
            return null;
        }
        if ($approvable->status === PortalChangeRequestStatus::Confirmed && $approvable->confirmed_user_id !== null) {
            return (int) $approvable->confirmed_user_id;
        }

        return $approvable->portal_user_id !== null ? (int) $approvable->portal_user_id : null;
    }

    public function present(Model $approvable, User $viewer): ApprovalInboxEntry {
        if (! $approvable instanceof PortalChangeRequest) {
            return new ApprovalInboxEntry('—');
        }

        return new ApprovalInboxEntry(
            (string) __('portal_changes.inbox.title', ['kind' => $approvable->kind->label(), 'customer' => (string) ($approvable->customer->name ?? '—')]),
            $viewer->can(Permission::PortalChangesDecide->value) ? route('customer-change-requests.show', $approvable) : null,
            $approvable->status === PortalChangeRequestStatus::Confirmed
                ? (string) __('portal_changes.inbox.second_confirmation')
                : null,
            (string) __('portal_changes.inbox.type'),
        );
    }

    public function decide(Approval $approval, User $actor, string $decision, ?string $reason, ?int $delegateUserId): void {
        $this->review->decide($approval, $actor, $decision, $reason, $delegateUserId);
    }
}
