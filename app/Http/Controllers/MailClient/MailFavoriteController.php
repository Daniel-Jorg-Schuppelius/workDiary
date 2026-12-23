<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFavoriteController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\MailRight;
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailFolder};
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Organize\MailShortcuts;
use App\Support\SqidEncoder;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;

/**
 * Postfach oder Ordner als Favorit der Person (MVP-2088), gespeichert als
 * Lesezeichen. Nur, was die Person liest.
 */
class MailFavoriteController extends Controller {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailShortcuts $shortcuts,
    ) {}

    public function toggle(Request $request): RedirectResponse {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        $data = $request->validate([
            'account' => ['required', 'string', 'max:64'],
            'folder' => ['nullable', 'string', 'max:64'],
        ]);

        $sqids = app(SqidEncoder::class);
        $accountId = $sqids->decode(MailAccount::class, (string) $data['account']);
        $account = $accountId === null ? null : MailAccount::query()->withoutGlobalScopes()->find($accountId);
        abort_unless($account instanceof MailAccount && $this->access->allows($user, $account, MailRight::Read), 404);

        $folder = null;
        if (filled($data['folder'] ?? null)) {
            $folderId = $sqids->decode(MailFolder::class, (string) $data['folder']);
            $folder = $folderId === null ? null : MailFolder::query()->withoutGlobalScopes()
                ->where('mail_account_id', $account->id)
                ->where('is_selectable', true)
                ->find($folderId);
            abort_if($folder === null, 404);
        }

        $set = $this->shortcuts->toggleFavorite($user, $account, $folder);

        return redirect()->toList('mailclient.index', array_filter(['account' => $account->sqid, 'folder' => $folder?->sqid]))
            ->with('success', __('mailclient_organize.flash.' . ($set ? 'favorite_added' : 'favorite_removed')));
    }
}
