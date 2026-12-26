<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeRequestsSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Customer\{Customer, PortalChangeRequest};
use App\Models\Platform\User;
use App\Services\Customer\PortalChanges\PortalChangeFields;
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Änderungsmeldungen aus dem Portal (Feature 218, Phase 206). Kunde und
 * Portalperson: die Meldungen mit Werten — die IBAN voll wie im Abschnitt
 * Kontaktdaten, denn es sind die eigenen Angaben. Beschäftigte: nur ihre
 * Bestätigungen, Entscheidungen und Rückrufvermerke, ohne die Werte des Kunden.
 */
class PortalChangeRequestsSection extends AbstractSubjectSection {
    use NamesSubjects;

    public function key(): string {
        return 'portal_change_requests';
    }

    public function title(): string {
        return (string) __('portal_changes.privacy.title');
    }

    public function portable(): bool {
        return false;
    }

    /** @return array{families: list<array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}>} */
    public function build(Model $subject): array {
        if ($subject instanceof Customer) {
            return ['families' => [$this->requests(
                PortalChangeRequest::query()->withoutGlobalScopes()
                    ->where('organization_id', (int) $subject->organization_id)
                    ->where('customer_id', $subject->id)
                    ->orderBy('created_at')->orderBy('id')
                    ->get()
            )]];
        }
        if (! $subject instanceof User) {
            throw new InvalidArgumentException(self::class . ' erwartet Customer oder User, erhielt ' . $subject::class . '.');
        }
        $organizationId = (int) $subject->organization_id;
        if ($subject->customer_id !== null) {
            return ['families' => [$this->requests(
                PortalChangeRequest::query()->withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->where('customer_id', (int) $subject->customer_id)
                    ->where('portal_user_id', $subject->id)
                    ->orderBy('created_at')->orderBy('id')
                    ->get(),
                maskPrevious: true,
            )]];
        }

        return ['families' => [$this->decisions($organizationId, (int) $subject->id)]];
    }

    private function column(string $key): string {
        return (string) __('portal_changes.privacy.column.' . $key);
    }

    /**
     * Eine Portalperson erhält die frühere IBAN nur verdeckt: Der Stamm gehört
     * dem Kunden, nicht ihr; ihre eigene Meldung sieht sie ganz.
     *
     * @param  Collection<int, PortalChangeRequest>  $requests
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function requests(Collection $requests, bool $maskPrevious = false): array {
        $fields = app(PortalChangeFields::class);

        return $this->rowFamily(
            'portal_change_requests',
            (string) __('portal_changes.privacy.family.requests'),
            [
                'kind' => $this->column('kind'),
                'status' => $this->column('status'),
                'submitted_at' => $this->column('submitted_at'),
                'changes' => $this->column('changes'),
                'note' => $this->column('note'),
                'decision_reason' => $this->column('decision_reason'),
                'closed_at' => $this->column('closed_at'),
            ],
            $requests,
            function (PortalChangeRequest $request) use ($fields, $maskPrevious): array {
                $lines = [];
                foreach ($fields->rows($request->kind, (array) $request->previous_values, (array) $request->proposed_values, revealIban: true, maskPrevious: $maskPrevious) as $row) {
                    if ($row['changed']) {
                        $lines[] = $row['label'] . ': ' . ($row['before'] !== '' ? $row['before'] : '—') . ' → ' . ($row['after'] !== '' ? $row['after'] : '—');
                    }
                }

                return [
                    $this->str($request->kind),
                    $this->str($request->status),
                    $this->str($request->created_at),
                    $this->str(implode("\n", $lines)),
                    $this->str($request->note),
                    $this->str($request->decision_reason),
                    $this->str($request->closed_at),
                ];
            },
            static fn (PortalChangeRequest $request): mixed => $request->created_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function decisions(int $organizationId, int $userId): array {
        $requests = PortalChangeRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where(static fn ($query) => $query->where('confirmed_user_id', $userId)
                ->orWhere('decided_user_id', $userId)
                ->orWhere('phone_verified_user_id', $userId))
            ->select(['id', 'organization_id', 'customer_id', 'kind', 'status', 'confirmed_user_id', 'confirmed_at', 'decided_user_id', 'closed_at', 'phone_verified_user_id', 'phone_verified_at'])
            ->orderBy('id')
            ->get();
        $alias = MorphMap::alias(Customer::class);
        $customers = $this->subjectLabels($organizationId, $requests->map(static fn (PortalChangeRequest $request): array => [$alias, (int) $request->customer_id])->all());

        $entries = [];
        foreach ($requests as $request) {
            $customer = $customers[$alias . ':' . $request->customer_id] ?? null;
            foreach ([
                'confirmed' => [$request->confirmed_user_id, $request->confirmed_at],
                'decided' => [$request->decided_user_id, $request->closed_at],
                'phone_verified' => [$request->phone_verified_user_id, $request->phone_verified_at],
            ] as $role => [$actorId, $at]) {
                if ((int) $actorId === $userId) {
                    $entries[] = ['request' => $request, 'customer' => $customer, 'role' => $role, 'at' => $at];
                }
            }
        }
        usort($entries, static fn (array $a, array $b): int => (string) $a['at'] <=> (string) $b['at']);

        return $this->rowFamily(
            'portal_change_decisions',
            (string) __('portal_changes.privacy.family.decisions'),
            [
                'at' => $this->column('at'),
                'customer' => $this->column('customer'),
                'kind' => $this->column('kind'),
                'role' => $this->column('role'),
                'status' => $this->column('status'),
            ],
            $entries,
            fn (array $entry): array => [
                $this->str($entry['at']),
                $entry['customer'],
                $this->str($entry['request']->kind),
                (string) __('portal_changes.privacy.role.' . $entry['role']),
                $this->str($entry['request']->status),
            ],
            static fn (array $entry): mixed => $entry['at'],
        );
    }
}
