<?php
/*
 * Created on   : Wed Jun 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NotificationDispatcher.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Services\Notification;

use App\Enums\Integration\WebhookEvent;
use App\Enums\Notification\{NotificationChannel, NotificationEvent};
use App\Jobs\Notification\{CalendarEventPublishJob, ChatWebhookDeliveryJob};
use App\Jobs\Notification\WebPushDeliveryJob;
use App\Models\Chat\ChatWebhook;
use App\Models\Notification\{NotificationDispatchLog, NotificationRule};
use App\Models\Platform\{Organization, User};
use App\Notifications\GenericEventNotification;
use App\Services\Delegation\ActsForResolver;
use App\Services\Integration\WebhookDispatchService;
use App\Services\Notification\Sms\SmsChannelService;
use App\Support\{NotificationText, Setting, Tz};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\{Carbon, Collection};
use Illuminate\Support\Facades\Log;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Zentraler Versandweg für Benachrichtigungen (MVP-018).
 *
 * Löst die Organisations-Regel ({@see NotificationRule}) für ein Ereignis auf,
 * ermittelt die Empfänger (betroffene Person / Rollen / feste User), respektiert
 * Per-User-Präferenzen (mail_enabled, push_enabled, Ruhezeit) und versendet über
 * Database (In-App), Mail und optional WebPush.
 *
 * Synchron aufrufende Services dürfen durch Benachrichtigungs-Fehler nie
 * scheitern: notify() fängt außerhalb von Tests alle Exceptions und loggt sie.
 */
class NotificationDispatcher {
    public function __construct() {}

    /**
     * Versendet ein Ereignis gemäß Organisations-Regel.
     *
     * @param  Model  $subject  fachliches Subjekt (OpenIssue, Document, …)
     * @param  User|null  $affected  betroffene Person (Empfänger bei notify_affected)
     * @param  array{title: string, message?: string|null, url?: string|null, icon?: string|null, due_at?: \DateTimeInterface|string|null, required_ability?: string|null}  $payload
     * @param  string  $stage  initial|escalation|escalation2|escalation3 (Dedup-Stufe)
     * @param  bool  $dedup  true = pro (Org, Event, Subjekt, Stufe) nur einmal versenden (Scanner)
     * @return int Anzahl benachrichtigter Empfänger
     */
    public function notify(
        NotificationEvent $event,
        Model $subject,
        ?User $affected,
        array $payload,
        string $stage = NotificationDispatchLog::STAGE_INITIAL,
        bool $dedup = false,
    ): int {
        // Additiver Webhook-Hook (Feature 008): nur die initiale Stufe wird an
        // die aktiven, abonnierten Endpunkte der Org gefächert (Eskalationen
        // bleiben intern) — ohne Einfluss auf die Benachrichtigungslogik.
        // Meldungen mit eigenem Leserecht bleiben bei den geprüften Empfängern: Webhook, Chat-Kanal und Kalender lesen alle mit.
        if ($stage === NotificationDispatchLog::STAGE_INITIAL && ! is_string($payload['required_ability'] ?? null)) {
            $this->publishWebhook($event, $subject, $payload);
            $this->publishChatChannels($event, $subject, $payload);
            $this->publishCalendarChannel($event, $subject, $payload);
        }

        try {
            return $this->dispatch($event, $subject, $affected, $payload, $stage, $dedup);
        } catch (Throwable $e) {
            if (app()->runningUnitTests()) {
                throw $e;
            }
            Log::warning('notification: dispatch failed', [
                'event' => $event->value,
                'subject' => $subject::class . '#' . $subject->getKey(),
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * Eskalationsleiter (Scanner): liegt der Versand der jeweils vorherigen
     * Stufe länger als deren Frist zurück und ist das Subjekt weiter unerledigt,
     * feuert die nächste Stufe je einmalig an ihre eigene Empfängergruppe.
     * Stufe 1 = escalate_after_hours ab Erst-Benachrichtigung; Stufen 2/3
     * optional (MVP-331). Ohne Stufen-Konfiguration einstufig wie zuvor.
     *
     * @param  array{title: string, message?: string|null, url?: string|null, icon?: string|null, due_at?: \DateTimeInterface|string|null, required_ability?: string|null}  $payload
     */
    public function escalateIfDue(NotificationEvent $event, Model $subject, array $payload): int {
        $organizationId = $this->organizationIdOf($subject, null);
        if ($organizationId === null) {
            return 0;
        }

        $rule = NotificationRule::resolveFor($organizationId, $event);
        if (! $rule->enabled || ! $rule->escalation_enabled
            || $rule->escalate_after_hours === null || $rule->escalation_role === null) {
            return 0;
        }

        $sent = 0;

        // Stufe 1 (Bestand): Frist ab der Erst-Benachrichtigung.
        if ($this->stageOlderThan($organizationId, $event, $subject, NotificationDispatchLog::STAGE_INITIAL, (int) $rule->escalate_after_hours)) {
            $sent += $this->notify($event, $subject, null, $payload, NotificationDispatchLog::STAGE_ESCALATION, true);
        }

        // Stufe 2/3 (MVP-331): Frist jeweils ab dem Versand der vorherigen
        // Stufe — die Leiter greift damit nur, wenn die Vorstufe real gefeuert
        // hat, und rückt pro Scanner-Lauf höchstens eine Stufe weiter.
        if ($rule->escalationLevelConfigured(2)
            && $this->stageOlderThan($organizationId, $event, $subject, NotificationDispatchLog::STAGE_ESCALATION, (int) $rule->escalationAfterHoursFor(2))) {
            $sent += $this->notify($event, $subject, null, $payload, NotificationDispatchLog::STAGE_ESCALATION2, true);
        }

        if ($rule->escalationLevelConfigured(3)
            && $this->stageOlderThan($organizationId, $event, $subject, NotificationDispatchLog::STAGE_ESCALATION2, (int) $rule->escalationAfterHoursFor(3))) {
            $sent += $this->notify($event, $subject, null, $payload, NotificationDispatchLog::STAGE_ESCALATION3, true);
        }

        return $sent;
    }

    /**
     * Liegt der Dedup-Log-Eintrag der Stufe mindestens $afterHours Stunden
     * zurück? Ohne Eintrag (Stufe nie versendet) false — die Leiter wartet.
     */
    private function stageOlderThan(int $organizationId, NotificationEvent $event, Model $subject, string $stage, int $afterHours): bool {
        $entry = NotificationDispatchLog::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('event', $event->value)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('stage', NotificationDispatchLog::stageFor($subject, $stage))
            ->first();

        return $entry !== null && $entry->created_at !== null
            && ! $entry->created_at->gt(Carbon::now()->subHours($afterHours));
    }

    /** @param  array{title: string, message?: string|null, url?: string|null, icon?: string|null, required_ability?: string|null}  $payload */
    private function dispatch(
        NotificationEvent $event,
        Model $subject,
        ?User $affected,
        array $payload,
        string $stage,
        bool $dedup,
    ): int {
        $organizationId = $this->organizationIdOf($subject, $affected);
        if ($organizationId === null) {
            return 0;
        }

        $rule = NotificationRule::resolveFor($organizationId, $event);
        if (! $rule->enabled) {
            return 0;
        }

        $recipients = match ($stage) {
            NotificationDispatchLog::STAGE_ESCALATION => $this->roleUsers($organizationId, array_filter([(string) $rule->escalation_role])),
            NotificationDispatchLog::STAGE_ESCALATION2 => $this->escalationLevelRecipients($rule, $organizationId, 2),
            NotificationDispatchLog::STAGE_ESCALATION3 => $this->escalationLevelRecipients($rule, $organizationId, 3),
            default => $this->resolveRecipients($rule, $organizationId, $affected),
        };
        $deputies = $stage === NotificationDispatchLog::STAGE_INITIAL
            ? $this->deputyRecipients($event, $rule, $organizationId, $affected, $recipients)
            : collect();

        // Meldung aus einem Modul mit eigenem Leserecht (Frühwarnungen): nur an Träger dieses Rechts.
        $ability = is_string($payload['required_ability'] ?? null) ? $payload['required_ability'] : null;
        if ($ability !== null) {
            $recipients = $this->holdersOf($organizationId, $recipients, $ability);
            $deputies = $this->holdersOf($organizationId, $deputies, $ability);
        }

        if ($recipients->isEmpty() && $deputies->isEmpty()) {
            return 0;
        }

        if ($dedup && ! $this->claimDispatch($organizationId, $event, $subject, $stage, $recipients->count() + $deputies->count())) {
            return 0;
        }

        $sent = 0;
        foreach ($recipients as $user) {
            if ($this->deliverTo($user, $rule, $event, $subject, $payload, $stage)) {
                $sent++;
            }
        }
        // Vertretung (Feature 202): dieselbe Meldung, gekennzeichnet „in Vertretung für …“.
        foreach ($deputies as $deputy) {
            if ($affected !== null && $this->deliverTo($deputy, $rule, $event, $subject, $payload + ['on_behalf_of' => (string) $affected->name], $stage)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Vertretungen der betroffenen Person (Feature 202, MVP-1647): nur für
     * Ereignisse zugewiesener Arbeit ({@see NotificationEvent::forwardsToDeputy()}),
     * nur wenn die Regel die betroffene Person benachrichtigt, und ohne wen die
     * Regel ohnehin erreicht. Die Vertretung bekommt keine Rollen-Meldungen.
     *
     * @param  Collection<int, User>  $recipients
     * @return Collection<int, User>
     */
    private function deputyRecipients(NotificationEvent $event, NotificationRule $rule, int $organizationId, ?User $affected, Collection $recipients): Collection {
        if (! $event->forwardsToDeputy() || ! $rule->notify_affected || $affected === null || (int) $affected->organization_id !== $organizationId) {
            return collect();
        }
        $known = $recipients->map(static fn (User $u): int => (int) $u->id)->all();

        return collect(app(ActsForResolver::class)->deputiesOf($affected))
            ->filter(static fn (User $deputy): bool => (int) $deputy->organization_id === $organizationId && ! in_array((int) $deputy->id, $known, true))
            ->values();
    }

    /**
     * Empfänger gemäß Regel: betroffene Person + Rollen-Inhaber + feste User
     * (dedupliziert, nur Mitglieder derselben Organisation).
     *
     * @return Collection<int, User>
     */
    private function resolveRecipients(NotificationRule $rule, int $organizationId, ?User $affected): Collection {
        $recipients = collect();

        if ($rule->notify_affected && $affected !== null && (int) $affected->organization_id === $organizationId) {
            $recipients->push($affected);
        }

        $roles = array_values(array_filter((array) $rule->recipient_roles));
        if ($roles !== []) {
            $recipients = $recipients->merge($this->roleUsers($organizationId, $roles));
        }

        $userIds = array_values(array_filter(array_map('intval', (array) $rule->recipient_user_ids)));
        if ($userIds !== []) {
            $recipients = $recipients->merge(
                User::query()
                    ->where('organization_id', $organizationId)
                    ->whereIn('id', $userIds)
                    ->get()
            );
        }

        return $recipients->unique(fn(User $u): int => (int) $u->id)->values();
    }

    /**
     * Empfänger einer Eskalationsstufe 2/3 (MVP-331): Rollen-Inhaber plus
     * feste User der Stufe — dedupliziert, nur Mitglieder der Organisation.
     *
     * @return Collection<int, User>
     */
    private function escalationLevelRecipients(NotificationRule $rule, int $organizationId, int $level): Collection {
        $recipients = $this->roleUsers($organizationId, $rule->escalationRolesFor($level));

        $userIds = $rule->escalationUserIdsFor($level);
        if ($userIds !== []) {
            $recipients = $recipients->merge(
                User::query()
                    ->where('organization_id', $organizationId)
                    ->whereIn('id', $userIds)
                    ->get()
            );
        }

        return $recipients->unique(fn(User $u): int => (int) $u->id)->values();
    }

    /**
     * Empfänger, die das Recht im Team der Organisation tragen (Admins immer).
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    private function holdersOf(int $organizationId, Collection $users, string $ability): Collection {
        /** @var PermissionRegistrar $registrar */
        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($organizationId);

        try {
            return $users->filter(static function (User $user) use ($ability): bool {
                // Rollen im Team der Organisation neu laden, nicht aus einem anderen Kontext.
                $user->unsetRelation('roles')->unsetRelation('permissions');

                return $user->isAdmin() || $user->can($ability);
            })->values();
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
        }
    }

    /**
     * Inhaber einer (Org-)Rolle. Spatie-Rollen sind team-scoped, daher wird
     * der Registrar-Kontext temporär auf die Ziel-Organisation gesetzt
     * (wichtig für Konsolen-/Scanner-Läufe ohne HTTP-Mandantenkontext).
     *
     * @param  list<string>  $roles
     * @return Collection<int, User>
     */
    private function roleUsers(int $organizationId, array $roles): Collection {
        if ($roles === []) {
            return collect();
        }

        /** @var PermissionRegistrar $registrar */
        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($organizationId);

        try {
            return User::query()
                ->where('organization_id', $organizationId)
                // Rollen als Modelle im Guard `web`: über den customer-Guard
                // (Portal, z. B. Foto-Beanstandung) suchte Spatie die Namen
                // sonst im falschen Guard und brach mit RoleDoesNotExist ab.
                ->role(\App\Services\Org\OrganizationRoles::matching($roles, $organizationId))
                ->get();
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
        }
    }

    /**
     * Dedup-Claim über den Unique-Key von notification_dispatch_log:
     * genau ein Prozess gewinnt; alle weiteren (auch parallele) verlieren.
     */
    private function claimDispatch(int $organizationId, NotificationEvent $event, Model $subject, string $stage, int $recipientCount): bool {
        // Verschiebbare Termine: je Terminfassung eigene Stufen, die alten Zeilen bleiben.
        $stage = NotificationDispatchLog::stageFor($subject, $stage);
        $exists = NotificationDispatchLog::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('event', $event->value)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('stage', $stage)
            ->exists();

        if ($exists) {
            return false;
        }

        try {
            NotificationDispatchLog::query()->create([
                'organization_id' => $organizationId,
                'event' => $event->value,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'stage' => $stage,
                'recipient_count' => $recipientCount,
            ]);
        } catch (Throwable) {
            // Unique-Key verletzt → ein paralleler Lauf hat bereits versendet.
            return false;
        }

        return true;
    }

    /**
     * Versand an einen Empfänger über die laut Regel + Präferenzen erlaubten Kanäle.
     *
     * @param  array{title: string, message?: string|null, url?: string|null, icon?: string|null}  $payload
     */
    private function deliverTo(User $user, NotificationRule $rule, NotificationEvent $event, Model $subject, array $payload, string $stage): bool {
        $prefs = (array) $user->getPreference('notifications', []);
        // Krisen-/Notfallregeln dürfen Ruhezeiten überstimmen (Feature 070, D7).
        $quiet = $this->isQuietNow($user, $prefs) && ! $rule->override_quiet_hours;

        $channels = [];
        if ($rule->usesChannel(NotificationChannel::InApp)) {
            // In-App sammelt immer — unabhängig von Ruhezeit.
            $channels[] = 'database';
        }
        if ($rule->usesChannel(NotificationChannel::Mail) && ! $quiet
            && (StringHelper::parseBool(data_get($prefs, 'mail_enabled', true)) ?? false)) {
            $channels[] = 'mail';
        }

        $delivered = false;
        if ($channels !== []) {
            $user->notify(new GenericEventNotification($event, $payload, $channels, $stage));
            $delivered = true;
        }

        // SMS (Feature 147): eigener Weg, weil er Geld kostet und die Rufnummer
        // die Plattform verlässt — alle Tore (kritisches Ereignis, Opt-in der
        // Person, Gateway, Budget) liegen im SmsChannelService.
        if ($rule->usesChannel(NotificationChannel::Sms) && ! $quiet
            && app(SmsChannelService::class)->send($user, $event, $subject, $payload, NotificationDispatchLog::stageFor($subject, $stage))) {
            $delivered = true;
        }

        if ($rule->usesChannel(NotificationChannel::Push) && ! $quiet
            && (StringHelper::parseBool(data_get($prefs, 'push_enabled', true)) ?? false)) {
            $truncate = (int) Setting::get('notifications.push.body_truncate', 120);
            [$pushTitle, $pushBody] = $this->pushTextFor($user, $event, $payload);
            // Zustellung in der Queue (A2): ein Roundtrip je Subscription gehört
            // nicht in den Request des Auslösers. "delivered" heißt hier: es
            // gibt mindestens eine Subscription, an die zugestellt wird.
            if ($user->pushSubscriptions()->exists()) {
                WebPushDeliveryJob::dispatch((int) $user->id, [
                    'title' => $pushTitle,
                    'body' => mb_substr($pushBody, 0, $truncate),
                    'url' => (string) ($payload['url'] ?? ''),
                    'tag' => 'notification-' . $event->value,
                ]);
                $delivered = true;
            }
        }

        return $delivered;
    }

    /**
     * Push-Titel und -Text für einen konkreten Empfänger: tragen die Payloads
     * Lang-Keys, wird in dessen bevorzugter Sprache frisch gerendert (Push
     * läuft — anders als database/mail — nicht durch Laravels
     * preferredLocale-Wrapping).
     *
     * @param  array{title: string, title_key?: string|null, title_params?: array<string, mixed>|null, message?: string|null, message_key?: string|null, message_params?: array<string, mixed>|null}  $payload
     * @return array{0: string, 1: string}
     */
    private function pushTextFor(User $user, NotificationEvent $event, array $payload): array {
        $render = static function () use ($payload, $event): array {
            $body = NotificationText::message($payload);

            return [NotificationText::title($payload), $body !== '' ? $body : $event->label()];
        };

        $locale = $user->preferredLocale() ?? app()->getLocale();
        if ($locale === app()->getLocale()) {
            return $render();
        }

        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            return $render();
        } finally {
            app()->setLocale($previous);
        }
    }

    /**
     * Ruhezeit des Empfängers (preferences.notifications.quiet_from/quiet_to,
     * Format H:i, in der Anzeige-Zeitzone des Users). Unterstützt auch
     * Über-Nacht-Fenster (z. B. 22:00–06:00). Gilt nur für Mail/Push.
     *
     * @param  array<string, mixed>  $prefs
     */
    private function isQuietNow(User $user, array $prefs): bool {
        $from = (string) data_get($prefs, 'quiet_from', '');
        $to = (string) data_get($prefs, 'quiet_to', '');
        if ($from === '' || $to === '' || $from === $to) {
            return false;
        }

        $tz = $user->timezone ?: config('app.timezone', 'UTC');
        $now = Carbon::now($tz)->format('H:i');

        if ($from < $to) {
            return $now >= $from && $now < $to;
        }

        // Über-Nacht-Fenster (from > to), z. B. 22:00–06:00.
        return $now >= $from || $now < $to;
    }

    /**
     * Veröffentlicht das Ereignis als ausgehenden Webhook, sofern es eine
     * {@see WebhookEvent}-Entsprechung hat. Vollständig gekapselt: ein Fehler
     * hier darf die Benachrichtigung/Geschäftslogik nie scheitern lassen.
     *
     * @param  array{title: string, message?: string|null, url?: string|null, icon?: string|null}  $payload
     */
    private function publishWebhook(NotificationEvent $event, Model $subject, array $payload): void {
        try {
            $webhookEvent = WebhookEvent::forSource($event);
            if ($webhookEvent === null) {
                return;
            }

            $organizationId = $this->organizationIdOf($subject, null);
            if ($organizationId === null) {
                return;
            }

            // Minimaler, dokumentierter Payload: fachliches Subjekt (Typ + Sqid-
            // fähige ID) und ein knapper Titel. Bewusst arm an personenbezogenen
            // Daten — Empfänger reichern bei Bedarf über die REST-API an.
            $data = [
                'subject_type' => class_basename($subject),
                'subject_id' => $subject->getKey(),
                'title' => $payload['title'],
            ];
            if (isset($payload['url']) && $payload['url'] !== '') {
                $data['url'] = (string) $payload['url'];
            }

            app(WebhookDispatchService::class)->publish($webhookEvent, $organizationId, $data);
        } catch (Throwable $e) {
            if (app()->runningUnitTests()) {
                throw $e;
            }
            Log::warning('webhook: hook failed', [
                'event' => $event->value,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Text für Kanäle außerhalb der App (Chat, Kalender): aus Key und Parametern
     * in der Zeitzone der Organisation — der beim Erzeugen gerenderte Text trägt
     * Zeitpunkte in UTC.
     *
     * @param  array<string, mixed>  $payload
     */
    private function externalMessage(array $payload, int $organizationId): ?string {
        $organization = Organization::query()->withoutGlobalScopes()->find($organizationId);
        $text = NotificationText::message($payload, $organization instanceof Organization ? Tz::ofOrganization($organization) : null);

        return $text !== '' ? $text : null;
    }

    /**
     * Additiver Team-Messenger-Hook (Feature 056, MVP-119): fächert das Ereignis
     * an die aktiven, ausgehenden Chat-Kanäle (Teams/Mattermost) der Organisation
     * — org-weit (eine Kanal-URL je Kanal), nicht empfängerbezogen. Ausgewählt
     * über dieselbe Ereignis→Kanal-Matrix ({@see NotificationRule}). Zustellung
     * erfolgt asynchron mit Retry ({@see ChatWebhookDeliveryJob}).
     *
     * @param  array{title: string, message?: string|null, url?: string|null, icon?: string|null}  $payload
     */
    private function publishChatChannels(NotificationEvent $event, Model $subject, array $payload): void {
        try {
            $organizationId = $this->organizationIdOf($subject, null);
            if ($organizationId === null) {
                return;
            }

            $rule = NotificationRule::resolveFor($organizationId, $event);
            if (! $rule->enabled) {
                return;
            }

            $webhooks = ChatWebhook::query()
                ->where('organization_id', $organizationId)
                ->where('active', true)
                ->get();

            foreach ($webhooks as $webhook) {
                if (! $webhook->isActive() || ! $rule->usesChannel($webhook->channel())) {
                    continue;
                }

                ChatWebhookDeliveryJob::dispatch((int) $webhook->id, (string) $event->label(), [
                    'title' => (string) $payload['title'],
                    'message' => $this->externalMessage($payload, $organizationId),
                    'url' => isset($payload['url']) && $payload['url'] !== '' ? (string) $payload['url'] : null,
                ]);
            }
        } catch (Throwable $e) {
            if (app()->runningUnitTests()) {
                throw $e;
            }
            Log::warning('chat: hook failed', [
                'event' => $event->value,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Additiver Kalender-Kanal (MVP-331): terminartige Ereignisse (Payload mit
     * `due_at`) werden bei gewähltem Kalender-Kanal asynchron in die verbundenen
     * Kalender publiziert ({@see CalendarEventPublishJob}). Idempotent über
     * stabile UID + ExternalReference (erneutes Feuern aktualisiert statt
     * dupliziert); ohne Kalender-Verbindung passiert still nichts.
     *
     * @param  array{title: string, message?: string|null, url?: string|null, icon?: string|null, due_at?: \DateTimeInterface|string|null, required_ability?: string|null}  $payload
     */
    private function publishCalendarChannel(NotificationEvent $event, Model $subject, array $payload): void {
        try {
            $dueAt = $payload['due_at'] ?? null;
            if ($dueAt instanceof \DateTimeInterface) {
                $dueAtIso = Carbon::instance($dueAt)->toIso8601String();
            } elseif (is_string($dueAt) && $dueAt !== '') {
                $dueAtIso = Carbon::parse($dueAt)->toIso8601String();
            } else {
                return; // kein Datumsbezug → kein Kalendereintrag
            }

            $organizationId = $this->organizationIdOf($subject, null);
            if ($organizationId === null) {
                return;
            }

            $rule = NotificationRule::resolveFor($organizationId, $event);
            if (! $rule->enabled || ! $rule->usesChannel(NotificationChannel::Calendar)) {
                return;
            }

            CalendarEventPublishJob::dispatch(
                $organizationId,
                $subject->getMorphClass(),
                (int) $subject->getKey(),
                (string) $payload['title'],
                $this->externalMessage($payload, $organizationId),
                $dueAtIso,
            );
        } catch (Throwable $e) {
            if (app()->runningUnitTests()) {
                throw $e;
            }
            Log::warning('calendar: hook failed', [
                'event' => $event->value,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function organizationIdOf(Model $subject, ?User $affected): ?int {
        // Betriebsereignisse (Feature 041) können die Organisation selbst
        // als Subjekt tragen (Meldung ohne Aufgaben-Datensatz).
        if ($subject instanceof \App\Models\Platform\Organization) {
            return (int) $subject->getKey();
        }

        $orgId = $subject->getAttribute('organization_id') ?: $affected?->organization_id;

        return $orgId !== null ? (int) $orgId : null;
    }
}
