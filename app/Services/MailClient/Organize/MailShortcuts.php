<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailShortcuts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Organize;

use App\Enums\MailClient\MailFolderRole;
use App\Models\MailClient\{MailAccount, MailFolder};
use App\Models\Platform\{User, UserBookmark, UserFilterPreset};
use App\Support\SqidEncoder;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\Collection;

/**
 * Schnellzugriffe der Postfachseite (MVP-2088). Favoriten sind Lesezeichen
 * ({@see UserBookmark}, keine zweite Merkliste) auf Postfach oder Ordner,
 * Suchordner die gespeicherten Filter der Seite ({@see UserFilterPreset}).
 * Beides gehört der Person; gezeigt und gezählt wird nur, was sie heute noch
 * lesen darf.
 */
final class MailShortcuts {
    /** Bereich der gespeicherten Filter: der Routenname der Seite. */
    public const string PRESET_SCOPE = 'mailclient.index';

    /** Suchordner mit Zähler je Seitenaufruf; jeder kostet eine Abfrage. */
    public const int MAX_SEARCH_FOLDERS = 12;

    private const int MAX_LABEL = 120;

    public function __construct(
        private readonly SqidEncoder $sqids,
        private readonly MailListQuery $lists,
    ) {}

    /**
     * Favoriten, deren Postfach (und Ordner) die Person noch liest.
     *
     * @param  Collection<int, MailAccount>  $accounts  lesbare Postfächer
     * @param  Collection<int, MailFolder>  $folders  Ordner dieser Postfächer
     * @return list<array{id: int, account: MailAccount, folder: MailFolder|null}>
     */
    public function favorites(User $user, Collection $accounts, Collection $folders): array {
        $out = [];
        foreach ($user->bookmarks()->get(['id', 'url']) as $bookmark) {
            $target = $this->target((string) $bookmark->url, $accounts, $folders);
            if ($target !== null) {
                $out[] = ['id' => (int) $bookmark->id, ...$target];
            }
        }

        return $out;
    }

    /** Lesezeichen genau dieses Postfachs bzw. Ordners; null ohne. */
    public function favoriteId(User $user, MailAccount $account, ?MailFolder $folder): ?int {
        $accounts = new Collection([$account]);
        $folders = new Collection($folder !== null ? [$folder] : []);
        foreach ($this->favorites($user, $accounts, $folders) as $favorite) {
            if ($favorite['account']->is($account) && ($favorite['folder']?->id === $folder?->id)) {
                return $favorite['id'];
            }
        }

        return null;
    }

    /**
     * Setzt den Favoriten oder nimmt ihn weg; true, wenn er jetzt gesetzt ist.
     * Zugriff prüft der Aufrufer.
     */
    public function toggleFavorite(User $user, MailAccount $account, ?MailFolder $folder): bool {
        $existing = $this->favoriteId($user, $account, $folder);
        if ($existing !== null) {
            $user->bookmarks()->whereKey($existing)->delete();

            return false;
        }

        UserBookmark::create([
            'user_id' => $user->id,
            'label' => StringHelper::truncate($folder !== null ? self::folderLabel($folder) . ' · ' . $account->name : (string) $account->name, self::MAX_LABEL),
            'url' => route('mailclient.index', array_filter(['account' => $account->sqid, 'folder' => $folder?->sqid]), false),
            'icon' => $folder !== null ? 'folder' : 'inbox',
            'sort_order' => (int) $user->bookmarks()->max('sort_order') + 1,
        ]);

        return true;
    }

    /**
     * Gespeicherte Filter der Seite mit ungelesenen Treffern. Ein Filter, dessen
     * Postfach, Ordner oder Kategorie die Person nicht mehr liest, erscheint
     * hier nicht (in der Filterleiste bleibt nur ihr eigener Name).
     *
     * @param  Collection<int, MailAccount>  $accounts
     * @param  Collection<int, MailFolder>  $folders
     * @return list<array{preset: UserFilterPreset, unread: int}>
     */
    public function searchFolders(User $user, Collection $accounts, Collection $folders): array {
        $out = [];
        $presets = $user->filterPresets()->where('scope', self::PRESET_SCOPE)->limit(self::MAX_SEARCH_FOLDERS)->get(['id', 'name', 'query', 'is_default']);
        foreach ($presets as $preset) {
            $scope = $this->lists->scope($user, (array) $preset->query, $accounts, $folders, true);
            if ($scope !== null) {
                $out[] = ['preset' => $preset, 'unread' => $this->lists->unreadCount($user, $scope)];
            }
        }

        return $out;
    }

    public static function folderLabel(MailFolder $folder): string {
        return $folder->role === MailFolderRole::Custom ? (string) $folder->name : $folder->role->label();
    }

    /**
     * Postfach und Ordner eines Lesezeichens auf die Postfachseite.
     *
     * @param  Collection<int, MailAccount>  $accounts
     * @param  Collection<int, MailFolder>  $folders
     * @return array{account: MailAccount, folder: MailFolder|null}|null
     */
    private function target(string $url, Collection $accounts, Collection $folders): ?array {
        if ('/' . ltrim((string) parse_url($url, PHP_URL_PATH), '/') !== route('mailclient.index', [], false)) {
            return null;
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $rawAccount = $query['account'] ?? null;
        $rawFolder = $query['folder'] ?? null;
        $accountId = is_string($rawAccount) && $rawAccount !== '' ? $this->sqids->decode(MailAccount::class, $rawAccount) : null;
        $account = $accountId !== null ? $accounts->find($accountId) : null;
        if ($account === null || array_diff(array_keys($query), ['account', 'folder']) !== []) {
            return null;
        }
        if ($rawFolder === null) {
            return ['account' => $account, 'folder' => null];
        }
        $folderId = is_string($rawFolder) && $rawFolder !== '' ? $this->sqids->decode(MailFolder::class, $rawFolder) : null;
        $folder = $folders->first(static fn (MailFolder $f): bool => (int) $f->id === $folderId && (int) $f->mail_account_id === (int) $account->id);

        return $folder === null ? null : ['account' => $account, 'folder' => $folder];
    }
}
