<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDelegationController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\Calendar\CalendarShareLevel;
use App\Enums\MailClient\MailRight;
use App\Http\Controllers\Controller;
use App\Models\Calendar\CalendarShare;
use App\Models\MailClient\{MailAccount, MailAccountMember};
use App\Models\Platform\User;
use App\Services\MailClient\Delegation\Exceptions\MailDelegationRefusedException;
use App\Services\MailClient\Delegation\MailDelegations;
use App\Support\{Sqid, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Vertretungen für Postfach und Kalender mit Frist (MVP-2089): erteilte und
 * erhaltene auf einer Seite, vergeben im Dialog. Die Frist gilt bis zum Ende
 * des gewählten Tages in Ortszeit.
 */
class MailDelegationController extends Controller {
    public const string TYPE_MAIL = 'mail';

    public const string TYPE_CALENDAR = 'calendar';

    public function __construct(private readonly MailDelegations $delegations) {}

    public function index(): View {
        $user = $this->viewer();

        return view('mailclient.delegation.index', [
            'grantedMail' => $this->delegations->grantedMail($user),
            'receivedMail' => $this->delegations->receivedMail($user),
            'grantedCalendar' => $this->delegations->grantedCalendar($user),
            'receivedCalendar' => $this->delegations->receivedCalendar($user),
            'canGrantMail' => $this->delegations->grantableAccounts($user)->isNotEmpty(),
            'now' => CarbonImmutable::now(),
        ]);
    }

    public function create(Request $request): View {
        $user = $this->viewer();
        $type = $request->query('type') === self::TYPE_CALENDAR ? self::TYPE_CALENDAR : self::TYPE_MAIL;

        return view('mailclient.delegation._dialog', [
            'type' => $type,
            'accounts' => $this->delegations->grantableAccounts($user),
            'candidates' => $this->delegations->candidates($user),
            'today' => Tz::today(),
        ]);
    }

    public function store(Request $request): RedirectResponse {
        $user = $this->viewer();
        $data = $request->validate([
            'type' => ['required', Rule::in([self::TYPE_MAIL, self::TYPE_CALENDAR])],
            'user' => ['required', 'string', 'max:64'],
            'account' => ['nullable', 'required_if:type,' . self::TYPE_MAIL, 'string', 'max:64'],
            'rights' => ['nullable', 'array'],
            'rights.*' => [Rule::in(array_map(static fn (MailRight $right): string => $right->value, MailDelegations::MAIL_RIGHTS))],
            'level' => ['nullable', 'required_if:type,' . self::TYPE_CALENDAR, Rule::enum(CalendarShareLevel::class)],
            'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . Tz::today()->toDateString()],
        ], [], $this->attributes());

        $deputyId = Sqid::decode(User::class, (string) $data['user']);
        $deputy = $deputyId !== null ? $this->delegations->candidates($user)->firstWhere('id', $deputyId) : null;
        if (! $deputy instanceof User) {
            throw ValidationException::withMessages(['user' => __('mailclient_rules.delegation.error.user')]);
        }
        // Bis einschließlich des gewählten Tages in Ortszeit.
        $until = Tz::dayBounds((string) $data['valid_until'], (string) $data['valid_until'])[1];

        try {
            if ($data['type'] === self::TYPE_CALENDAR) {
                $this->delegations->grantCalendar($user, $deputy, CalendarShareLevel::from((string) $data['level']), $until);
            } else {
                $accountId = Sqid::decode(MailAccount::class, (string) ($data['account'] ?? ''));
                $account = $accountId !== null ? $this->delegations->grantableAccounts($user)->firstWhere('id', $accountId) : null;
                if (! $account instanceof MailAccount) {
                    throw ValidationException::withMessages(['account' => __('mailclient_rules.delegation.error.account')]);
                }
                $rights = array_values(array_filter(array_map(static fn (mixed $r): ?MailRight => MailRight::tryFrom((string) $r), (array) ($data['rights'] ?? []))));
                $this->delegations->grantMail($user, $account, $deputy, $rights, $until);
            }
        } catch (MailDelegationRefusedException $e) {
            throw ValidationException::withMessages([$e->field => __('mailclient_rules.delegation.error.' . $e->reason, ['name' => $deputy->name])]);
        }

        return redirect()->route('mailclient.delegations.index')->with('success', __('mailclient_rules.delegation.flash.granted', ['name' => $deputy->name]));
    }

    public function endMail(MailAccountMember $member): RedirectResponse {
        $user = $this->viewer();
        abort_unless($this->delegations->canEndMail($user, $member), 404);
        $this->delegations->endMail($user, $member);

        return redirect()->route('mailclient.delegations.index')->with('success', __('mailclient_rules.delegation.flash.ended'));
    }

    public function endCalendar(CalendarShare $share): RedirectResponse {
        $user = $this->viewer();
        abort_unless($this->delegations->canEndCalendar($user, $share), 404);
        $this->delegations->endCalendar($user, $share);

        return redirect()->route('mailclient.delegations.index')->with('success', __('mailclient_rules.delegation.flash.ended'));
    }

    private function viewer(): User {
        Gate::authorize('viewAny', MailAccount::class);

        return $this->authUser();
    }

    /** @return array<string, string> */
    private function attributes(): array {
        $out = [];
        foreach (['type', 'user', 'account', 'rights', 'level', 'valid_until'] as $field) {
            $out[$field] = (string) __('mailclient_rules.delegation.field.' . $field);
        }

        return $out;
    }
}
