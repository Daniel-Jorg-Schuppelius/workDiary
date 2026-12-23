<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailWorkspace.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Workspace;

use App\Enums\MailClient\MailRight;
use App\Enums\User\Permission;
use App\Models\Calendar\Event;
use App\Models\Communication\CommunicationNote;
use App\Models\Contacts\AddressBookContact;
use App\Models\Customer\Customer;
use App\Models\MailClient\{MailAccount, MailMessage};
use App\Models\Platform\User;
use App\Models\Project\Task;
use App\Models\Supplier\Supplier;
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\MailClient\FollowUp\MailFollowUpService;
use App\Services\MailClient\MailAccountAccess;
use App\Support\Sqid;
use Illuminate\Support\Facades\Gate;

/**
 * Arbeitsplatz des Mailclients (Feature 209, MVP-2083): verbindet Mail mit den
 * vorhandenen Bereichen Heute, Kalender, Kontakte, Arbeitsvorrat und Notizen,
 * ohne eigene Datenhaltung für Termin, Aufgabe, Notiz oder Kontakt.
 *
 * Ein Ziel erscheint nur mit Modul und Recht, wie die Sidebar es prüft: Modul
 * über die Route, Recht über dieselbe Policy bzw. dasselbe Recht wie Liste und
 * Dialog. Der Rückweg zur Mail läuft über die Sqid der Nachricht in der Adresse
 * ({@see self::RETURN_PARAM}); aufgelöst wird sie nur mit Leserecht am Postfach,
 * und Zielseiten zeigen davon nichts außer dem Link.
 *
 * @phpstan-type Tab array{key: string, label: string, icon: string, route: string, params: array<string, string>, routeIs: list<string>}
 * @phpstan-type Create array{key: string, label: string, href: string}
 * @phpstan-type Section array{key: string, title: string, icon: string, hint: string, create: list<Create>, open: array{label: string, href: string}|null}
 */
final class MailWorkspace {
    /** Abfrageparameter des Rückwegs: Sqid der Nachricht, von der aus gewechselt wurde. */
    public const string RETURN_PARAM = 'mail';

    private const string FOLLOWUP_ROUTE = 'mailclient.messages.followup.create';

    /**
     * Bereiche der Leiste in fester Reihenfolge. Je Bereich gilt das erste
     * erreichbare Ziel; `ability` ist eine Policy-Fähigkeit (mit Modell) oder
     * ein Recht (ohne), null heißt „jede angemeldete Person“ wie in der Sidebar.
     */
    private const array AREAS = [
        'mail' => ['icon' => 'mail', 'routeIs' => ['mailclient.*'], 'targets' => [
            ['route' => 'mailclient.index', 'params' => [], 'ability' => 'viewAny', 'model' => MailAccount::class],
        ]],
        'today' => ['icon' => 'today', 'routeIs' => ['today.*', 'day-close.*'], 'targets' => [
            ['route' => 'today.show', 'params' => [], 'ability' => null, 'model' => null],
        ]],
        'calendar' => ['icon' => 'calendar_month', 'routeIs' => ['calendar.*', 'events.*'], 'targets' => [
            ['route' => 'calendar.index', 'params' => [], 'ability' => null, 'model' => null],
        ]],
        'contacts' => ['icon' => 'contacts', 'routeIs' => ['address-book.*', 'customers.*', 'suppliers.*', 'external-contacts.*'], 'targets' => [
            ['route' => 'address-book.index', 'params' => [], 'ability' => 'viewAny', 'model' => AddressBookContact::class],
            ['route' => 'customers.index', 'params' => [], 'ability' => 'viewAny', 'model' => Customer::class],
            ['route' => 'suppliers.index', 'params' => [], 'ability' => 'viewAny', 'model' => Supplier::class],
            ['route' => 'external-contacts.index', 'params' => [], 'ability' => Permission::ExternalParticipantManage->value, 'model' => null],
        ]],
        'tasks' => ['icon' => 'task_alt', 'routeIs' => ['work-queue.*', 'tasks.*'], 'targets' => [
            ['route' => 'work-queue.index', 'params' => [], 'ability' => null, 'model' => null],
        ]],
        'notes' => ['icon' => 'sticky_note_2', 'routeIs' => ['communication-notes.*'], 'targets' => [
            ['route' => 'communication-notes.index', 'params' => [], 'ability' => 'viewAny', 'model' => CommunicationNote::class],
        ]],
    ];

    /**
     * Kontextaktionen an einer Nachricht: vorhandene Anlegen-Dialoge der
     * Zielmodule und der Bereich, in dem das Angelegte steht. Mit `followup`
     * legt der Dialog das Objekt mit Mail-Bezug an (MVP-2087), mit `message`
     * füllt er sich aus der Nachricht vor; die Mail steht dann im Pfad, nie
     * Inhalt in der Adresse.
     */
    private const array SECTIONS = [
        'event' => ['icon' => 'event', 'area' => 'calendar', 'create' => [
            ['key' => 'appointment', 'route' => 'calendar.appointments.create', 'ability' => 'createAppointment', 'model' => Event::class],
            ['key' => 'event', 'route' => 'events.create', 'ability' => 'create', 'model' => Event::class],
        ]],
        'task' => ['icon' => 'add_task', 'area' => 'tasks', 'create' => [
            ['key' => 'mail_task', 'route' => self::FOLLOWUP_ROUTE, 'followup' => MailFollowUpService::KIND_TASK, 'ability' => 'create', 'model' => Task::class],
        ]],
        'note' => ['icon' => 'note_add', 'area' => 'notes', 'create' => [
            ['key' => 'mail_note', 'route' => self::FOLLOWUP_ROUTE, 'followup' => MailFollowUpService::KIND_NOTE, 'ability' => 'create', 'model' => CommunicationNote::class],
            ['key' => 'note', 'route' => 'communication-notes.create', 'ability' => 'create', 'model' => CommunicationNote::class],
        ]],
        'contact' => ['icon' => 'person_add', 'area' => 'contacts', 'create' => [
            ['key' => 'address_book_contact', 'route' => 'mailclient.messages.contact', 'message' => true, 'ability' => 'create', 'model' => AddressBookContact::class],
            ['key' => 'external_contact', 'route' => 'external-contacts.create', 'ability' => Permission::ExternalParticipantManage->value, 'model' => null],
            ['key' => 'customer', 'route' => 'customers.create', 'ability' => 'create', 'model' => Customer::class],
        ]],
    ];

    public function __construct(
        private readonly FeatureFlagResolver $features,
        private readonly MailAccountAccess $access,
    ) {}

    /**
     * Ob die Person ein Postfach nutzt. Die Zielseiten (Kalender, Kunden,
     * Notizen …) sind Kernseiten: ohne Postfach bleiben sie unverändert.
     */
    public function hasMailbox(User $user): bool {
        return MailAccount::query()->withoutGlobalScopes()->accessibleTo($user, MailRight::Read)->exists();
    }

    /**
     * Leiste für die Person. Ohne Mail oder mit nur einem Bereich bleibt sie
     * leer: Der Arbeitsplatz gehört zum Mailclient, und ein einzelner Reiter
     * verbindet nichts. Mit `$origin` tragen die Ziele den Rückweg zur Mail.
     *
     * @return list<Tab>
     */
    public function tabs(User $user, ?MailMessage $origin = null): array {
        $carry = $origin !== null ? [self::RETURN_PARAM => $origin->sqid] : [];
        $tabs = [];
        foreach (self::AREAS as $key => $area) {
            $target = $this->areaTarget($user, $key);
            if ($target === null) {
                if ($key === 'mail') {
                    return [];
                }

                continue;
            }
            $tabs[] = [
                'key' => $key,
                'label' => (string) __('mailclient_workspace.area.' . $key),
                'icon' => $area['icon'],
                'route' => $target['route'],
                // Das Postfach selbst braucht den Rückweg nicht; dafür steht der eigene Link.
                'params' => $key === 'mail' ? $target['params'] : [...$target['params'], ...$carry],
                'routeIs' => $area['routeIs'],
            ];
        }

        return count($tabs) > 1 ? $tabs : [];
    }

    /**
     * Kontextaktionen an einer Nachricht, die die Person lesen darf. Ein
     * Abschnitt erscheint mit mindestens einem erlaubten Dialog oder einem
     * erreichbaren Bereich; ohne Lesezugriff gibt es keine.
     *
     * @return list<Section>
     */
    public function sections(User $user, MailMessage $message): array {
        if ($message->remote_deleted_at !== null || ! $this->mailAvailable($user) || ! $this->access->allowsMessage($user, $message)) {
            return [];
        }

        $sections = [];
        foreach (self::SECTIONS as $key => $section) {
            $create = [];
            foreach ($section['create'] as $dialog) {
                if ($this->reachable($user, $dialog['route'], $dialog['ability'], $dialog['model'])) {
                    $create[] = [
                        'key' => $dialog['key'],
                        'label' => (string) __('mailclient_workspace.create.' . $dialog['key']),
                        'href' => match (true) {
                            isset($dialog['followup']) => route($dialog['route'], ['message' => $message, 'kind' => $dialog['followup']]),
                            isset($dialog['message']) => route($dialog['route'], ['message' => $message]),
                            default => route($dialog['route']),
                        },
                    ];
                }
            }
            $area = $this->areaTarget($user, $section['area']);
            if ($create === [] && $area === null) {
                continue;
            }
            $sections[] = [
                'key' => $key,
                'title' => (string) __('mailclient_workspace.section.' . $key . '.title'),
                'icon' => $section['icon'],
                'hint' => (string) __('mailclient_workspace.section.' . $key . '.hint'),
                'create' => $create,
                'open' => $area === null ? null : [
                    'label' => (string) __('mailclient_workspace.dialog.open', ['area' => __('mailclient_workspace.area.' . $section['area'])]),
                    'href' => route($area['route'], [...$area['params'], self::RETURN_PARAM => $message->sqid]),
                ],
            ];
        }

        return $sections;
    }

    /**
     * Die Nachricht des Rückwegs aus der Adresse, nur wenn die Person sie noch
     * lesen darf und sie beim Anbieter noch besteht. Eine fremde oder
     * unbekannte Sqid ergibt null, ohne etwas über die Nachricht zu verraten.
     */
    public function origin(User $user, mixed $sqid): ?MailMessage {
        if (! is_string($sqid) || $sqid === '' || ! $this->mailAvailable($user)) {
            return null;
        }
        $id = Sqid::decode(MailMessage::class, $sqid);

        return $id === null ? null : MailMessage::query()->present()->accessibleTo($user, MailRight::Read)->whereKey($id)->first();
    }

    private function mailAvailable(User $user): bool {
        return $this->areaTarget($user, 'mail') !== null;
    }

    /** @return array{route: string, params: array<string, string>}|null */
    private function areaTarget(User $user, string $key): ?array {
        foreach (self::AREAS[$key]['targets'] as $target) {
            if ($this->reachable($user, $target['route'], $target['ability'], $target['model'])) {
                return ['route' => $target['route'], 'params' => $target['params']];
            }
        }

        return null;
    }

    /** Modul über die Route (wie die Sidebar), Recht über Policy oder Recht der Zielseite. */
    private function reachable(User $user, string $route, ?string $ability, ?string $model): bool {
        if (! $this->features->routeEnabled($route)) {
            return false;
        }
        if ($ability === null) {
            return true;
        }

        return $model !== null
            ? Gate::forUser($user)->allows($ability, $model)
            : Gate::forUser($user)->allows($ability);
    }
}
