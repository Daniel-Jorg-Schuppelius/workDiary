<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HandoverSheet.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Delegation\Handover;

use App\Models\Delegation\{WorkDelegation, WorkDelegationNote};
use App\Models\Platform\{Organization, User};
use App\Services\Delegation\Contracts\HandoverSection;
use App\Services\Delegation\Dto\{HandoverRow, HandoverScope};
use App\Services\Licensing\ModuleExtensions;
use App\Support\MorphMap;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Übergabezettel einer Vertretung (Feature 202, MVP-2056): sammelt die
 * Abschnitte der aktiven Module ({@see HandoverSection}) für den Betrachter
 * und hängt die Übergabenotizen je Vorgang an. Der Zettel ist eine Sicht auf
 * den aktuellen Stand, keine Kopie — Seite und PDF zeigen dasselbe.
 */
final class HandoverSheet {
    /** Vorschauzeitraum für Kundenfristen bei offenem Ende. */
    public const int OPEN_END_DAYS = 14;

    public function __construct(private readonly ModuleExtensions $extensions) {}

    public function scope(WorkDelegation $delegation, User $viewer): HandoverScope {
        $from = CarbonImmutable::parse($delegation->valid_from->toDateString(), 'UTC');
        $until = $delegation->valid_until !== null
            ? CarbonImmutable::parse($delegation->valid_until->toDateString(), 'UTC')
            : $from->addDays(self::OPEN_END_DAYS);
        $represented = $delegation->represented ?? User::query()->findOrFail((int) $delegation->represented_user_id);

        return new HandoverScope(
            $delegation,
            $represented,
            $viewer,
            Organization::query()->findOrFail((int) $delegation->organization_id),
            $from,
            $until,
        );
    }

    /**
     * Abschnitte in Reihenfolge, Zeilen nur, die der Betrachter öffnen darf.
     *
     * @return list<array{key: string, label: string, icon: string, rows: list<HandoverRow>, hidden: int}>
     */
    public function sections(HandoverScope $scope): array {
        $sections = [];
        foreach ($this->extensions->activeFor(HandoverSection::class, (int) $scope->organization->id) as $class) {
            /** @var HandoverSection $section */
            $section = app($class);
            try {
                $rows = $section->rows($scope);
            } catch (Throwable $e) {
                // Ein Abschnitt darf den Zettel nicht kippen; sein Fehler wird gemeldet.
                report($e);

                continue;
            }
            $sections[] = ['order' => $section->order(), 'key' => $section->key(), 'label' => $section->label(), 'icon' => $section->icon(), 'rows' => $rows->rows, 'hidden' => $rows->hidden];
        }
        usort($sections, static fn (array $a, array $b): int => [$a['order'], $a['key']] <=> [$b['order'], $b['key']]);

        return array_map(static fn (array $s): array => ['key' => $s['key'], 'label' => $s['label'], 'icon' => $s['icon'], 'rows' => $s['rows'], 'hidden' => $s['hidden']], $sections);
    }

    /** @return array<string, WorkDelegationNote> Notizen der Vertretung, Schlüssel `alias:id` */
    public function notes(WorkDelegation $delegation): array {
        $notes = [];
        foreach (WorkDelegationNote::query()->where('work_delegation_id', $delegation->id)->with('author:id,name')->get() as $note) {
            $notes[$note->subject_type . ':' . $note->subject_id] = $note;
        }

        return $notes;
    }

    public static function noteKey(Model $subject): string {
        return $subject->getMorphClass() . ':' . $subject->getKey();
    }

    /** Verweis `alias:sqid` für Adresse und Formular. */
    public static function reference(Model $subject): string {
        return $subject->getMorphClass() . ':' . $subject->getRouteKey();
    }

    /** Vorgang hinter einem Verweis — nur, wenn er als Zeile auf dem Zettel des Betrachters steht. */
    public function subjectOnSheet(WorkDelegation $delegation, User $viewer, string $reference): ?Model {
        [$alias, $key] = array_pad(explode(':', $reference, 2), 2, '');
        $class = MorphMap::classFor($alias);
        if ($class === null || $key === '') {
            return null;
        }
        foreach ($this->sections($this->scope($delegation, $viewer)) as $section) {
            foreach ($section['rows'] as $row) {
                if ($row->subject instanceof Model && $class === $row->subject::class && $row->subject->getRouteKey() === $key) {
                    return $row->subject;
                }
            }
        }

        return null;
    }

    /** Notiz speichern; leerer Text löscht sie. */
    public function saveNote(WorkDelegation $delegation, Model $subject, ?string $text, User $actor): ?WorkDelegationNote {
        $text = trim((string) $text);
        $existing = WorkDelegationNote::query()
            ->where('work_delegation_id', $delegation->id)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', (int) $subject->getKey())
            ->first();
        if ($text === '') {
            $existing?->delete();

            return null;
        }
        if ($existing !== null) {
            $existing->update(['note' => $text, 'updated_by' => (int) $actor->id]);

            return $existing;
        }

        return WorkDelegationNote::query()->create([
            'organization_id' => (int) $delegation->organization_id,
            'work_delegation_id' => (int) $delegation->id,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => (int) $subject->getKey(),
            'note' => $text,
            'created_by' => (int) $actor->id,
        ]);
    }
}
