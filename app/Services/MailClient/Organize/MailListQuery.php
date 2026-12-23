<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailListQuery.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Organize;

use App\Enums\MailClient\{MailFolderRole, MailRight};
use App\Models\MailClient\{MailAccount, MailCategory, MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Support\SqidEncoder;
use Carbon\CarbonInterface;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\{DB, Date};

/**
 * Abfrage der Postfachliste (MVP-2038, MVP-2088) für Seite, Suchordner und
 * Zähler: nur lesbare Postfächer, beim Anbieter vorhandene Nachrichten. Über
 * mehrere Ordner zählt jede Nachricht je Postfach einmal (gleicher stabiler
 * Schlüssel in zwei Ordnern, etwa Labels). Papierkorb und Spam gehören nie zu
 * „Alle Ordner“.
 */
final class MailListQuery {
    public const int SEARCH_MAX_LENGTH = 120;

    /** Ungelesenes hier zählt nicht zum Postfach und fehlt in „Alle Ordner“. */
    public const array UNCOUNTED_ROLES = [MailFolderRole::Junk, MailFolderRole::Trash];

    /** @var list<string> */
    private const array RECIPIENT_COLUMNS = ['mail_messages.to_addresses', 'mail_messages.cc_addresses', 'mail_messages.bcc_addresses'];

    /**
     * Gerüst der JSON-Adresslisten: Ein Suchbegriff daraus („name“, „null“)
     * träfe jede Zeile, solche Begriffe suchen nur in Betreff und Absender.
     */
    private const string RECIPIENT_JSON_SKELETON = '[{"address":"","name":null}]';

    public function __construct(
        private readonly SqidEncoder $sqids,
        private readonly MailCategories $categories,
    ) {}

    /**
     * Ansicht aus Adressparametern. Mit `$strict` (Suchordner) ergibt eine nicht
     * mehr lesbare Angabe null; sonst fällt die Seite auf das erste Postfach
     * und den Posteingang zurück und lässt fremde Kategorien weg.
     *
     * @param  array<array-key, mixed>  $params
     * @param  Collection<int, MailAccount>  $accounts  lesbare Postfächer
     * @param  Collection<int, MailFolder>  $folders  Ordner dieser Postfächer
     */
    public function scope(User $user, array $params, Collection $accounts, Collection $folders, bool $strict = false): ?MailListScope {
        $rawAccount = $params['account'] ?? null;
        $rawFolder = $params['folder'] ?? null;
        $allAccounts = $rawAccount === MailListScope::ALL;

        $account = null;
        $folder = null;
        $allFolders = false;
        if (! $allAccounts) {
            $requested = $this->decoded(MailAccount::class, $rawAccount);
            $account = $requested !== null ? $accounts->find($requested) : null;
            if ($account === null && $strict && is_string($rawAccount) && $rawAccount !== '') {
                return null;
            }
            $account ??= $accounts->first();
            if ($account === null) {
                return $strict ? null : new MailListScope(null, null);
            }

            $selectable = $folders->where('mail_account_id', $account->id)->where('is_selectable', true);
            $allFolders = $rawFolder === MailListScope::ALL;
            if (! $allFolders) {
                $requestedFolder = $this->decoded(MailFolder::class, $rawFolder);
                $folder = $selectable->firstWhere('id', $requestedFolder);
                if ($folder === null && $strict && is_string($rawFolder) && $rawFolder !== '') {
                    return null;
                }
                $folder ??= $selectable->first(static fn (MailFolder $f): bool => $f->role === MailFolderRole::Inbox) ?? $selectable->first();
            }
        }

        $category = null;
        $rawCategory = $params['category'] ?? null;
        if (is_string($rawCategory) && $rawCategory !== '') {
            $category = $this->categories->accessible($user, $this->decoded(MailCategory::class, $rawCategory));
            if ($category !== null && $account !== null && (int) $category->mail_account_id !== (int) $account->id) {
                $category = null;
            }
            if ($category === null && $strict) {
                return null;
            }
        }

        $rawTerm = $params['q'] ?? null;

        return new MailListScope(
            account: $account,
            folder: $folder,
            allAccounts: $allAccounts,
            allFolders: $allFolders,
            term: is_string($rawTerm) ? StringHelper::trimToNull(StringHelper::truncate($rawTerm, self::SEARCH_MAX_LENGTH, '')) : null,
            unread: StringHelper::parseBool($params['unread'] ?? null, false) === true,
            flagged: StringHelper::parseBool($params['flagged'] ?? null, false) === true,
            category: $category,
        );
    }

    /**
     * Treffer der Ansicht ohne Zeitraum, Doppelte und Sortierung; null, wenn
     * die Ansicht keinen Ordner hat.
     *
     * @return Builder<MailMessage>|null
     */
    public function matching(User $user, MailListScope $scope): ?Builder {
        if (! $scope->allAccounts && $scope->folder === null && ! $scope->allFolders) {
            return null;
        }

        $query = MailMessage::query()->accessibleTo($user, MailRight::Read)->present();
        if ($scope->allAccounts || $scope->allFolders) {
            $uncounted = MailFolder::query()->withoutGlobalScopes()
                ->accessibleTo($user, MailRight::Read)
                ->whereIn('mail_folders.role', array_map(static fn (MailFolderRole $role): string => $role->value, self::UNCOUNTED_ROLES))
                ->select('mail_folders.id');
            if ($scope->allFolders && $scope->account !== null) {
                $query->where('mail_messages.mail_account_id', $scope->account->id);
                $uncounted->where('mail_folders.mail_account_id', $scope->account->id);
            }
            $query->whereNotIn('mail_messages.mail_folder_id', $uncounted);
        } else {
            $query->where('mail_messages.mail_folder_id', $scope->folder?->id);
        }

        if ($scope->unread) {
            $query->where('mail_messages.is_read', false);
        }
        if ($scope->flagged) {
            $query->where('mail_messages.is_flagged', true);
        }
        if ($scope->category !== null) {
            $this->categories->constrain($query, $scope->category);
        }
        $term = $scope->term;
        if ($term !== null) {
            $inRecipients = ! str_contains(self::RECIPIENT_JSON_SKELETON, mb_strtolower($term));
            $query->where(static function (Builder $match) use ($term, $inRecipients): void {
                $match->whereLikeEscaped('mail_messages.subject', $term, 'both', 'and', true)
                    ->orWhereLikeEscaped('mail_messages.from_address', $term, 'both', true)
                    ->orWhereLikeEscaped('mail_messages.from_name', $term, 'both', true);
                // JSON-Text der Listen: Adressen sind ASCII, Namen darin stehen nur escapet und werden nicht sicher gefunden.
                foreach ($inRecipients ? self::RECIPIENT_COLUMNS : [] as $column) {
                    $match->orWhereLikeEscaped($column, $term, 'both', true);
                }
            });
        }

        return $query;
    }

    /**
     * Liste der Seite: Ungelesenes immer, Gelesenes im Zeitraum der Kopfzeile.
     *
     * @param  array{0: mixed, 1: mixed}  $period  Grenzen aus Tz::dayBounds()
     * @param  'asc'|'desc'  $dir
     * @return Builder<MailMessage>|null
     */
    public function listing(User $user, MailListScope $scope, array $period, string $sortColumn, string $dir): ?Builder {
        $matching = $this->matching($user, $scope);
        if ($matching === null) {
            return null;
        }
        $matching->where(static fn (Builder $inPeriod) => $inPeriod->where('mail_messages.is_read', false)
            ->orWhereBetween('mail_messages.received_at', $period));

        $query = $scope->spansFolders()
            ? self::firstOfEach($matching)->with(['folder:id,mail_account_id,name,role', 'account:id,name,email_address'])
            : $matching;
        if (! $scope->allAccounts && $scope->account !== null) {
            // Bearbeitung nur aus dem Konto der Ansicht, sonst träfe derselbe Schlüssel ein fremdes Postfach.
            $accountId = (int) $scope->account->id;
            $query->with(['handling' => static fn (HasOne $handling) => $handling->where('mail_message_handlings.mail_account_id', $accountId), 'handling.assignee:id,name']);
        }

        return $query->orderBy($sortColumn, $dir)->orderBy('mail_messages.id', $dir);
    }

    /** Ungelesene Treffer, jede Nachricht je Postfach einmal (Zähler der Suchordner). */
    public function unreadCount(User $user, MailListScope $scope): int {
        $matching = $this->matching($user, $scope);
        if ($matching === null) {
            return 0;
        }
        $matching->where('mail_messages.is_read', false);

        return DB::query()->fromSub($matching->toBase()->select(['mail_messages.mail_account_id', 'mail_messages.stable_key'])->distinct(), 'unread_keys')->count();
    }

    /**
     * Ab wann der Bestand der Ansicht vollständig abgeglichen ist: der späteste
     * der ältesten Eingänge je Ordner.
     */
    public function syncedFrom(User $user, MailListScope $scope): ?CarbonInterface {
        $matching = $this->matching($user, new MailListScope($scope->account, $scope->folder, $scope->allAccounts, $scope->allFolders));
        if ($matching === null) {
            return null;
        }
        $oldest = $matching->toBase()->whereNotNull('mail_messages.received_at')
            ->groupBy('mail_messages.mail_folder_id')
            ->selectRaw('MIN(mail_messages.received_at) AS oldest')
            ->pluck('oldest')
            ->filter()
            ->max();

        // Rohwert aus der Spalte steht wie beim datetime-Cast in der App-Zeitzone (UTC).
        return $oldest === null ? null : Date::parse((string) $oldest);
    }

    /**
     * Erste Zeile je Postfach und stabilem Schlüssel unter den Treffern.
     * Als abgeleitete Tabelle verbunden: MariaDB lieferte für `id IN (SELECT
     * MIN(id) … GROUP BY …)` mit innerem `NOT IN` keine Zeilen.
     *
     * @param  Builder<MailMessage>  $matching
     * @return Builder<MailMessage>
     */
    public static function firstOfEach(Builder $matching): Builder {
        $first = $matching->toBase()->selectRaw('MIN(mail_messages.id) AS first_id')->groupBy('mail_messages.mail_account_id', 'mail_messages.stable_key');

        return MailMessage::query()->withoutGlobalScopes()
            ->joinSub($first, 'first_rows', 'first_rows.first_id', '=', 'mail_messages.id')
            ->select('mail_messages.*');
    }

    /** @param  class-string  $model */
    private function decoded(string $model, mixed $raw): ?int {
        return is_string($raw) && $raw !== '' && $raw !== MailListScope::ALL ? $this->sqids->decode($model, $raw) : null;
    }
}
