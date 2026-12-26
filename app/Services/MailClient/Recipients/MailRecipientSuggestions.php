<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailRecipientSuggestions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Recipients;

use App\Enums\MailClient\{MailFolderRole, MailRight};
use App\Models\MailClient\{MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Services\Contacts\AddressBook\Dto\RecipientSuggestion;
use App\Services\Contacts\AddressBook\RecipientDirectory;
use App\Services\MailClient\Compose\MailAddressList;
use Illuminate\Database\Eloquent\Builder;

/**
 * Empfängervorschläge des Verfassen-Dialogs (MVP-2086): Kontakte aus
 * {@see RecipientDirectory} und dahinter die Mailpartner der Postfächer, die
 * die Person lesen darf — Absender empfangener und Empfänger gesendeter Mails,
 * ohne Papierkorb und Spam. Nichts davon geht in einen Cache.
 */
final class MailRecipientSuggestions {
    public const int LIMIT = 10;

    /** Nachrichten je Richtung, aus denen Partner gelesen werden. */
    private const int MESSAGES = 60;

    public function __construct(private readonly RecipientDirectory $directory) {}

    /** @return list<array{address: string, name: string|null, source: string, hint: string|null, value: string, source_label: string}> */
    public function search(User $user, int $organizationId, string $term): array {
        $term = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $term));
        if (mb_strlen($term) < RecipientDirectory::MIN_TERM || $user->isCustomer() || $user->isDeactivated()) {
            return [];
        }
        $contacts = $this->directory->search($user, $organizationId, $term, self::LIMIT);
        $suggestions = count($contacts) >= self::LIMIT ? $contacts : RecipientDirectory::unique([...$contacts, ...$this->partners($user, $term)], self::LIMIT);

        return array_values(array_filter(array_map(static function (RecipientSuggestion $s): ?array {
            if (! MailAddressList::isAcceptable($s->address)) {
                return null;
            }

            return $s->toArray() + [
                'value' => MailAddressList::format([['address' => $s->address, 'name' => $s->name]]),
                'source_label' => (string) __('address_book.source.' . $s->source),
            ];
        }, $suggestions)));
    }

    /** @return list<RecipientSuggestion> */
    private function partners(User $user, string $term): array {
        $found = [];
        $senders = $this->messages($user)
            // Im Gesendet- und Entwurfsordner ist der Absender die Person selbst.
            ->whereNotIn('mail_folder_id', MailFolder::query()->whereIn('role', [MailFolderRole::Sent->value, MailFolderRole::Drafts->value, MailFolderRole::Trash->value, MailFolderRole::Junk->value])->select('id'))
            ->whereNotNull('from_address')
            ->where(fn (Builder $q) => $q->whereLikeEscaped('from_address', $term)->orWhereLikeEscaped('from_name', $term))
            ->orderByDesc('received_at')
            ->limit(self::MESSAGES)
            ->get(['id', 'from_address', 'from_name']);
        foreach ($senders as $message) {
            $found[] = RecipientDirectory::suggestion($message->from_address, $message->from_name, 'mail', null, $term);
        }

        $sent = $this->messages($user)
            ->whereIn('mail_folder_id', MailFolder::query()->where('role', MailFolderRole::Sent->value)->select('id'))
            ->where(fn (Builder $q) => $q->whereLikeEscaped('to_addresses', $term, 'both', 'and', true)->orWhereLikeEscaped('cc_addresses', $term, 'both', true))
            ->orderByDesc('sent_at')
            ->limit(self::MESSAGES)
            ->get(['id', 'to_addresses', 'cc_addresses']);
        foreach ($sent as $message) {
            foreach ([...($message->to_addresses ?? []), ...($message->cc_addresses ?? [])] as $entry) {
                $found[] = RecipientDirectory::suggestion($entry['address'], $entry['name'], 'mail', null, $term);
            }
        }

        return array_values(array_filter($found));
    }

    /** @return Builder<MailMessage> */
    private function messages(User $user): Builder {
        return MailMessage::query()->accessibleTo($user, MailRight::Read)->present();
    }
}
