<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQueueSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Delegation\{WorkDelegation, WorkDelegationNote};
use App\Models\Platform\User;
use App\Models\WorkQueue\{WorkDigestDelivery, WorkQuestion, WorkQuestionEvent};
use Illuminate\Database\Eloquent\{Builder, Collection, Model};

/**
 * Fragen, Vertretungen und Tageskurzfassung einer beschäftigten Person
 * (Features 179 und 202, Phase 206). Fragen mit Frage- und Antworttext, wenn
 * die Person fragt, gefragt ist, geantwortet hat oder im Verlauf handelt bzw.
 * genannt ist; andere Beschäftigte nur mit Namen. Vertretungen in beiden
 * Rollen, den Anlass aber nur für die vertretene Person — die Vertretung
 * erfährt ihn auch hier nicht. Übergabenotizen als Verfasser, Bearbeiter oder
 * vertretene Person.
 *
 * Fragen gehören den Beteiligten wie private Notizen. Wer nur im Verlauf
 * steht (weitergegeben, in Vertretung zurückgestellt), sieht sie im Betrieb
 * nicht mehr; die fragende Person erfährt die Offenlegung ohne Inhalt
 * ({@see DisclosesPrivateRecords}).
 */
class WorkQueueSection extends AbstractSubjectSection implements DisclosesPrivateRecords {
    use NamesSubjects;

    /** Personen in der Nutzlast des Verlaufs → Beschriftung. */
    private const array PAYLOAD_PEOPLE = [
        'addressee_user_id' => 'addressee',
        'from_user_id' => 'from',
        'to_user_id' => 'to',
        'on_behalf_of_user_id' => 'on_behalf_of',
    ];

    public function key(): string {
        return 'work_queue';
    }

    public function title(): string {
        return (string) __('work-queue.privacy.title');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        $this->expect($subject, User::class);
        /** @var User $subject */
        $organizationId = (int) $subject->organization_id;
        $userId = (int) $subject->id;

        $questions = $this->questionQuery($organizationId, $userId)->orderBy('created_at')->orderBy('id')->get();
        $events = $this->mentioning(WorkQuestionEvent::query()->withoutGlobalScopes(), $userId)
            ->whereIn('work_question_id', $questions->modelKeys())
            ->orderBy('occurred_at')->orderBy('id')
            ->get();

        return ['families' => [
            $this->questions($organizationId, $userId, $questions, $events),
            $this->questionEvents($organizationId, $questions, $events),
            $this->digests($organizationId, $userId),
            $this->delegations($organizationId, $userId),
            $this->delegationNotes($organizationId, $userId),
        ]];
    }

    public function privateRecordOwners(Model $subject): array {
        if (! $subject instanceof User) {
            return [];
        }
        $userId = (int) $subject->id;

        /** @var array<int, int> $owners */
        $owners = WorkQuestion::query()->withoutGlobalScopes()
            ->where('organization_id', (int) $subject->organization_id)
            ->where('created_by', '!=', $userId)
            ->where('addressee_user_id', '!=', $userId)
            ->where(static fn (Builder $query): Builder => $query->whereNull('answerer_user_id')->orWhere('answerer_user_id', '!=', $userId))
            ->whereIn('id', $this->mentioning(WorkQuestionEvent::query()->withoutGlobalScopes(), $userId)->select('work_question_id'))
            ->toBase()->groupBy('created_by')
            ->selectRaw('created_by as owner_id, COUNT(*) as cnt')
            ->pluck('cnt', 'owner_id')->map(static fn (mixed $count): int => (int) $count)->all();

        return $owners;
    }

    private function column(string $key): string {
        return (string) __('work-queue.privacy.column.' . $key);
    }

    /** @return Builder<WorkQuestion> */
    private function questionQuery(int $organizationId, int $userId): Builder {
        return WorkQuestion::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where(fn (Builder $query): Builder => $query->where('created_by', $userId)
                ->orWhere('addressee_user_id', $userId)
                ->orWhere('answerer_user_id', $userId)
                ->orWhereIn('id', $this->mentioning(WorkQuestionEvent::query()->withoutGlobalScopes(), $userId)->select('work_question_id')));
    }

    /**
     * Verlaufseinträge, in denen die Person handelt oder genannt ist.
     *
     * @param  Builder<WorkQuestionEvent>  $query
     * @return Builder<WorkQuestionEvent>
     */
    private function mentioning(Builder $query, int $userId): Builder {
        return $query->where(static function (Builder $where) use ($userId): void {
            $where->where('actor_user_id', $userId);
            foreach (array_keys(self::PAYLOAD_PEOPLE) as $key) {
                $where->orWhere('payload->' . $key, $userId);
            }
        });
    }

    /**
     * @param  Collection<int, WorkQuestion>  $questions
     * @param  Collection<int, WorkQuestionEvent>  $events
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function questions(int $organizationId, int $userId, Collection $questions, Collection $events): array {
        $inJournal = array_fill_keys(array_map('intval', $events->pluck('work_question_id')->all()), true);
        $subjects = $this->subjectLabels($organizationId, $questions->map(static fn (WorkQuestion $question): array => [$question->subject_type, (int) $question->subject_id])->all());
        $names = $this->userNames($questions->flatMap(static fn (WorkQuestion $question): array => [$question->created_by, $question->addressee_user_id, $question->answerer_user_id]));

        return $this->rowFamily(
            'work_questions',
            (string) __('work-queue.privacy.family.questions'),
            [
                'asked_at' => $this->column('asked_at'),
                'involvement' => $this->column('involvement'),
                'subject' => $this->column('subject'),
                'asker' => $this->column('asker'),
                'addressee' => $this->column('addressee'),
                'question' => $this->column('question'),
                'status' => $this->column('status'),
                'answer_kind' => $this->column('answer_kind'),
                'answer' => $this->column('answer'),
                'answerer' => $this->column('answerer'),
                'answered_at' => $this->column('answered_at'),
                'snoozed_until' => $this->column('snoozed_until'),
            ],
            $questions,
            function (WorkQuestion $question) use ($userId, $inJournal, $subjects, $names): array {
                $roles = array_keys(array_filter([
                    'asker' => (int) $question->created_by === $userId,
                    'addressee' => (int) $question->addressee_user_id === $userId,
                    'answerer' => $question->answerer_user_id !== null && (int) $question->answerer_user_id === $userId,
                ]));
                // Nur im Verlauf: weitergegeben oder in Vertretung gehandelt.
                if ($roles === [] && isset($inJournal[(int) $question->id])) {
                    $roles = ['journal'];
                }

                return [
                    $this->str($question->created_at),
                    implode(', ', array_map(static fn (string $role): string => (string) __('work-queue.privacy.involvement.' . $role), $roles)),
                    $subjects[$question->subject_type . ':' . $question->subject_id] ?? null,
                    $names[(int) $question->created_by] ?? null,
                    $names[(int) $question->addressee_user_id] ?? null,
                    $this->str($question->question),
                    $this->str($question->status),
                    $this->str($question->answer_kind),
                    $this->str($question->answer),
                    $question->answerer_user_id !== null ? $names[(int) $question->answerer_user_id] ?? null : null,
                    $this->str($question->answered_at),
                    $this->str($question->snoozed_until),
                ];
            },
            static fn (WorkQuestion $question): mixed => $question->created_at,
        );
    }

    /**
     * @param  Collection<int, WorkQuestion>  $questions
     * @param  Collection<int, WorkQuestionEvent>  $events
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function questionEvents(int $organizationId, Collection $questions, Collection $events): array {
        $byId = $questions->keyBy('id');
        $subjects = $this->subjectLabels($organizationId, $questions->map(static fn (WorkQuestion $question): array => [$question->subject_type, (int) $question->subject_id])->all());
        $people = [];
        foreach ($events as $event) {
            $people[] = $event->getAttribute('actor_user_id');
            $payload = (array) ($event->getAttribute('payload') ?? []);
            foreach (array_keys(self::PAYLOAD_PEOPLE) as $key) {
                $people[] = is_numeric($payload[$key] ?? null) ? (int) $payload[$key] : null;
            }
        }
        $names = $this->userNames($people);

        return $this->rowFamily(
            'work_question_events',
            (string) __('work-queue.privacy.family.question_events'),
            [
                'occurred_at' => $this->column('occurred_at'),
                'event' => $this->column('event'),
                'subject' => $this->column('subject'),
                'asked_at' => $this->column('asked_at'),
                'actor' => $this->column('actor'),
                'persons' => $this->column('persons'),
            ],
            $events,
            function (WorkQuestionEvent $event) use ($byId, $subjects, $names): array {
                $question = $byId->get((int) $event->getAttribute('work_question_id'));
                $payload = (array) ($event->getAttribute('payload') ?? []);
                $persons = [];
                foreach (self::PAYLOAD_PEOPLE as $key => $label) {
                    $id = is_numeric($payload[$key] ?? null) ? (int) $payload[$key] : null;
                    if ($id !== null && isset($names[$id])) {
                        $persons[] = (string) __('work-queue.privacy.persons.' . $label, ['name' => $names[$id]]);
                    }
                }
                $actor = $event->getAttribute('actor_user_id');

                return [
                    $this->str($event->getAttribute('occurred_at')),
                    $this->str($event->label()),
                    $question instanceof WorkQuestion ? $subjects[$question->subject_type . ':' . $question->subject_id] ?? null : null,
                    $question instanceof WorkQuestion ? $this->str($question->created_at) : null,
                    $actor !== null ? $names[(int) $actor] ?? null : null,
                    $this->str(implode('; ', $persons)),
                ];
            },
            static fn (WorkQuestionEvent $event): mixed => $event->getAttribute('occurred_at'),
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function digests(int $organizationId, int $userId): array {
        $deliveries = WorkDigestDelivery::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->orderBy('digest_day')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'work_digest_deliveries',
            (string) __('work-queue.privacy.family.digests'),
            [
                'digest_day' => $this->column('digest_day'),
                'item_count' => $this->column('item_count'),
                'sent_at' => $this->column('sent_at'),
            ],
            $deliveries,
            fn (WorkDigestDelivery $delivery): array => [
                $this->date($delivery->digest_day),
                $this->str($delivery->item_count),
                $this->str($delivery->sent_at),
            ],
            static fn (WorkDigestDelivery $delivery): mixed => $delivery->digest_day,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function delegations(int $organizationId, int $userId): array {
        $delegations = WorkDelegation::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where(static fn (Builder $query): Builder => $query->where('represented_user_id', $userId)->orWhere('deputy_user_id', $userId))
            ->orderBy('valid_from')->orderBy('id')
            ->get();
        $names = $this->userNames($delegations->flatMap(static fn (WorkDelegation $delegation): array => [$delegation->represented_user_id, $delegation->deputy_user_id]));

        return $this->rowFamily(
            'work_delegations',
            (string) __('work-queue.privacy.family.delegations'),
            [
                'role' => $this->column('role'),
                'person' => $this->column('person'),
                'valid_from' => $this->column('valid_from'),
                'valid_until' => $this->column('valid_until'),
                'kind' => $this->column('kind'),
                'note' => $this->column('note'),
                'ended_at' => $this->column('ended_at'),
                'return_seen_at' => $this->column('return_seen_at'),
            ],
            $delegations,
            function (WorkDelegation $delegation) use ($userId, $names): array {
                // Anlass, Notiz und Rückkehr betreffen die vertretene Person; die Vertretung sieht sie nie.
                $represented = (int) $delegation->represented_user_id === $userId;

                return [
                    (string) __('work-queue.privacy.role.' . ($represented ? 'represented' : 'deputy')),
                    $names[(int) ($represented ? $delegation->deputy_user_id : $delegation->represented_user_id)] ?? null,
                    $this->date($delegation->valid_from),
                    $this->date($delegation->valid_until),
                    $represented ? $this->str($delegation->kind) : null,
                    $represented ? $this->str($delegation->note) : null,
                    $this->str($delegation->ended_at),
                    $represented ? $this->str($delegation->return_seen_at) : null,
                ];
            },
            static fn (WorkDelegation $delegation): mixed => $delegation->valid_from,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function delegationNotes(int $organizationId, int $userId): array {
        $represented = WorkDelegation::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('represented_user_id', $userId)
            ->select('id');
        $notes = WorkDelegationNote::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where(static fn (Builder $query): Builder => $query->where('created_by', $userId)
                ->orWhere('updated_by', $userId)
                ->orWhereIn('work_delegation_id', $represented))
            ->with(['delegation' => static fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('created_at')->orderBy('id')
            ->get();
        $subjects = $this->subjectLabels($organizationId, $notes->map(static fn (WorkDelegationNote $note): array => [$note->subject_type, (int) $note->subject_id])->all());
        $names = $this->userNames($notes->flatMap(static fn (WorkDelegationNote $note): array => [
            $note->created_by,
            $note->updated_by,
            $note->delegation?->represented_user_id,
            $note->delegation?->deputy_user_id,
        ]));

        return $this->rowFamily(
            'work_delegation_notes',
            (string) __('work-queue.privacy.family.delegation_notes'),
            [
                'created_at' => $this->column('created_at'),
                'involvement' => $this->column('involvement'),
                'delegation' => $this->column('delegation'),
                'subject' => $this->column('subject'),
                'note' => $this->column('note'),
                'author' => $this->column('author'),
                'editor' => $this->column('editor'),
                'updated_at' => $this->column('updated_at'),
            ],
            $notes,
            function (WorkDelegationNote $note) use ($userId, $subjects, $names): array {
                $delegation = $note->delegation;
                $roles = array_keys(array_filter([
                    'author' => (int) $note->created_by === $userId,
                    'editor' => $note->updated_by !== null && (int) $note->updated_by === $userId,
                    'represented' => $delegation !== null && (int) $delegation->represented_user_id === $userId,
                ]));

                return [
                    $this->str($note->created_at),
                    implode(', ', array_map(static fn (string $role): string => (string) __('work-queue.privacy.involvement.' . $role), $roles)),
                    $delegation !== null ? (string) __('work-queue.privacy.delegation', [
                        'represented' => $names[(int) $delegation->represented_user_id] ?? '—',
                        'deputy' => $names[(int) $delegation->deputy_user_id] ?? '—',
                        'from' => (string) $this->date($delegation->valid_from),
                        'until' => $this->date($delegation->valid_until) ?? (string) __('delegation.open_end'),
                    ]) : null,
                    $subjects[$note->subject_type . ':' . $note->subject_id] ?? null,
                    $this->str($note->note),
                    $names[(int) $note->created_by] ?? null,
                    $note->updated_by !== null ? $names[(int) $note->updated_by] ?? null : null,
                    $this->str($note->updated_at),
                ];
            },
            static fn (WorkDelegationNote $note): mixed => $note->created_at,
        );
    }
}
