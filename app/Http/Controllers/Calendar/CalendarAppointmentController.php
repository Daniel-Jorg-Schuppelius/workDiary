<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CalendarAppointmentController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Calendar;

use App\Enums\Calendar\CalendarShareLevel;
use App\Enums\Event\{EventStatus, EventType, EventVisibility};
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Calendar\{Event, EventCategory};
use App\Models\Facility\Room;
use App\Models\Platform\User;
use App\Rules\{ExistsInCurrentOrganization, RecurrenceRule};
use App\Services\Calendar\Sharing\CalendarAccess;
use App\Services\Event\EventService;
use App\Services\Licensing\ModuleStatusResolver;
use App\Support\{ErrorText, Sqid, Tz};
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Termine im eigenen Kalender und in Kalendern mit Freigabe „bearbeiten“
 * (Feature 209, MVP-2084). Kernroute ohne Vertriebsmodul: Veranstaltungen mit
 * Teilnehmenden und Zertifikat bleiben unter `events.*`. Einen Raum bucht der
 * Dialog nur für einzelne, nicht private Termine mit höchstens einem Raum ohne
 * Auf- und Abbauzeit (MVP-2092); mehr Räume pflegt die Veranstaltung.
 */
class CalendarAppointmentController extends Controller {
    use ResolvesCurrentOrganization;

    private const string ROOM_LICENSE = 'module.liegenschaften';

    public function __construct(
        private readonly EventService $events,
        private readonly CalendarAccess $access,
        private readonly ModuleStatusResolver $modules,
    ) {}

    public function create(Request $request): View {
        $data = $this->formData($request, null);
        abort_if($data['owners']->isEmpty(), 403);

        return view('calendar.appointments._form_dialog', $data);
    }

    public function store(Request $request): RedirectResponse {
        $user = $this->authUser();
        $owner = $this->owner($request, $user);
        Gate::authorize('createIn', [Event::class, $owner]);
        $data = $this->validated($request, null, $owner, $user);
        $rooms = $this->roomRows($request, null, $data);

        try {
            $this->events->create([
                ...$data,
                'event_type' => EventType::Meeting->value,
                'status' => EventStatus::Confirmed->value,
                'responsible_user_id' => $owner->id,
            ], $rooms ?? []);
        } catch (RuntimeException $e) {
            return back()->withErrors(['room_id' => ErrorText::for($e)])->withInput();
        }

        return redirect()->toList('calendar.index')->with('success', __('calendar_sharing.flash.created'));
    }

    public function show(Event $event): View {
        Gate::authorize('view', $event);
        $event->load(['category', 'responsibleUser', 'participants', 'rooms', 'series']);

        return view('calendar.appointments.show', [
            'event' => $event,
            'canEdit' => Gate::allows('update', $event),
        ]);
    }

    public function edit(Request $request, Event $event): View {
        Gate::authorize('update', $event);

        return view('calendar.appointments._form_dialog', $this->formData($request, $event));
    }

    public function update(Request $request, Event $event): RedirectResponse {
        Gate::authorize('update', $event);
        $user = $this->authUser();
        $owner = $event->responsibleUser ?? $user;
        $data = $this->validated($request, $event, $owner, $user);
        $rooms = $this->roomRows($request, $event, $data);
        $version = $request->input('version');

        try {
            $this->events->update($event, $data, $rooms, null, is_string($version) && $version !== '' ? $version : null);
        } catch (RuntimeException $e) {
            return back()->withErrors(['room_id' => ErrorText::for($e)])->withInput();
        }

        return redirect()->toList('calendar.index')->with('success', __('calendar_sharing.flash.updated'));
    }

    public function cancel(Request $request, Event $event): RedirectResponse {
        Gate::authorize('cancel', $event);
        $data = $request->validate(['cancel_reason' => ['nullable', 'string', 'max:500']], [], [
            'cancel_reason' => (string) __('calendar_sharing.field.cancel_reason'),
        ]);
        $this->events->cancel($event, $data['cancel_reason'] ?? null);

        return redirect()->toList('calendar.index')->with('success', __('calendar_sharing.flash.cancelled'));
    }

    public function destroy(Event $event): RedirectResponse {
        Gate::authorize('delete', $event);
        $this->events->delete($event);

        return redirect()->toList('calendar.index')->with('success', __('calendar_sharing.flash.deleted'));
    }

    /** Kalender, in den der neue Termin kommt: der eigene oder einer mit Freigabe „bearbeiten“. */
    private function owner(Request $request, User $user): User {
        $raw = $request->input('owner');
        if (! is_string($raw) || $raw === '' || $raw === $user->sqid) {
            return $user;
        }
        // Fremde Kalender nur mit Freigabe „bearbeiten“; die prüft {@see store()} über `createIn`.
        $ownerId = Sqid::decode(User::class, $raw);
        $owner = $ownerId !== null ? User::query()->forOrganization((int) $user->organization_id)->whereKey($ownerId)->first() : null;
        if (! $owner instanceof User) {
            throw ValidationException::withMessages(['owner' => __('calendar_sharing.error.owner')]);
        }

        return $owner;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Event $event, User $owner, User $user): array {
        $request->merge(['category_id' => Sqid::decodeOrNumeric(EventCategory::class, $request->input('category_id'))]);
        $occurrence = $event?->series_id !== null;
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after_or_equal:started_at'],
            'is_all_day' => ['sometimes', 'boolean'],
            'is_private' => ['sometimes', 'boolean'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'category_id' => ['nullable', 'integer', new ExistsInCurrentOrganization('event_categories')],
            'recurrence_rule' => ['nullable', 'string', 'max:1000', new RecurrenceRule],
            'series_until' => ['nullable', 'date'],
        ], [], $this->attributes());

        $timezone = trim((string) ($data['timezone'] ?? ''));
        $out = [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'started_at' => $data['started_at'],
            'ended_at' => $data['ended_at'],
            'is_all_day' => (bool) ($data['is_all_day'] ?? false),
            'visibility' => $this->visibility($request->boolean('is_private'), $event, $owner, $user)->value,
        ];
        // Eine Instanz bleibt Instanz: Regel und Ende trägt nur der Serienkopf.
        if (! $occurrence) {
            $out['recurrence_rule'] = ($data['recurrence_rule'] ?? '') !== '' ? $data['recurrence_rule'] : null;
            $out['series_until'] = $data['series_until'] ?? null;
        }

        return $this->events->withUtcTimes($out, Tz::isValid($timezone) && $timezone !== 'UTC' ? $timezone : Tz::current());
    }

    /**
     * Privat stellt nur, wem der Kalender gehört; wer über eine Freigabe
     * bearbeitet, ändert die Sichtbarkeit nicht. Ohne „privat“ bleibt die
     * bisherige Sichtbarkeit einer Veranstaltung (intern, extern, öffentlich).
     */
    private function visibility(bool $private, ?Event $event, User $owner, User $user): EventVisibility {
        if ((int) $owner->id !== (int) $user->id) {
            return $event !== null ? $event->visibility : EventVisibility::Internal;
        }
        if ($private) {
            return EventVisibility::Private;
        }

        return $event === null || $event->isPrivate() ? EventVisibility::Internal : $event->visibility;
    }

    /** @return array<string, mixed> */
    private function formData(Request $request, ?Event $event): array {
        $user = $this->authUser();

        return [
            'event' => $event,
            'isEdit' => $event !== null,
            'categories' => EventCategory::query()->active()->orderBy('name')->get(),
            'owners' => $event === null ? $this->editableCalendars($user) : collect(),
            'canPrivate' => $event === null || (int) $event->responsible_user_id === (int) $user->id,
            'rooms' => $this->roomsEditable($event) ? Room::query()->active()->orderBy('name')->get() : null,
            'prefillStart' => (string) $request->query('start', ''),
            'prefillEnd' => (string) $request->query('end', ''),
        ];
    }

    /**
     * Raum des Termins: `null` lässt die Räume unberührt (Feld nicht gesendet
     * oder Termin mit mehreren Räumen), `[]` gibt den Raum frei.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{room_id: int}>|null
     */
    private function roomRows(Request $request, ?Event $event, array $data): ?array {
        if (! $request->has('room_id') || ! $this->roomsEditable($event)) {
            return null;
        }
        $raw = $request->input('room_id');
        if ($raw === null || $raw === '') {
            return [];
        }
        $roomId = is_string($raw) || is_int($raw) ? Sqid::decodeOrNumeric(Room::class, $raw) : null;
        if ($roomId === null || ! Room::query()->active()->whereKey($roomId)->exists()) {
            throw ValidationException::withMessages(['room_id' => __('calendar_sharing.error.room')]);
        }
        // Private Termine fehlen in der Raumbelegung; ein Raum bliebe dort scheinbar frei.
        if (($data['visibility'] ?? null) === EventVisibility::Private->value) {
            throw ValidationException::withMessages(['room_id' => __('calendar_sharing.error.room_private')]);
        }
        // Die Serie überträgt Räume nicht auf ihre Termine.
        $rule = array_key_exists('recurrence_rule', $data) ? $data['recurrence_rule'] : $event?->recurrence_rule;
        if (is_string($rule) && $rule !== '') {
            throw ValidationException::withMessages(['room_id' => __('calendar_sharing.error.room_series')]);
        }

        return [['room_id' => $roomId]];
    }

    /** Räume nur mit Liegenschaften und solange der Termin höchstens einen Raum ohne Puffer hat. */
    private function roomsEditable(?Event $event): bool {
        $organization = $this->currentOrganizationOrNull();
        if ($organization === null || ! $this->modules->isActiveFor($organization, self::ROOM_LICENSE)) {
            return false;
        }
        if ($event === null) {
            return true;
        }
        $count = $event->rooms()->count();

        return $count === 0 || ($count === 1 && ! $event->rooms()
            ->where(static fn ($buffer) => $buffer->where('event_room.setup_minutes_before', '>', 0)->orWhere('event_room.teardown_minutes_after', '>', 0))
            ->exists());
    }

    /**
     * Eigener Kalender zuerst (mit Recht auf eigene Termine), dann Kalender mit Freigabe „bearbeiten“.
     *
     * @return Collection<int, User>
     */
    private function editableCalendars(User $user): Collection {
        $shared = $this->access->ownersSharedWith($user, CalendarShareLevel::Edit);
        $others = $shared === [] ? collect() : User::query()->forOrganization((int) $user->organization_id)
            ->whereKey($shared)->whereNull('users.deactivated_at')->orderBy('users.name')->get();

        return collect(Gate::allows('createAppointment', Event::class) ? [$user] : [])->concat($others)->values();
    }

    /** @return array<string, string> */
    private function attributes(): array {
        return collect(['title', 'description', 'started_at', 'ended_at', 'is_all_day', 'is_private', 'timezone', 'category_id', 'recurrence_rule', 'series_until', 'room_id'])
            ->mapWithKeys(static fn (string $field): array => [$field => (string) __('calendar_sharing.field.' . $field)])
            ->all();
    }
}
