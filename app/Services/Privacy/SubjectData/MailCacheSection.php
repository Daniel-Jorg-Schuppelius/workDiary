<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCacheSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Enums\Communication\CommunicationDirection;
use App\Enums\MailClient\{MailAccountKind, MailFolderRole};
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Models\Platform\User;
use CommonToolkit\Helper\Data\EmailHelper;
use Generator;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Collection;

/**
 * Mails im Zwischenspeicher des Mailclients (MVP-2093) als Liste: Datum,
 * Postfach, Ordner, Richtung, Betreff. Text, Vorschau und Anhänge liegen beim
 * Anbieter und gehören nicht in die Auskunft (Entscheidung des Inhabers).
 *
 * Beschäftigte erhalten ihre persönlichen Postfächer ganz; alle Betroffenen die
 * Mails anderer Postfächer, in denen ihre Adresse als Absender, Empfänger, Cc,
 * Bcc oder Antwortadresse steht. Treffer in persönlichen Postfächern anderer
 * sind private Einträge: deren Eigentümer erfahren es ohne Inhalt.
 */
class MailCacheSection extends AbstractSubjectSection implements DisclosesPrivateRecords {
    use NamesMailboxes;

    /** Adresslisten im JSON-Format `[{address, name}]`; der Absender steht in `from_address`. */
    private const array ADDRESS_LISTS = ['to_addresses', 'cc_addresses', 'bcc_addresses', 'reply_to_addresses'];

    public function key(): string {
        return 'mail_cache';
    }

    public function title(): string {
        return (string) __('mailclient.privacy.cache_title');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        $organizationId = (int) $subject->getAttribute('organization_id');
        $employeeId = $this->employeeId($subject);
        $accounts = $this->accounts($organizationId);
        $addresses = $this->addresses($subject, $accounts, $employeeId);

        $families = [];
        if ($employeeId !== null) {
            $families[] = $this->messages('mail_messages_own', (string) __('mailclient.privacy.family.messages_own'), $organizationId, $this->own($accounts, $employeeId), null);
        }
        $families[] = $this->messages('mail_messages_personal', (string) __('mailclient.privacy.family.messages_personal'), $organizationId, $this->personalOfOthers($accounts, $employeeId), $addresses);
        $families[] = $this->messages('mail_messages_shared', (string) __('mailclient.privacy.family.messages_shared'), $organizationId, $accounts->filter(static fn (MailAccount $account): bool => $account->kind === MailAccountKind::Shared), $addresses);

        return ['families' => $families];
    }

    public function privateRecordOwners(Model $subject): array {
        $organizationId = (int) $subject->getAttribute('organization_id');
        $employeeId = $this->employeeId($subject);
        $accounts = $this->accounts($organizationId);
        $personal = $this->personalOfOthers($accounts, $employeeId)->filter(static fn (MailAccount $account): bool => $account->owner_user_id !== null);

        $owners = [];
        foreach ($this->matches($organizationId, $personal, $this->addresses($subject, $accounts, $employeeId)) as $message) {
            $owner = (int) $personal[$message->mail_account_id]->owner_user_id;
            $owners[$owner] = ($owners[$owner] ?? 0) + 1;
        }

        return $owners;
    }

    /** Beschäftigte haben eigene Postfächer; Portalnutzer und Parteien nicht. */
    private function employeeId(Model $subject): ?int {
        return $subject instanceof User && ! $subject->isCustomer() ? (int) $subject->id : null;
    }

    /** @return Collection<int, MailAccount> nach ID */
    private function accounts(int $organizationId): Collection {
        return MailAccount::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->get(['id', 'kind', 'owner_user_id', 'email_address', 'graph_mailbox_address'])
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, MailAccount>  $accounts
     * @return Collection<int, MailAccount>
     */
    private function own(Collection $accounts, int $employeeId): Collection {
        return $accounts->filter(static fn (MailAccount $account): bool => $account->kind === MailAccountKind::Personal && (int) $account->owner_user_id === $employeeId);
    }

    /**
     * @param  Collection<int, MailAccount>  $accounts
     * @return Collection<int, MailAccount>
     */
    private function personalOfOthers(Collection $accounts, ?int $employeeId): Collection {
        return $accounts->filter(static fn (MailAccount $account): bool => $account->kind === MailAccountKind::Personal
            && ($employeeId === null || (int) $account->owner_user_id !== $employeeId));
    }

    /**
     * Adresse der Person, bei Beschäftigten zusätzlich die ihrer persönlichen Postfächer.
     *
     * @param  Collection<int, MailAccount>  $accounts
     * @return list<string>
     */
    private function addresses(Model $subject, Collection $accounts, ?int $employeeId): array {
        $addresses = [(string) $subject->getAttribute('email')];
        if ($employeeId !== null) {
            foreach ($this->own($accounts, $employeeId) as $account) {
                $addresses[] = $account->email_address;
                $addresses[] = (string) $account->graph_mailbox_address;
            }
        }

        return array_values(array_unique(array_filter(array_map(static fn (string $address): string => EmailHelper::normalize($address), $addresses))));
    }

    /**
     * @param  Collection<int, MailAccount>  $accounts
     * @param  list<string>|null  $addresses  null = alle Mails der Postfächer
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, details?: array<string, int|string>, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function messages(string $table, string $label, int $organizationId, Collection $accounts, ?array $addresses): array {
        $folders = $accounts->isEmpty() ? collect() : MailFolder::query()->withoutGlobalScopes()
            ->whereIn('mail_account_id', $accounts->keys()->all())
            ->get(['id', 'name', 'role'])
            ->keyBy('id');

        return $this->rowFamily(
            $table,
            $label,
            [
                'date' => (string) __('mailclient.privacy.column.date'),
                'mailbox' => (string) __('mailclient.privacy.column.mailbox'),
                'folder' => (string) __('mailclient.privacy.column.folder'),
                'direction' => (string) __('mailclient.privacy.column.direction'),
                'subject' => (string) __('mailclient.privacy.column.subject'),
            ],
            $this->matches($organizationId, $accounts, $addresses),
            function (MailMessage $message) use ($organizationId, $accounts, $folders): array {
                /** @var MailFolder|null $folder */
                $folder = $folders->get($message->mail_folder_id);

                return [
                    $this->str($message->received_at ?? $message->sent_at),
                    $this->mailboxLabel($organizationId, $message->mail_account_id),
                    $this->str($folder?->name),
                    $this->direction($message, $accounts[$message->mail_account_id], $folder)->label(),
                    $this->str($message->subject),
                ];
            },
            static fn (MailMessage $message): mixed => $message->received_at ?? $message->sent_at,
            [(string) __('mailclient.privacy.content_label') => (string) __('mailclient.privacy.content_note')],
        );
    }

    /**
     * Grob in SQL (Teilstring, ohne Groß- und Kleinschreibung), genau in PHP:
     * Der Teilstring träfe auch `xmax@…` oder `…test.org`.
     *
     * @param  Collection<int, MailAccount>  $accounts
     * @param  list<string>|null  $addresses
     * @return Generator<int, MailMessage>
     */
    private function matches(int $organizationId, Collection $accounts, ?array $addresses): Generator {
        if ($accounts->isEmpty() || $addresses === []) {
            return;
        }
        $query = MailMessage::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereIn('mail_account_id', $accounts->keys()->all())
            ->select(['id', 'mail_account_id', 'mail_folder_id', 'subject', 'from_address', ...self::ADDRESS_LISTS, 'sent_at', 'received_at']);
        if ($addresses !== null) {
            $query->where(static function (Builder $any) use ($addresses): void {
                foreach ($addresses as $address) {
                    foreach (['from_address', ...self::ADDRESS_LISTS] as $column) {
                        $any->orWhereLikeEscaped($column, $address, 'both', true);
                    }
                }
            });
        }

        foreach ($query->orderBy('received_at')->orderBy('id')->cursor() as $message) {
            /** @var MailMessage $message */
            if ($addresses === null || $this->mentions($message, $addresses)) {
                yield $message;
            }
        }
    }

    /** @param list<string> $addresses */
    private function mentions(MailMessage $message, array $addresses): bool {
        $found = [EmailHelper::normalize((string) $message->from_address)];
        foreach (self::ADDRESS_LISTS as $column) {
            foreach ((array) $message->getAttribute($column) as $entry) {
                $found[] = EmailHelper::normalize(is_array($entry) ? (string) ($entry['address'] ?? '') : '');
            }
        }

        return array_intersect($addresses, $found) !== [];
    }

    /** Ausgehend liegt im Gesendet- oder Entwurfsordner oder trägt die Adresse des Postfachs als Absender. */
    private function direction(MailMessage $message, MailAccount $account, ?MailFolder $folder): CommunicationDirection {
        if (in_array($folder?->role, [MailFolderRole::Sent, MailFolderRole::Drafts], true)) {
            return CommunicationDirection::Outbound;
        }
        $from = EmailHelper::normalize((string) $message->from_address);
        $own = array_map(static fn (?string $address): string => EmailHelper::normalize((string) $address), [$account->email_address, $account->graph_mailbox_address]);

        return $from !== '' && in_array($from, $own, true) ? CommunicationDirection::Outbound : CommunicationDirection::Inbound;
    }
}
