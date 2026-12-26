<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailLinkedObjects.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Organize;

use App\Models\Communication\CommunicationNote;
use App\Models\Integration\ExternalReference;
use App\Models\MailClient\{MailFollowUpLink, MailMessage};
use App\Models\Platform\User;
use App\Services\Mail\{MailIntakeService, ParsedMessage};
use App\Services\MailClient\Filing\MailFilingService;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Facades\Gate;

/**
 * Was zu den Nachrichten einer Liste verknüpft ist (MVP-2088): Ablagen in der
 * Fachakte (dieselben Verweise wie {@see MailFilingService::filings()}) und
 * Nachverfolgungen (MVP-2087, `mail_followup_links`), für eine ganze Seite in
 * wenigen Abfragen. Gezeigt wird nur, was die Person am Objekt sehen darf.
 * Der Aufrufer liefert nur Nachrichten, die die Person lesen darf.
 */
final class MailLinkedObjects {
    /**
     * @param  iterable<MailMessage>  $messages
     * @return array<int, list<array{icon: string, label: string}>> Nachricht → Verknüpfungen
     */
    public function forMessages(User $viewer, iterable $messages): array {
        $gate = Gate::forUser($viewer);
        $byKey = [];
        $byStable = [];
        foreach ($messages as $message) {
            $byStable[(int) $message->mail_account_id][(string) $message->stable_key][] = (int) $message->getKey();
            $bare = ParsedMessage::bareMessageId(MailFilingService::externalId($message));
            if ($bare !== null) {
                foreach ([$bare, '<' . $bare . '>'] as $key) {
                    $byKey[(int) $message->organization_id][$key][] = (int) $message->getKey();
                }
            }
        }

        /** @var array<int, array<string, array{icon: string, label: string}>> $out */
        $out = [];
        foreach ($byKey as $organizationId => $keys) {
            foreach ($this->filings($gate, $organizationId, $keys) as [$messageIds, $note]) {
                foreach ($messageIds as $messageId) {
                    $out[$messageId][$note->getMorphClass() . ':' . $note->id] =['icon' => 'folder_shared', 'label' => $note->notableKindLabel() . ': ' . $note->notableLabel()];
                }
            }
        }
        foreach ($this->followUps($gate, $byStable) as [$messageIds, $link]) {
            $linkable = $link->linkable;
            if (! $linkable instanceof Model) {
                continue;
            }
            foreach ($messageIds as $messageId) {
                $out[$messageId][$linkable->getMorphClass() . ':' . $linkable->getKey()] ??= ['icon' => 'link', 'label' => self::label($linkable)];
            }
        }

        return array_map(array_values(...), $out);
    }

    /**
     * @param  array<string, list<int>>  $keys  Verweisschlüssel → Nachrichten
     * @return list<array{0: list<int>, 1: CommunicationNote}>
     */
    private function filings(GateContract $gate, int $organizationId, array $keys): array {
        $references = ExternalReference::query()
            ->forPlugin($organizationId, MailIntakeService::PLUGIN_ID, MailIntakeService::EXTERNAL_TYPE)
            ->whereIn('external_id', array_map('strval', array_keys($keys)))
            ->forReferenceableType(CommunicationNote::class)
            ->get(['external_id', 'referenceable_id']);
        if ($references->isEmpty()) {
            return [];
        }

        $notes = CommunicationNote::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereKey($references->pluck('referenceable_id')->unique()->all())
            ->whereNull('deleted_at')
            ->with('notable')
            ->get()
            ->filter(static fn (CommunicationNote $note): bool => $gate->allows('view', $note))
            ->keyBy('id');

        $out = [];
        foreach ($references as $reference) {
            $note = $notes->get((int) $reference->referenceable_id);
            if ($note instanceof CommunicationNote) {
                $out[] = [$keys[(string) $reference->external_id] ?? [], $note];
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, list<int>>>  $byStable  Konto → stabiler Schlüssel → Nachrichten
     * @return list<array{0: list<int>, 1: MailFollowUpLink}>
     */
    private function followUps(GateContract $gate, array $byStable): array {
        if ($byStable === []) {
            return [];
        }
        $links = MailFollowUpLink::query()->withoutGlobalScopes()
            ->where(static function (Builder $match) use ($byStable): void {
                foreach ($byStable as $accountId => $keys) {
                    $match->orWhere(static fn (Builder $q) => $q->where('mail_account_id', $accountId)->whereIn('stable_key', array_map('strval', array_keys($keys))));
                }
            })
            ->with('linkable')
            ->orderBy('id')
            ->get();

        $out = [];
        foreach ($links as $link) {
            if ($link->linkable instanceof Model && $gate->allows('view', $link->linkable)) {
                $out[] = [$byStable[(int) $link->mail_account_id][(string) $link->stable_key] ?? [], $link];
            }
        }

        return $out;
    }

    private static function label(Model $linkable): string {
        $kind = (string) __('entity-types.' . class_basename($linkable));
        $loaded = $linkable->getAttributes();
        foreach (['title', 'name', 'subject'] as $attribute) {
            $value = array_key_exists($attribute, $loaded) ? $linkable->getAttribute($attribute) : null;
            if (is_string($value) && trim($value) !== '') {
                return $kind . ': ' . $value;
            }
        }

        return $kind;
    }
}
