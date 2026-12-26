<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageCategoryController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailCategory, MailMessage};
use App\Models\Platform\User;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Organize\Exceptions\MailCategoryRefusedException;
use App\Services\MailClient\Organize\MailCategories;
use App\Support\SqidEncoder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;

/**
 * Kategorien an einer Nachricht (MVP-2088): Dialog und Speichern. Wer das
 * Postfach nicht liest, sieht 404; wer nur liest, darf nicht ändern.
 */
class MailMessageCategoryController extends Controller {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailCategories $categories,
    ) {}

    public function edit(MailMessage $message): View {
        [$user, $account] = $this->authorizeEdit($message);

        return view('mailclient.organize._categories_dialog', [
            'message' => $message,
            'account' => $account,
            'categories' => $this->categories->forAccount($user, $account),
            'assigned' => array_map(static fn (MailCategory $c): int => (int) $c->id, $this->categories->forMessages($user, [$message])[(int) $message->id] ?? []),
        ]);
    }

    public function update(Request $request, MailMessage $message): RedirectResponse {
        [$user] = $this->authorizeEdit($message);
        $data = $request->validate([
            'categories' => ['nullable', 'array', 'max:' . MailCategories::MAX_PER_ACCOUNT],
            'categories.*' => ['string', 'max:64'],
        ], [], ['categories' => (string) __('mailclient_organize.field.categories')]);

        $sqids = app(SqidEncoder::class);
        $ids = [];
        foreach ($data['categories'] ?? [] as $raw) {
            $id = $sqids->decode(MailCategory::class, (string) $raw);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        try {
            $this->categories->assign($user, $message, $ids);
        } catch (MailCategoryRefusedException $e) {
            return redirect()->route('mailclient.messages.show', $message)->with('error', MailCategoryController::reason($e));
        }

        return redirect()->route('mailclient.messages.show', $message)->with('success', __('mailclient_organize.flash.assigned'));
    }

    /** @return array{0: User, 1: MailAccount} */
    private function authorizeEdit(MailMessage $message): array {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($message->remote_deleted_at === null && $this->access->allowsMessage($user, $message), 404);
        Gate::authorize('update', $message);

        return [$user, MailAccount::query()->withoutGlobalScopes()->findOrFail($message->mail_account_id)];
    }
}
