<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PartyNoticesSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Customer\{Customer, PartyNotice, PartyNoticeAcknowledgement};
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Models\Timeline\SubjectVisit;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Hinweise und Besuche (Feature 213, Phase 206). Kunde und Lieferant: ihre
 * Hinweise mit Text, auch abgelaufene, denn der Text beschreibt die Partei.
 * Beschäftigte: ihre Bestätigungen von Hinweisen ohne den Hinweistext, der der
 * Partei gehört, und ihr letztes Öffnen von Kunden, Lieferanten und Aufträgen.
 */
class PartyNoticesSection extends AbstractSubjectSection {
    use NamesSubjects;

    public function key(): string {
        return 'party_notices';
    }

    public function title(): string {
        return (string) __('party_notice.privacy.title');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        if ($subject instanceof User) {
            $organizationId = (int) $subject->organization_id;

            return ['families' => [
                $this->acknowledgements($organizationId, (int) $subject->id),
                $this->visits($organizationId, (int) $subject->id),
            ]];
        }
        if (! $subject instanceof Customer && ! $subject instanceof Supplier) {
            throw new InvalidArgumentException(self::class . ' erwartet Customer, Supplier oder User, erhielt ' . $subject::class . '.');
        }

        return ['families' => [$this->notices($subject)]];
    }

    private function column(string $key): string {
        return (string) __('party_notice.privacy.column.' . $key);
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function notices(Customer|Supplier $party): array {
        $notices = PartyNotice::query()->withoutGlobalScopes()
            ->where('organization_id', (int) $party->organization_id)
            ->where('party_type', $party->getMorphClass())
            ->where('party_id', $party->id)
            ->orderBy('created_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'party_notices',
            (string) __('party_notice.privacy.family.notices'),
            [
                'level' => $this->column('level'),
                'body' => $this->column('body'),
                'valid_until' => $this->column('valid_until'),
                'version' => $this->column('version'),
                'created_at' => $this->column('created_at'),
                'updated_at' => $this->column('updated_at'),
            ],
            $notices,
            fn (PartyNotice $notice): array => [
                $this->str($notice->level),
                $this->str($notice->body),
                $this->date($notice->valid_until),
                $this->str($notice->version),
                $this->str($notice->created_at),
                $this->str($notice->updated_at),
            ],
            static fn (PartyNotice $notice): mixed => $notice->created_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function acknowledgements(int $organizationId, int $userId): array {
        $acknowledgements = PartyNoticeAcknowledgement::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            // Ohne den Hinweistext: er gehört der Partei.
            ->with(['notice' => static fn ($query) => $query->withoutGlobalScopes()->select(['id', 'organization_id', 'party_type', 'party_id', 'level'])])
            ->orderBy('acknowledged_at')->orderBy('id')
            ->get();
        $notices = $acknowledgements->pluck('notice')->filter(static fn (?PartyNotice $notice): bool => $notice !== null && (int) $notice->organization_id === $organizationId);
        $parties = $this->subjectLabels($organizationId, $notices->map(static fn (PartyNotice $notice): array => [$notice->party_type, (int) $notice->party_id])->all());

        return $this->rowFamily(
            'party_notice_acknowledgements',
            (string) __('party_notice.privacy.family.acknowledgements'),
            [
                'acknowledged_at' => $this->column('acknowledged_at'),
                'party' => $this->column('party'),
                'level' => $this->column('level'),
                'notice_version' => $this->column('version'),
            ],
            $acknowledgements,
            function (PartyNoticeAcknowledgement $acknowledgement) use ($parties, $organizationId): array {
                $notice = $acknowledgement->notice !== null && (int) $acknowledgement->notice->organization_id === $organizationId ? $acknowledgement->notice : null;

                return [
                    $this->str($acknowledgement->acknowledged_at),
                    $notice !== null ? $parties[$notice->party_type . ':' . $notice->party_id] ?? null : null,
                    $this->str($notice?->level),
                    $this->str($acknowledgement->notice_version),
                ];
            },
            static fn (PartyNoticeAcknowledgement $acknowledgement): mixed => $acknowledgement->acknowledged_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function visits(int $organizationId, int $userId): array {
        $visits = SubjectVisit::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->orderBy('visited_at')->orderBy('id')
            ->get();
        $subjects = $this->subjectLabels($organizationId, $visits->map(static fn (SubjectVisit $visit): array => [$visit->subject_type, (int) $visit->subject_id])->all());

        return $this->rowFamily(
            'subject_visits',
            (string) __('party_notice.privacy.family.visits'),
            [
                'subject' => $this->column('subject'),
                'visited_at' => $this->column('visited_at'),
                'previous_visited_at' => $this->column('previous_visited_at'),
            ],
            $visits,
            fn (SubjectVisit $visit): array => [
                $subjects[$visit->subject_type . ':' . $visit->subject_id] ?? null,
                $this->str($visit->visited_at),
                $this->str($visit->previous_visited_at),
            ],
            static fn (SubjectVisit $visit): mixed => $visit->visited_at,
        );
    }
}
