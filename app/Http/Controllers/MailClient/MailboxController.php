<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailboxController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\{MailFolderRole, MailRight};
use App\Http\Controllers\Concerns\ResolvesGlobalDateRange;
use App\Http\Controllers\Controller;
use App\Jobs\MailClient\SyncMailAccountJob;
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Organize\{MailCategories, MailLinkedObjects, MailListQuery, MailListScope, MailShortcuts};
use App\Support\{SortableQuery, Tz};
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

/**
 * Postfachseite „E-Mail“ (Feature 209, MVP-2038): Liste eines Ordners, aller
 * Ordner eines Postfachs oder aller lesbaren Postfächer (MVP-2088) aus dem
 * Zwischenspeicher, nur über zugängliche Konten. Die Liste folgt dem Zeitraum
 * der Kopfzeile, ungelesene Mails stehen immer darin. Gesucht wird nur im
 * abgeglichenen Bestand; die Seite nennt, ab wann er reicht. Zähler,
 * Favoriten und Suchordner werden je Aufruf frisch ermittelt, damit ein
 * Entzug der Mitgliedschaft sofort wirkt.
 */
class MailboxController extends Controller {
    use ResolvesGlobalDateRange;

    private const int PER_PAGE = 50;

    /** @var array<string, string> */
    private const array SORTS = [
        'received' => 'mail_messages.received_at',
        'from' => 'mail_messages.from_address',
        'subject' => 'mail_messages.subject',
    ];

    /** Sonderordner vorn in dieser Reihenfolge, eigene Ordner danach nach Pfad. */
    private const array ROLE_ORDER = [
        MailFolderRole::Inbox,
        MailFolderRole::Drafts,
        MailFolderRole::Sent,
        MailFolderRole::Archive,
        MailFolderRole::Junk,
        MailFolderRole::Trash,
    ];

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailListQuery $lists,
        private readonly MailCategories $categories,
        private readonly MailLinkedObjects $linked,
        private readonly MailShortcuts $shortcuts,
    ) {}

    public function index(Request $request): View {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        $accounts = $this->access->accounts($user);
        $allFolders = MailFolder::query()->accessibleTo($user, MailRight::Read)->get();
        $unreadByFolder = MailMessage::query()->accessibleTo($user, MailRight::Read)->present()
            ->where('mail_messages.is_read', false)
            ->groupBy('mail_messages.mail_folder_id')
            ->selectRaw('mail_messages.mail_folder_id AS folder_id, COUNT(*) AS unread')
            ->pluck('unread', 'folder_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
        $unreadByAccount = $this->unreadByAccount($allFolders, $unreadByFolder);

        $scope = $this->lists->scope($user, $request->query(), $accounts, $allFolders) ?? new MailListScope(null, null);
        $account = $scope->account;
        $folders = $account === null ? new Collection : $this->ordered($allFolders->where('mail_account_id', $account->id)->values());

        [$sort, $dir] = SortableQuery::resolve($request, self::SORTS, 'received', 'desc');
        $listing = $this->lists->listing($user, $scope, Tz::dayBounds(...$this->globalDateRangeBounds()), self::SORTS[$sort], $dir);
        $messages = $listing === null
            ? new LengthAwarePaginator([], 0, self::PER_PAGE)
            : $listing->paginate(self::PER_PAGE)->withQueryString();
        $page = $messages->getCollection();

        return view('mailclient.index', [
            'accounts' => $accounts,
            'account' => $account,
            // Postfach für Verfassen und Hinweise, auch in der Ansicht über alle Postfächer.
            'homeAccount' => $account ?? $accounts->first(),
            'scope' => $scope,
            'folders' => $folders,
            'folder' => $scope->folder,
            'depths' => $this->depths($folders),
            'unreadByFolder' => $unreadByFolder,
            'unreadByAccount' => $unreadByAccount,
            'unreadTotal' => array_sum($unreadByAccount),
            'messages' => $messages,
            'filters' => [
                'q' => $scope->term,
                'unread' => $scope->unread,
                'flagged' => $scope->flagged,
                'category' => $scope->category?->sqid,
            ],
            'categoryOptions' => $scope->allAccounts ? $this->categories->forUser($user) : ($account === null ? new Collection : $this->categories->forAccount($user, $account)),
            'categoriesByMessage' => $this->categories->forMessages($user, $page),
            'linkedByMessage' => $this->linked->forMessages($user, $page),
            'favorites' => $this->shortcuts->favorites($user, $accounts, $allFolders),
            'searchFolders' => $this->shortcuts->searchFolders($user, $accounts, $allFolders),
            'accountFavorite' => $account === null || $scope->allAccounts ? null : $this->shortcuts->favoriteId($user, $account, null),
            'folderFavorite' => $account === null || $scope->folder === null ? null : $this->shortcuts->favoriteId($user, $account, $scope->folder),
            'hasActiveFilters' => $scope->hasFilters(),
            'syncedFrom' => $this->lists->syncedFrom($user, $scope),
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    /** „Jetzt abrufen“: reiht den Abgleich ein und antwortet sofort. */
    public function sync(MailAccount $account): RedirectResponse {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($this->access->allows($user, $account, MailRight::Read), 404);

        if (! $account->status->allowsSync()) {
            return redirect()->toList('mailclient.index')
                ->with('error', __('mailclient.mailbox.sync_not_possible', ['status' => $account->status->label()]));
        }

        SyncMailAccountJob::dispatch((int) $account->id, (int) $user->id);

        return redirect()->toList('mailclient.index')->with('success', __('mailclient.mailbox.sync_queued'));
    }

    /**
     * @param  Collection<int, MailFolder>  $folders
     * @return Collection<int, MailFolder>
     */
    private function ordered(Collection $folders): Collection {
        $rank = array_flip(array_map(static fn (MailFolderRole $role): string => $role->value, self::ROLE_ORDER));

        return $folders->sortBy([
            static fn (MailFolder $a, MailFolder $b): int => ($rank[$a->role->value] ?? count($rank)) <=> ($rank[$b->role->value] ?? count($rank)),
            static fn (MailFolder $a, MailFolder $b): int => strnatcasecmp((string) $a->path, (string) $b->path),
        ])->values();
    }

    /**
     * Einrückung je Ordner nach der Elternkette.
     *
     * @param  Collection<int, MailFolder>  $folders
     * @return array<int, int>
     */
    private function depths(Collection $folders): array {
        $parents = $folders->pluck('parent_id', 'id')->all();
        $depths = [];
        foreach (array_keys($parents) as $id) {
            $depth = 0;
            for ($parent = $parents[$id]; $parent !== null && isset($parents[$parent]) && $depth < 10; $parent = $parents[$parent]) {
                $depth++;
            }
            $depths[$id] = $depth;
        }

        return $depths;
    }

    /**
     * @param  Collection<int, MailFolder>  $folders
     * @param  array<int, int>  $unreadByFolder
     * @return array<int, int>
     */
    private function unreadByAccount(Collection $folders, array $unreadByFolder): array {
        $totals = [];
        foreach ($folders as $folder) {
            if (! in_array($folder->role, MailListQuery::UNCOUNTED_ROLES, true)) {
                $totals[(int) $folder->mail_account_id] = ($totals[(int) $folder->mail_account_id] ?? 0) + ($unreadByFolder[(int) $folder->id] ?? 0);
            }
        }

        return $totals;
    }
}
