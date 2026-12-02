<?php
/*
 * Created on   : Mon Jun 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InboxActionService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Integration;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\Numbering\ContactNumberOutcome;
use App\Exceptions\ContactNumberTakenException;
use App\Models\Audit\AuditLog;
use App\Models\Customer\Customer;
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Models\Time\TimeEntry;
use App\Services\Stammdaten\{ContactDetailsWriter, ContactNumberAdopter};
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{Auth, DB, Gate, Lang, Request};
use RuntimeException;

/**
 * Führt die Anwender-Entscheidungen auf Zuordnungs-Inbox-Einträgen aus
 * (zuordnen / neu anlegen / Konflikt lösen / verwerfen) und schreibt dabei die
 * dauerhafte {@see ExternalReference}-Bindung.
 */
class InboxActionService {
    public function __construct(
        private readonly MatchProfileRegistry $registry,
        private readonly ContactDetailsWriter $contactDetails,
    ) {}

    /** Ordnet den Eintrag einem bestehenden lokalen Datensatz zu. */
    public function assignTo(IntegrationInboxItem $item, Model $target): void {
        $this->writeReference($item, $target);
        $this->handOver($item, $target);
        $this->close($item, IntegrationInboxStatus::ResolvedLinked, $target);
    }

    /** Legt einen neuen lokalen Datensatz aus dem gemappten Wertesatz an. */
    public function createFromItem(IntegrationInboxItem $item): Model {
        [$profile, $organization] = $this->creatable($item);
        $model = $profile->create($organization, $item->mapped_snapshot ?? []);

        $this->writeReference($item, $model);
        $this->handOver($item, $model);
        $this->close($item, IntegrationInboxStatus::ResolvedCreated, $model);

        return $model;
    }

    /**
     * Prüft ohne zu schreiben, ob „Neu anlegen“ den Eintrag annähme — der
     * Probelauf des Resolvers fällt damit dasselbe Urteil wie der echte Lauf (MVP-1881).
     *
     * @throws RuntimeException mit dem Grund der Ablehnung
     */
    public function assertCreatable(IntegrationInboxItem $item): void {
        $this->creatable($item);
    }

    /** @return array{0: Match\MatchProfile, 1: Organization} */
    private function creatable(IntegrationInboxItem $item): array {
        $profile = $this->registry->for($item->target_type);
        if ($profile === null) {
            throw new RuntimeException("Kein MatchProfile für {$item->target_type} registriert.");
        }

        $organization = Organization::query()->findOrFail($item->organization_id);
        $mapped = $item->mapped_snapshot ?? [];
        // Eine fremdgeführte Nummer wird nicht frei angelegt (MVP-1860): der Datensatz kommt mit dem Abgleich des Programms.
        $led = $profile->ledFields($organization, (string) $item->plugin_id);
        if ($led !== null) {
            $carried = array_values(array_filter($led['fields'], static fn (string $field): bool => trim((string) ($mapped[$field] ?? '')) !== ''));
            if ($carried !== []) {
                throw new RuntimeException((string) __('integration.led_fields.create_refused', ['program' => $led['program'], 'fields' => $this->ledFieldNames($carried)]));
            }
        }

        return [$profile, $organization];
    }

    /** Der Bezugsdatensatz des Falls (etwa eine Terminanfrage) übernimmt die Zuordnung selbst. */
    private function handOver(IntegrationInboxItem $item, Model $target): void {
        $subject = $item->referenceable;
        if ($subject instanceof Contracts\AcceptsInboxAssignment && $subject !== $target) {
            $subject->acceptInboxAssignment($target);
        }
    }

    /**
     * Konflikt zugunsten der Remote-Werte lösen (abweichende Felder übernehmen).
     *
     * @return string|null Hinweis, wenn fremdgeführte Felder stehen blieben
     */
    public function acceptRemote(IntegrationInboxItem $item): ?string {
        $this->assertHasRemoteState($item);

        // Vor der Suche nach dem lokalen Datensatz: eine neue Fremdzeit im gesperrten Monat hat keinen.
        if ($item->isLockedMonthCase()) {
            throw new RuntimeException((string) __('integration.time_import.locked_month.accept_refused'));
        }

        $model = $item->referenceable;
        if (! $model instanceof Model) {
            throw new RuntimeException('Konflikt-Eintrag ohne lokalen Datensatz.');
        }

        // Ein verschwundener Termin hat keinen Fremdstand (MVP-1528).
        if ($item->isRemoteDeletion()) {
            throw new RuntimeException((string) __('import.ical_subscription.removed_accept_refused'));
        }

        // Festgeschriebene Datensätze (abgerechnete Zeiten) dürfen nicht per Klick
        // auf den Fremdstand gezogen werden — sonst änderte sich die Grundlage
        // eines Belegs. Klar sagen statt still nichts tun.
        if (($item->remote_snapshot['resolution'] ?? null) === IntegrationInboxItem::RESOLUTION_ACKNOWLEDGE_ONLY) {
            throw new RuntimeException(self::billedMessage());
        }

        // Programmnummer schon vergeben (MVP-1132): erst übernehmbar, wenn der Inhaber umnummeriert ist.
        if (($item->remote_snapshot['reason'] ?? null) === IntegrationInboxItem::REASON_NUMBER_TAKEN
            && ($model instanceof Customer || $model instanceof Supplier)) {
            $number = (string) ($item->mapped_snapshot['number'] ?? '');
            $outcome = app(ContactNumberAdopter::class)->adopt($model, $item->plugin_id, $number);
            if ($outcome === ContactNumberOutcome::Taken) {
                throw ContactNumberTakenException::local($number, (string) app(ContactNumberAdopter::class)->holder($model, $number)?->displayLabel());
            }
            $this->close($item, IntegrationInboxStatus::ResolvedRemote, $model);

            return null;
        }

        $changes = array_intersect_key(
            $item->mapped_snapshot ?? [],
            array_flip($item->diff_fields ?? []),
        );
        $hint = $this->dropLedFields($item, $changes);
        // Kontakt-Inline-Felder gehen über den Writer nach contact_* (F8/E6);
        // die Inline-Spalten füllt danach die Projektion.
        $contactFields = $model instanceof Customer || $model instanceof Supplier
            ? ContactDetailsWriter::pullInline($changes)
            : [];

        if ($changes !== []) {
            $model->fill($changes)->save();
        }

        if ($contactFields !== []) {
            /** @var Customer|Supplier $model */
            $this->contactDetails->writeInline($model, $contactFields);
        }

        $this->close($item, IntegrationInboxStatus::ResolvedRemote, $model);

        return $hint;
    }

    /**
     * Nimmt Felder aus der Übernahme, die ein anderes Programm führt (MVP-1860).
     * Bleibt nichts übrig, gibt es nichts zu übernehmen.
     *
     * @param  array<string, mixed>  $changes
     */
    private function dropLedFields(IntegrationInboxItem $item, array &$changes): ?string {
        $organization = Organization::query()->find($item->organization_id);
        $led = $organization instanceof Organization
            ? $this->registry->for((string) $item->target_type)?->ledFields($organization, (string) $item->plugin_id)
            : null;
        $kept = $led === null ? [] : array_values(array_intersect($led['fields'], array_keys($changes)));
        if ($led === null || $kept === []) {
            return null;
        }

        $changes = array_diff_key($changes, array_flip($kept));
        $replace = ['program' => $led['program'], 'fields' => $this->ledFieldNames($kept)];
        if ($changes === []) {
            throw new RuntimeException((string) __('integration.led_fields.accept_refused', $replace));
        }

        return (string) __('integration.led_fields.accept_kept', $replace);
    }

    /**
     * Verschwundener Kalendertermin (MVP-1528): die gebuchte Zeit löschen.
     * Es gilt dasselbe Recht wie bei der normalen Löschung; eine abgerechnete
     * Zeit bleibt auch für Admins stehen.
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     */
    public function deleteRemovedTimeEntry(IntegrationInboxItem $item, User $actor): void {
        $entry = $item->referenceable;
        if (! $item->isRemoteDeletion() || ! $entry instanceof TimeEntry) {
            throw new RuntimeException((string) __('import.ical_subscription.removed_delete_unavailable'));
        }
        if ($entry->exported) {
            throw new RuntimeException(self::billedMessage());
        }
        Gate::forUser($actor)->authorize('delete', $entry);

        DB::transaction(function () use ($item, $entry): void {
            $entry->delete();
            $this->close($item, IntegrationInboxStatus::ResolvedRemote, null);
        });
    }

    /** Konflikt zugunsten der lokalen Werte schließen — und lokal auch extern durchsetzen. */
    public function keepLocal(IntegrationInboxItem $item): void {
        $this->assertHasRemoteState($item);
        $this->close($item, IntegrationInboxStatus::ResolvedLocal, $item->referenceable);

        // „Lokal behalten" heißt: der lokale Stand soll auch extern gelten — sonst meldet der nächste Abgleich
        // denselben Konflikt. Mit Outbox-Dispatcher (MVP-114) werden die Konfliktfelder enqueued; ohne Rückkanal unberührt.
        $model = $item->referenceable;
        if ($model instanceof Model
            && $item->case_type === IntegrationInboxItem::CASE_CONFLICT
            && app(IntegrationOutboxDispatcherResolver::class)->for($item->plugin_id) !== null) {
            app(IntegrationOutboxService::class)->enqueue(
                (int) $item->organization_id,
                $item->plugin_id,
                strtolower(class_basename($model)) . '.update',
                [
                    'external_id' => $item->external_id,
                    'fields' => (array) ($item->diff_fields ?? []),
                ],
                'inbox-keep-local:' . $item->getKey(),
                $model,
            );
        }
    }

    /** Eintrag verwerfen (bewusst nicht zuordnen). */
    public function dismiss(IntegrationInboxItem $item): void {
        $this->close($item, IntegrationInboxStatus::Dismissed, null);
    }

    /**
     * Schließt einen Eintrag mit gegebenem Status + Audit (`integration.inbox_resolved`)
     * für plugin-spezifische Auflöser, die die Fachlogik selbst erledigen (z. B.
     * die WebDAV-Konfliktauflösung, Rang 18). Zentraler Abschluss statt Nachbau.
     */
    public function markResolved(IntegrationInboxItem $item, IntegrationInboxStatus $status, ?Model $resolvedTo = null): void {
        $this->close($item, $status, $resolvedTo);
    }

    /**
     * Eine gescheiterte Übertragung trägt keinen Fremdstand: „Remote übernehmen“ änderte nichts, „Lokal behalten“
     * reihte eine Operation ein, die ihr Dispatcher ablehnt oder ohne Wirkung bestätigt (MVP-1907).
     */
    private function assertHasRemoteState(IntegrationInboxItem $item): void {
        if ($item->isOutboxFailure()) {
            throw new RuntimeException((string) __('integration.outbox.no_remote_state'));
        }
    }

    private static function billedMessage(): string {
        return (string) __('Dieser Datensatz ist bereits abgerechnet — der Fremdstand kann nicht übernommen werden. Bitte den Fall zur Kenntnis nehmen und die Abweichung über eine Korrektur buchen.');
    }

    private function writeReference(IntegrationInboxItem $item, Model $target): void {
        if ($item->external_id === null || $item->external_id === '') {
            return; // ohne stabile Fremd-ID keine dauerhafte Bindung
        }

        ExternalReference::query()->updateOrCreate(
            [
                'plugin_id' => $item->plugin_id,
                'external_type' => $item->external_type,
                'referenceable_type' => $target->getMorphClass(),
                'referenceable_id' => $target->getKey(),
            ],
            [
                'organization_id' => $item->organization_id,
                'external_id' => $item->external_id,
                'payload' => $item->remote_snapshot,
                'synced_at' => now(),
            ],
        );
    }

    private function close(IntegrationInboxItem $item, IntegrationInboxStatus $status, ?Model $resolvedTo): void {
        $item->update([
            'status' => $status,
            'resolved_to_type' => $resolvedTo?->getMorphClass(),
            'resolved_to_id' => $resolvedTo?->getKey(),
            'resolved_by' => Auth::id(),
            'resolved_at' => now(),
        ]);

        // Nachvollziehbare Entscheidung (MVP-116): wer hat welchen Fall wie gelöst (inkl. Konfliktfeldern, ohne
        // Snapshot-Inhalte). user_id über Auth::user() statt Auth::id() (vgl. Auditable::resolveAuditUserId).
        $actor = Auth::user();
        AuditLog::create([
            'organization_id' => $item->organization_id,
            'user_id' => $actor instanceof \App\Models\Platform\User ? (int) $actor->getKey() : null,
            'event' => 'integration.inbox_resolved',
            'auditable_type' => MorphMap::stableKey($item::class),
            'auditable_id' => $item->getKey(),
            'changes' => [
                'status' => $status->value,
                'case_type' => $item->case_type,
                'plugin_id' => $item->plugin_id,
                'external_id' => $item->external_id,
                'diff_fields' => $item->diff_fields,
            ],
            'ip' => Request::ip(),
            'user_agent' => substr((string) Request::userAgent(), 0, 255),
        ]);
    }

    /** @param list<string> $fields */
    private function ledFieldNames(array $fields): string {
        return implode(', ', array_map(static function (string $field): string {
            $key = 'integration.led_fields.field.' . $field;

            return Lang::has($key) ? (string) __($key) : $field;
        }, $fields));
    }
}
