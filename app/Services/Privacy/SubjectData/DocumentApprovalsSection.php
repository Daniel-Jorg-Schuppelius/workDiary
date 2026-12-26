<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentApprovalsSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Customer\Customer;
use App\Models\Diary\DocumentApprovalRequest;
use App\Models\Platform\User;
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Vorlagen zur Kundenfreigabe (Feature 218, Phase 206). Kunde: alle Vorlagen mit
 * Frage und Entscheidung; Portalperson: was sie entschieden hat; Beschäftigte:
 * was sie vorgelegt oder aus einer Mailantwort als Freigabe erfasst haben.
 */
class DocumentApprovalsSection extends AbstractSubjectSection {
    use NamesSubjects;

    public function key(): string {
        return 'document_approvals';
    }

    public function title(): string {
        return (string) __('portal_flow.privacy.title');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        if ($subject instanceof Customer) {
            return ['families' => [$this->approvals($this->query((int) $subject->organization_id)
                ->where('customer_id', $subject->id)->get(), false)]];
        }
        if (! $subject instanceof User) {
            throw new InvalidArgumentException(self::class . ' erwartet Customer oder User, erhielt ' . $subject::class . '.');
        }
        $organizationId = (int) $subject->organization_id;
        if ($subject->customer_id !== null) {
            return ['families' => [$this->approvals($this->query($organizationId)
                ->where('customer_id', (int) $subject->customer_id)
                ->where('decider_user_id', $subject->id)->get(), false)]];
        }

        return ['families' => [$this->approvals($this->query($organizationId)
            ->where(static fn ($query) => $query->where('created_by', $subject->id)->orWhere('decider_user_id', $subject->id))
            ->get(), true)]];
    }

    /** @return \Illuminate\Database\Eloquent\Builder<DocumentApprovalRequest> */
    private function query(int $organizationId): \Illuminate\Database\Eloquent\Builder {
        return DocumentApprovalRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->with(['diaryEntry' => static fn ($query) => $query->withoutGlobalScopes()->select(['id', 'organization_id', 'title'])])
            ->orderBy('created_at')->orderBy('id');
    }

    private function column(string $key): string {
        return (string) __('portal_flow.privacy.column.' . $key);
    }

    /**
     * Beschäftigte sehen den Kunden statt Frage und Hinweis des Kunden.
     *
     * @param  Collection<int, DocumentApprovalRequest>  $approvals
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function approvals(Collection $approvals, bool $staff): array {
        $alias = MorphMap::alias(Customer::class);
        $organizationId = (int) ($approvals->first()->organization_id ?? 0);
        $customers = $staff ? $this->subjectLabels($organizationId, $approvals
            ->filter(static fn (DocumentApprovalRequest $approval): bool => $approval->customer_id !== null)
            ->map(static fn (DocumentApprovalRequest $approval): array => [$alias, (int) $approval->customer_id])->all()) : [];
        $columns = [
            'presented_at' => $this->column('presented_at'),
            'order' => $this->column('order'),
            'file' => $this->column('file'),
            'version' => $this->column('version'),
            'sha256' => $this->column('sha256'),
            'channel' => $this->column('channel'),
            'status' => $this->column('status'),
        ];
        $columns += $staff ? ['customer' => $this->column('customer')] : ['question' => $this->column('question')];
        $columns['decided_at'] = $this->column('decided_at');

        return $this->rowFamily(
            'document_approval_requests',
            (string) __('portal_flow.privacy.family'),
            $columns,
            $approvals,
            fn (DocumentApprovalRequest $approval): array => [
                $this->str($approval->created_at),
                $this->str($approval->diaryEntry?->title),
                $this->str($approval->file_name),
                $this->str($approval->version_no),
                $this->str($approval->sha256),
                $this->str($approval->channel),
                $this->str($approval->status),
                $staff ? ($approval->customer_id !== null ? ($customers[$alias . ':' . $approval->customer_id] ?? null) : null) : $this->str($approval->question),
                $this->str($approval->decided_at),
            ],
            static fn (DocumentApprovalRequest $approval): mixed => $approval->created_at,
        );
    }
}
