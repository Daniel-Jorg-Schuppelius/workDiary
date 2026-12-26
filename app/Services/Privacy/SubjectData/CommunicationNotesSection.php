<?php
/*
 * Created on   : Mon Aug 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CommunicationNotesSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Enums\Communication\CommunicationVisibility;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Sales\Lead;
use App\Models\Supplier\Supplier;
use Illuminate\Database\Eloquent\{Builder, Model};
use InvalidArgumentException;

/**
 * Kommunikationsjournal (Anrufe/E-Mails/Termine) zum Betroffenen — Zähler + Zeitraum.
 *
 * Private Notizen (MVP-2087) beschränken den Zugriff im Betrieb, sie sind keine
 * Ausnahme von Art. 15 DSGVO: Sie stehen mit Inhalt in der Auskunft der Partei,
 * an der sie hängen, und der Personen, die in ihnen beteiligt oder zuständig
 * sind — nur hier, nie in Listen, Suche oder Zählern. Die Verfasserin erfährt
 * es ohne Inhalt über den Exporter ({@see DisclosesPrivateRecords}).
 */
class CommunicationNotesSection extends AbstractSubjectSection implements DisclosesPrivateRecords {
    public function key(): string {
        return 'communication';
    }

    public function title(): string {
        return __('Kommunikation (Übersicht)');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        if ($subject instanceof User) {
            return ['families' => $this->userFamilies($subject)];
        }
        if (! $subject instanceof Customer && ! $subject instanceof Lead && ! $subject instanceof Supplier) {
            throw new InvalidArgumentException(self::class . ' erwartet Customer, Lead, Supplier oder User.');
        }

        return ['families' => [
            $this->family(
                'communication_notes',
                __('Kommunikationsnotizen'),
                CommunicationNote::query()->withoutGlobalScopes()
                    ->where('organization_id', (int) $subject->getAttribute('organization_id'))
                    ->where('notable_type', $subject->getMorphClass())
                    ->where('notable_id', $subject->getKey()),
                'occurred_at',
                columns: [
                    'occurred_at' => __('Zeitpunkt'),
                    'type' => __('Art'),
                    'direction' => __('Richtung'),
                    'subject' => __('Betreff'),
                    'visibility' => (string) __('communication.field.visibility'),
                ],
            ),
        ]];
    }

    /** @return list<array{table: string, label: string, count: int, from: string|null, to: string|null, details?: array<string, int|string>, columns?: array<string, string>, rows?: list<list<string|null>>}> */
    private function userFamilies(User $user): array {
        $organizationId = (int) $user->organization_id;
        $private = CommunicationVisibility::Private->value;
        $notes = static fn (): Builder => CommunicationNote::query()->withoutGlobalScopes()->where('organization_id', $organizationId);
        $involved = fn (Builder $q): Builder => $this->involved($q, $user);

        return [
            // Eigene Notizen, auch private: Verfasserin und Betroffene sind dieselbe Person.
            $this->family(
                'communication_notes_authored',
                (string) __('communication.privacy.authored'),
                $notes()->where('created_by_user_id', $user->id),
                'occurred_at',
                columns: [
                    'occurred_at' => __('Zeitpunkt'),
                    'type' => __('Art'),
                    'subject' => __('Betreff'),
                    'visibility' => (string) __('communication.field.visibility'),
                ],
            ),
            $this->family(
                'communication_notes_involved',
                (string) __('communication.privacy.involved'),
                $involved($notes())->where('visibility', '!=', $private),
                'occurred_at',
                columns: ['occurred_at' => __('Zeitpunkt'), 'type' => __('Art'), 'subject' => __('Betreff')],
            ),
            $this->family(
                'communication_notes_private_mentions',
                (string) __('communication.privacy.private_mentions'),
                $involved($notes())->where('visibility', $private),
                'occurred_at',
                columns: ['occurred_at' => __('Zeitpunkt'), 'type' => __('Art'), 'subject' => __('Betreff')],
            ),
        ];
    }

    public function privateRecordOwners(Model $subject): array {
        $query = $subject instanceof User
            ? $this->involved(CommunicationNote::query()->withoutGlobalScopes()->where('organization_id', (int) $subject->organization_id), $subject)
            : CommunicationNote::query()->withoutGlobalScopes()
                ->where('organization_id', (int) $subject->getAttribute('organization_id'))
                ->where('notable_type', $subject->getMorphClass())
                ->where('notable_id', $subject->getKey());

        /** @var array<int, int> $owners */
        $owners = $query->where('visibility', CommunicationVisibility::Private->value)->whereNotNull('created_by_user_id')
            ->toBase()->reorder()->groupBy('created_by_user_id')->selectRaw('created_by_user_id, COUNT(*) as cnt')
            ->pluck('cnt', 'created_by_user_id')->map(static fn (mixed $count): int => (int) $count)->all();

        return $owners;
    }

    /**
     * Notizen anderer, in denen die Person zuständig oder beteiligt ist.
     *
     * @param  Builder<CommunicationNote>  $query
     * @return Builder<CommunicationNote>
     */
    private function involved(Builder $query, User $user): Builder {
        return $query->where('created_by_user_id', '!=', $user->id)
            ->where(static fn (Builder $w): Builder => $w->where('next_action_user_id', $user->id)
                ->orWhereHas('participants', static fn (Builder $p): Builder => $p->where('user_id', $user->id)));
    }
}
