<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageSearchDomain.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Search;

use App\Enums\MailClient\{MailFolderRole, MailRight};
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Services\MailClient\Organize\MailListQuery;
use App\Services\Search\Contracts\SearchDomain;
use App\Services\Search\Dto\SearchDomainFilters;
use App\Support\CarbonFmt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Gate;

/**
 * Treffergruppe „E-Mails“ der globalen Suche (MVP-2088). Gesucht wird nur in
 * Betreff und Absender des Zwischenspeichers und nur in Postfächern mit
 * aktueller Mitgliedschaft; Rolle und Organisationsrecht öffnen kein fremdes
 * Postfach. Nichts davon gelangt in den organisationsweiten Suchindex, und
 * Anfragen mit API-Token (MCP) erhalten die Gruppe nicht.
 */
final class MailMessageSearchDomain implements SearchDomain {
    private const array HIDDEN_ROLES = [MailFolderRole::Junk, MailFolderRole::Trash];

    public function key(): string {
        return 'mail';
    }

    public function label(): string {
        return (string) __('mailclient_organize.search.label');
    }

    public function icon(): string {
        return 'mail';
    }

    public function order(): int {
        return 24;
    }

    public function available(User $user): bool {
        // Token-Aufrufe (MCP, API) tragen eine gespeicherte Token-ID, Sitzungen nicht.
        return data_get($user->currentAccessToken(), 'id') === null
            && Gate::forUser($user)->allows('viewAny', MailAccount::class);
    }

    public function search(User $user, int $organizationId, string $term, SearchDomainFilters $filters, int $limit): array {
        if ($filters->customer !== null || ! $this->available($user)) {
            return [];
        }

        $matching = MailMessage::query()->withoutGlobalScopes()
            ->accessibleTo($user, MailRight::Read)
            ->present()
            ->where('mail_messages.organization_id', $organizationId)
            ->whereNotIn('mail_messages.mail_folder_id', MailFolder::query()->withoutGlobalScopes()
                ->accessibleTo($user, MailRight::Read)
                ->whereIn('mail_folders.role', array_map(static fn (MailFolderRole $role): string => $role->value, self::HIDDEN_ROLES))
                ->select('mail_folders.id'))
            ->where(static fn (Builder $match) => $match->whereLikeEscaped('mail_messages.subject', $term, 'both', 'and', true)
                ->orWhereLikeEscaped('mail_messages.from_address', $term, 'both', true)
                ->orWhereLikeEscaped('mail_messages.from_name', $term, 'both', true));
        if ($filters->person !== null) {
            // Person = zuständig im gemeinsamen Postfach (Bearbeitung im Team).
            $matching->whereExists(static fn (QueryBuilder $handling) => $handling->selectRaw('1')
                ->from('mail_message_handlings')
                ->whereColumn('mail_message_handlings.mail_account_id', 'mail_messages.mail_account_id')
                ->whereColumn('mail_message_handlings.stable_key', 'mail_messages.stable_key')
                ->where('mail_message_handlings.assigned_user_id', $filters->person));
        }
        $filters->range($matching, 'mail_messages.received_at');

        // Dieselbe Nachricht in zwei Ordnern (Labels) zählt einmal.
        return array_values(MailListQuery::firstOfEach($matching)
            ->with('account:id,name')
            ->orderByDesc('mail_messages.received_at')
            ->orderByDesc('mail_messages.id')
            ->limit($limit)
            ->get(['mail_messages.id', 'mail_messages.mail_account_id', 'mail_messages.subject', 'mail_messages.from_address', 'mail_messages.from_name', 'mail_messages.received_at'])
            ->map(static fn (MailMessage $message): array => [
                'id' => (string) $message->sqid,
                'title' => (string) ($message->subject ?? __('mailclient.mailbox.no_subject')),
                'subtitle' => implode(' · ', array_filter([
                    $message->from_name ?? $message->from_address,
                    $message->account?->name,
                    $message->received_at !== null ? CarbonFmt::fdate(CarbonFmt::orgTz($message->received_at)) : null,
                ], static fn (?string $part): bool => $part !== null && $part !== '')),
                'url' => route('mailclient.messages.show', $message),
            ])
            ->all());
    }
}
