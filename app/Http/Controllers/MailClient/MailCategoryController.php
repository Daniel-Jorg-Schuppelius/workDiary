<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCategoryController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\{MailCategoryKind, MailRight};
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailCategory};
use App\Models\Platform\User;
use App\Rules\HexColor;
use App\Services\MailClient\{MailAccountAccess, MailErrorText};
use App\Services\MailClient\Organize\Exceptions\MailCategoryRefusedException;
use App\Services\MailClient\Organize\MailCategories;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Kategorien eines Postfachs verwalten (MVP-2088). Sehen darf sie, wer das
 * Postfach liest; anlegen, ändern und löschen, wer es bearbeitet.
 */
class MailCategoryController extends Controller {
    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailCategories $categories,
    ) {}

    public function index(MailAccount $account): View {
        $user = $this->reader($account);

        return view('mailclient.organize.categories', [
            'account' => $account,
            'categories' => $this->categories->forAccount($user, $account),
            'usage' => $this->categories->usage($account),
            'canEdit' => $this->access->allows($user, $account, MailRight::Edit),
            'providerSync' => $this->categories->providerSync($account) !== null,
        ]);
    }

    public function create(MailAccount $account): View {
        $this->editor($account);

        return view('mailclient.organize._category_dialog', [
            'account' => $account,
            'category' => null,
            'providerSync' => $this->categories->providerSync($account) !== null,
        ]);
    }

    public function store(Request $request, MailAccount $account): RedirectResponse {
        $user = $this->editor($account);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'color' => ['nullable', 'string', new HexColor],
            'kind' => ['nullable', Rule::enum(MailCategoryKind::class)],
        ], [], $this->attributes());

        $kind = MailCategoryKind::tryFrom((string) ($data['kind'] ?? '')) ?? MailCategoryKind::Local;
        $this->refusable(fn () => $this->categories->create($user, $account, (string) $data['name'], $data['color'] ?? null, $kind));

        return redirect()->route('mailclient.accounts.categories.index', $account)->with('success', __('mailclient_organize.flash.created'));
    }

    public function edit(MailCategory $category): View {
        $account = $this->accountOf($category);
        $this->editor($account);

        return view('mailclient.organize._category_dialog', [
            'account' => $account,
            'category' => $category,
            'providerSync' => $this->categories->providerSync($account) !== null,
        ]);
    }

    public function update(Request $request, MailCategory $category): RedirectResponse {
        $account = $this->accountOf($category);
        $user = $this->editor($account);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'color' => ['nullable', 'string', new HexColor],
        ], [], $this->attributes());

        $this->refusable(fn () => $this->categories->update($user, $category, (string) $data['name'], $data['color'] ?? null));

        return redirect()->route('mailclient.accounts.categories.index', $account)->with('success', __('mailclient_organize.flash.updated'));
    }

    public function destroy(MailCategory $category): RedirectResponse {
        $account = $this->accountOf($category);
        $user = $this->editor($account);

        try {
            $this->categories->delete($user, $category);
        } catch (MailCategoryRefusedException $e) {
            return redirect()->route('mailclient.accounts.categories.index', $account)->with('error', self::reason($e));
        }

        return redirect()->route('mailclient.accounts.categories.index', $account)->with('success', __('mailclient_organize.flash.deleted'));
    }

    /** Ablehnungstext: eigene Gründe aus der Gruppe, Anbietercodes wie beim Abgleich. */
    public static function reason(MailCategoryRefusedException $e): string {
        return $e->isOwn()
            ? (string) __('mailclient_organize.error.' . $e->reason)
            : (string) __('mailclient_organize.error.provider', ['error' => MailErrorText::forSync($e->reason)]);
    }

    private function reader(MailAccount $account): User {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($this->access->allows($user, $account, MailRight::Read), 404);

        return $user;
    }

    private function editor(MailAccount $account): User {
        $user = $this->reader($account);
        Gate::authorize('edit', $account);

        return $user;
    }

    private function accountOf(MailCategory $category): MailAccount {
        return MailAccount::query()->withoutGlobalScopes()->findOrFail($category->mail_account_id);
    }

    /** @param  \Closure(): mixed  $action */
    private function refusable(\Closure $action): void {
        try {
            $action();
        } catch (MailCategoryRefusedException $e) {
            throw ValidationException::withMessages(['name' => self::reason($e)]);
        }
    }

    /** @return array<string, string> */
    private function attributes(): array {
        return [
            'name' => (string) __('mailclient_organize.field.name'),
            'color' => (string) __('mailclient_organize.field.color'),
            'kind' => (string) __('mailclient_organize.field.kind'),
        ];
    }
}
