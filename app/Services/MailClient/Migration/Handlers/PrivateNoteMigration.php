<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PrivateNoteMigration.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration\Handlers;

use App\Enums\Communication\{CommunicationDirection, CommunicationNoteType, CommunicationVisibility};
use App\Enums\MailClient\{MailMigrationItemState, MailMigrationKind};
use App\Models\Communication\CommunicationNote;
use App\Models\MailClient\{MailMigrationItem, MailMigrationRun};
use App\Models\Platform\{Organization, User};
use App\Services\Communication\CommunicationNoteService;
use App\Services\MailClient\Migration\Contracts\MailMigrationHandler;
use App\Services\MailClient\Migration\Dto\{MailMigrationEntry, MailMigrationOutcome};
use App\Services\MailClient\Migration\{MailMigrationOrigin, MailMigrationUpload};
use App\Support\Tz;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\{CryptoHelper, StringHelper};
use Illuminate\Support\Facades\Gate;

/**
 * Gemeinsamer Teil von Aufgaben und Notizen: beide werden private Notizen der
 * Person bei der Organisation (wie die Wiedervorlage aus einer Mail, MVP-2087).
 * Projektaufgaben wären für alle Projektbeteiligten sichtbar; persönliche
 * Aufgaben eines Mailprogramms gehören nicht dorthin.
 */
abstract class PrivateNoteMigration implements MailMigrationHandler {
    public const int TITLE_MAX = 180;

    public const int BODY_MAX = 20000;

    public function __construct(
        protected readonly CommunicationNoteService $notes,
        protected readonly MailMigrationOrigin $origin,
    ) {}

    abstract protected function kind(): MailMigrationKind;

    public function import(User $owner, MailMigrationRun $run, MailMigrationItem $item): MailMigrationOutcome {
        if (! Gate::forUser($owner)->allows('create', CommunicationNote::class)) {
            return MailMigrationOutcome::failed('forbidden');
        }
        $organizationId = (int) $run->organization_id;
        $existing = $this->origin->existing($owner, $this->kind(), $organizationId, (string) $item->identity_key);
        if ($existing !== null) {
            return MailMigrationOutcome::duplicate($existing);
        }
        $organization = Organization::query()->find($organizationId);
        if (! $organization instanceof Organization) {
            return MailMigrationOutcome::failed('forbidden');
        }

        $title = (string) $item->detail('title');
        $body = StringHelper::trimToNull((string) $item->detail('body')) ?? $title;
        $attributes = [
            'type' => CommunicationNoteType::Internal->value,
            'direction' => CommunicationDirection::Internal->value,
            'occurred_at' => self::occurredAt($item->detail('date'), $owner),
            'subject' => $title,
            'body' => $body,
            'visibility' => CommunicationVisibility::Private->value,
        ];
        $completed = (bool) $item->detail('completed');
        $due = $item->detail('due');
        $dueAt = $item->detail('due_at');
        if ($this->kind() === MailMigrationKind::Tasks && ! $completed && ! is_string($due)) {
            // Eine offene Aufgabe ohne Fälligkeit bliebe sonst in keiner Wiedervorlage sichtbar.
            $due = Tz::today($organization)->toDateString();
        }
        if (is_string($due) && ! $completed) {
            $attributes += [
                'next_action' => $title,
                'next_action_due_at' => is_string($dueAt)
                    ? CarbonImmutable::parse($dueAt)->utc()->toDateTimeString()
                    : CarbonImmutable::parse($due . ' 09:00:00', Tz::ofUser($owner))->utc()->toDateTimeString(),
                'next_action_user_id' => (int) $owner->getKey(),
            ];
        }
        $note = $this->notes->create($organization, $owner, $attributes);
        $this->origin->record($owner, $this->kind(), $item, $note);

        return MailMigrationOutcome::done($note);
    }

    /**
     * Eintrag aus Titel, Text und optional Datum, Fälligkeit (Tag, oder genau
     * als `due_at` in UTC), Erledigt, Hinweisen und einer Kennung der Quelle.
     *
     * @param  array{title: string|null, body: string|null, date?: string|null, due?: string|null, due_at?: string|null, completed?: bool, notices?: list<string>, uid?: string|null}  $values
     * @param  array<string, true>  $seen  Kennungen dieser Datei
     */
    protected function entry(User $owner, MailMigrationRun $run, array $values, array &$seen): MailMigrationEntry {
        $body = StringHelper::trimToNull($values['body']);
        $title = StringHelper::trimToNull($values['title']) ?? self::firstLine($body);
        $notices = $values['notices'] ?? [];
        if ($body !== null && mb_strlen($body) > self::BODY_MAX) {
            $notices[] = 'text_truncated';
        }
        $preview = [
            'title' => $title !== null ? StringHelper::truncate($title, self::TITLE_MAX, '…') : null,
            'body' => $body !== null ? StringHelper::truncate($body, self::BODY_MAX, '…') : null,
            'date' => $values['date'] ?? null,
            'due' => $values['due'] ?? null,
            'due_at' => $values['due_at'] ?? null,
            'completed' => (bool) ($values['completed'] ?? false),
            'notices' => $notices,
            // Erledigte Aufgaben sind wählbar, aber nicht vorausgewählt.
            'deselect' => (bool) ($values['completed'] ?? false),
        ];
        if ($preview['title'] === null) {
            return MailMigrationEntry::failed($preview, 'no_title');
        }
        $uid = StringHelper::trimToNull($values['uid'] ?? null);
        // Mit UID erkennt eine spätere Übernahme dieselbe Aufgabe auch nach Änderungen an Text oder Fälligkeit.
        $identity = (string) CryptoHelper::hash($this->kind()->value . '|' . ($uid !== null
            ? 'uid|' . $uid
            : $preview['title'] . '|' . ($preview['due'] ?? '') . '|' . ($preview['body'] ?? '')));
        if (isset($seen[$identity])) {
            return MailMigrationEntry::duplicate($preview + ['duplicate_of' => 'file'], $identity);
        }
        $seen[$identity] = true;
        if ($this->origin->existing($owner, $this->kind(), (int) $run->organization_id, $identity) !== null) {
            return MailMigrationEntry::duplicate($preview + ['duplicate_of' => 'notes'], $identity);
        }

        return new MailMigrationEntry($preview, $identity, MailMigrationItemState::Pending);
    }

    protected function assertAllowed(User $owner): void {
        if (! Gate::forUser($owner)->allows('create', CommunicationNote::class)) {
            throw MailMigrationUpload::reject('forbidden');
        }
    }

    protected static function firstLine(?string $body): ?string {
        if ($body === null) {
            return null;
        }
        foreach (preg_split('/\R/u', $body) ?: [] as $line) {
            $line = StringHelper::trimToNull($line);
            if ($line !== null) {
                return $line;
            }
        }

        return null;
    }

    private static function occurredAt(mixed $date, User $owner): string {
        $day = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null;

        return $day !== null
            ? CarbonImmutable::parse($day . ' 09:00:00', Tz::ofUser($owner))->utc()->toDateTimeString()
            : CarbonImmutable::now('UTC')->toDateTimeString();
    }
}
