<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BirthdaysWidget.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Dashboard\Widgets;

use App\Dashboard\Widget;
use App\Enums\Dashboard\WidgetGroup;
use App\Models\Platform\{Organization, User};
use App\Services\Contacts\ContactBirthdays;
use App\Support\OrganizationContext;
use Illuminate\Contracts\View\View;

/**
 * Kachel „Geburtstage diese Woche“ (Feature 217, MVP-2067): Kunden als Person
 * und Ansprechpartner mit Geburtstag von Montag bis Sonntag, ohne Jahr; die
 * Zahl führt in die Wochenansicht des Kalenders. Nur mit Schalter
 * `contacts.birthdays` und Leserecht auf Kunden oder Lieferanten.
 */
class BirthdaysWidget extends Widget {
    public function __construct(private readonly ContactBirthdays $birthdays) {}

    public function key(): string {
        return 'birthdays-week';
    }

    public function label(): string {
        return (string) __('contact_areas.birthdays.widget.title');
    }

    public function icon(): string {
        return 'cake';
    }

    public function defaultOrder(): int {
        return 76;
    }

    public function defaultHidden(): bool {
        return true;
    }

    public function group(): WidgetGroup {
        return WidgetGroup::Overview;
    }

    public function description(): ?string {
        return (string) __('contact_areas.birthdays.widget.description');
    }

    public function availableFor(User $user): bool {
        return parent::availableFor($user) && $this->birthdays->visibleFor($this->organization($user), $user);
    }

    public function render(User $user): View|string {
        $organization = $this->organization($user);
        [$from, $to] = ContactBirthdays::thisWeek($organization);

        return view('dashboard.widgets.birthdays', [
            'rows' => $organization !== null ? $this->birthdays->between($organization, $user, $from, $to) : [],
            'from' => $from,
            'to' => $to,
        ]);
    }

    private function organization(User $user): ?Organization {
        return OrganizationContext::current() ?? Organization::query()->find($user->organization_id);
    }
}
