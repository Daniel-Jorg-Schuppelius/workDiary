<?php
/*
 * Created on   : Tue Aug 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LeadService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Sales;

use App\Enums\Sales\{LeadSource, LeadStatus};
use App\Models\Calendar\AppointmentRequest;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Sales\{Lead, LeadIntake, LeadIntakeLink};
use App\Services\Licensing\ModuleExtensions;
use App\Services\Sales\Contracts\LeadConversionCheck;
use App\Services\Sales\Intake\{LeadIntakeLinkService, LeadIntakeRetention};
use App\Services\Stammdaten\ContactDetailsWriter;
use Illuminate\Support\{Carbon, Collection};
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Lead-Pipeline (Feature 091, MVP-654/655): Statusführung, Dublettenprüfung
 * und Konvertierung.
 *
 * Zwei Festlegungen tragen die Konvertierung:
 *
 * 1. **Dublettenprüfung vor der Anlage, nicht danach.** Ein zweiter
 *    Kundenstamm durch die Hintertür ist genau das, was die Merge-Services
 *    hinterher mühsam aufräumen — die Kandidaten werden VOR dem Anlegen
 *    gezeigt, und die Verbindung mit einem Bestandskunden ist gleichwertige
 *    Option, nicht Ausnahme.
 * 2. **Die Lead-Akte bleibt.** Notizen werden nicht auf den Kunden
 *    umgehängt — das verfälschte die Historie („wer wusste wann was" gehört
 *    zur Akquise-Akte). Kunde und Lead verweisen aufeinander.
 */
class LeadService {
    use \App\Services\Concerns\AssertsStatusTransition;

    /** @var list<string> */
    private array $conversionNotices = [];

    public function transition(Lead $lead, LeadStatus $to, ?string $reason = null): Lead {
        $this->assertStatusTransition($lead->status, $to);

        $lead->forceFill([
            'status' => $to,
            'discard_reason' => $to === LeadStatus::Discarded ? $reason : null,
            'last_contact_at' => Carbon::now(),
        ])->save();

        $lead->audit('lead.status_changed', ['to' => $to->value, 'reason' => $reason]);
        if ($to->isFinal()) {
            app(LeadIntakeLinkService::class)->closeForLead($lead);
        }

        return $lead;
    }

    /**
     * Mögliche Bestandskunden-Dubletten für diesen Lead.
     *
     * Bewusst schmale Heuristik (Name + E-Mail) statt des vollen
     * EntityMatcher-Profils: Hier geht es um eine Warnliste vor der Anlage,
     * nicht um Bestandsbereinigung.
     *
     * @return Collection<int, Customer>
     */
    public function duplicateCandidates(Lead $lead): Collection {
        // Ausdrücklich an die Organisation des Leads gebunden: aus einem Job
        // ohne gebundene Organisation filterte der globale Scope nicht.
        $query = Customer::query()->where('organization_id', $lead->organization_id)->limit(5);

        $terms = array_values(array_filter([
            trim((string) $lead->company),
            trim((string) $lead->contact_name),
        ], static fn (string $t): bool => mb_strlen($t) >= 3));
        $email = trim((string) $lead->email);

        if ($terms === [] && $email === '') {
            return new Collection;
        }

        $query->where(function ($q) use ($terms, $email): void {
            foreach ($terms as $term) {
                $q->orWhereLikeEscaped('name', $term);
            }
            if ($email !== '') {
                $q->orWhere('email', $email);
            }
        });

        return new Collection($query->orderBy('name')->get()->all());
    }

    /**
     * Lead aus einer Terminbuchung ohne Kundenbezug (MVP-807, Entscheid P8-25).
     *
     * Dieselbe Dublettenprüfung wie bei der manuellen Anlage — nur dass hier
     * niemand die Warnliste sieht. Deshalb gilt: Gibt es mögliche
     * Bestandskunden, entsteht **kein** Lead; die Buchung bleibt in der
     * Zuordnungs-Inbox, und ein Mensch entscheidet. Bucht dieselbe Adresse
     * erneut, hängt die Buchung am offenen Lead statt einen zweiten anzulegen.
     */
    public function fromAppointment(AppointmentRequest $appointment): ?Lead {
        if ($appointment->customer_id !== null || $appointment->lead_id !== null) {
            return null;
        }

        $email = trim((string) $appointment->invitee_email);
        $name = trim((string) $appointment->invitee_name);
        if ($email === '' && $name === '') {
            return null;
        }

        if ($email !== '') {
            $open = Lead::query()
                ->where('organization_id', $appointment->organization_id)
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
                ->whereNotIn('status', [LeadStatus::Converted->value, LeadStatus::Discarded->value])
                ->whereNull('anonymized_at')
                ->first();
            if ($open instanceof Lead) {
                return $open;
            }
        }

        $lead = new Lead([
            'organization_id' => $appointment->organization_id,
            'contact_name' => $name !== '' ? $name : null,
            'email' => $email !== '' ? $email : null,
            'source' => LeadSource::Booking,
            'status' => LeadStatus::New,
            'interest' => $appointment->service_label,
            'responsible_user_id' => $appointment->assigned_user_id,
            'last_contact_at' => Carbon::now(),
        ]);

        if ($this->duplicateCandidates($lead)->isNotEmpty()) {
            return null;
        }

        $lead->save();
        $lead->audit('lead.created', ['source' => LeadSource::Booking->value, 'appointment_request_id' => $appointment->id]);

        return $lead;
    }

    /**
     * Konvertiert den Lead: verbindet ihn mit einem Bestandskunden ODER legt
     * einen neuen an. Beides setzt den Endzustand `converted`.
     *
     * Prüfungen der Module (Erweiterungspunkt {@see LeadConversionCheck},
     * Feature 200) können die Umwandlung sperren — etwa ohne angenommene
     * Aufnahmeakte bei aktivem GwG-Paket — und übergeben danach Daten an den
     * Kunden. Ihre Hinweise liefert {@see conversionNotices()}.
     */
    public function convert(Lead $lead, User $actor, ?Customer $existing = null): Customer {
        if ($lead->status === LeadStatus::Converted) {
            throw new RuntimeException((string) __('Dieser Lead ist bereits konvertiert.'));
        }
        if ($lead->status === LeadStatus::Discarded) {
            throw new RuntimeException((string) __('Ein verworfener Lead wird erst requalifiziert, dann konvertiert.'));
        }

        $checks = $this->conversionChecks($lead);
        foreach ($checks as $check) {
            $reason = $check->blockingReason($lead);
            if ($reason !== null) {
                throw new RuntimeException($reason);
            }
        }
        $this->conversionNotices = [];

        return DB::transaction(fn (): Customer => $this->convertInTransaction($lead, $actor, $existing, $checks));
    }

    /**
     * Hinweise der letzten Umwandlung (etwa unvollständige Fristmerkmale aus der Aufnahmeakte).
     *
     * @return list<string>
     */
    public function conversionNotices(): array {
        return $this->conversionNotices;
    }

    /**
     * @param  list<LeadConversionCheck>  $checks
     */
    private function convertInTransaction(Lead $lead, User $actor, ?Customer $existing, array $checks): Customer {
        $customer = $existing ?? Customer::query()->create([
            'organization_id' => $lead->organization_id,
            'name' => $lead->displayName(),
            'contact_person' => $lead->contact_name,
            'email' => $lead->email,
            'phone' => $lead->phone,
        ]);

        if ($existing === null) {
            $address = $lead->postalAddress();
            if ($address['has_any']) {
                app(ContactDetailsWriter::class)->writeAddress($customer, $address);
            }
        }

        $lead->forceFill([
            'status' => LeadStatus::Converted,
            'customer_id' => $customer->id,
            'last_contact_at' => Carbon::now(),
        ])->save();

        $lead->audit('lead.converted', [
            'customer_id' => $customer->id,
            'existing' => $existing !== null,
        ]);
        app(LeadIntakeLinkService::class)->closeForLead($lead, $actor);

        foreach ($checks as $check) {
            array_push($this->conversionNotices, ...$check->converted($lead, $customer, $existing === null, $actor));
        }

        return $customer;
    }

    /**
     * Prüfungen der für die Organisation aktiven Module.
     *
     * @return list<LeadConversionCheck>
     */
    private function conversionChecks(Lead $lead): array {
        $checks = [];
        foreach (app(ModuleExtensions::class)->activeFor(LeadConversionCheck::class, $lead->organization_id !== null ? (int) $lead->organization_id : null) as $class) {
            $check = app($class);
            if ($check instanceof LeadConversionCheck) {
                $checks[] = $check;
            }
        }

        return $checks;
    }

    /**
     * Anonymisiert einen Lead (Retention-Purge): PII verschwindet, die
     * Kennzahl (Quelle, Status, Zeitraum) bleibt für die Pipeline-Statistik.
     * Auch die Notizen, Anhänge und eigenen Felder der Akte — sie sind Teil der PII.
     */
    public function anonymize(Lead $lead): void {
        // Aufnahmeakten (Feature 200): mit laufender Aufbewahrung (GwG) bleiben sie, sonst gehen sie mit.
        app(LeadIntakeRetention::class)->onLeadAnonymized($lead);
        // Links zum Aufnahmebogen (Feature 219) — auch an einer aufbewahrten Akte führen sie nirgends mehr hin.
        LeadIntakeLink::query()->withoutGlobalScopes()
            ->where('organization_id', $lead->organization_id)
            ->whereIn('lead_intake_id', LeadIntake::query()->withoutGlobalScopes()->where('lead_id', $lead->id)->select('id'))
            ->delete();
        $lead->addresses()->delete();
        // Anhänge, eigene Felder und Schlagworte (Feature 182) können personenbezogen sein.
        $lead->attachments()->get()->each->delete();
        $lead->customFieldValue()->delete();
        $lead->tags()->detach();
        // `body` ist NOT NULL — null brach die Anonymisierung jedes Leads mit Notiz auf MariaDB ab.
        $lead->communicationNotes()->update(['subject' => (string) __('Anonymisiert'), 'body' => '']);
        $lead->forceFill([
            'company' => null,
            'contact_name' => null,
            'contact_salutation' => null,
            'contact_title' => null,
            'contact_first_name' => null,
            'contact_middle_names' => null,
            'contact_last_name' => null,
            'email' => null,
            'phone' => null,
            'interest' => null,
            // Eingefrorene Website-Anfrage (Feature 219): Schema und Werte gehen mit.
            'inquiry' => null,
            'anonymized_at' => Carbon::now(),
        ])->save();
    }

    /**
     * Verlauf des Leads (MVP-1295): eigene Ereignisse und die der Angebote aus
     * ihm, neueste zuerst — aus der Audit-Kette, nicht nachgebaut.
     *
     * @return list<array{at: \Carbon\Carbon|null, label: string, quote: \App\Models\Sales\Quote|null}>
     */
    public function history(Lead $lead, int $limit = 50): array {
        /** @var \Illuminate\Support\Collection<int, \App\Models\Sales\Quote> $quotes */
        $quotes = $lead->quotes()->get(['id', 'number', 'organization_id'])->keyBy('id');
        $logs = \App\Models\Audit\AuditLog::query()
            ->where('organization_id', $lead->organization_id)
            ->where(fn ($q) => $q
                ->where(fn ($l) => $l->where('auditable_type', \App\Support\MorphMap::stableKey(Lead::class))->where('auditable_id', $lead->id))
                ->orWhere(fn ($l) => $l->where('auditable_type', \App\Support\MorphMap::stableKey(\App\Models\Sales\Quote::class))->whereIn('auditable_id', $quotes->keys())))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'event', 'auditable_type', 'auditable_id', 'created_at']);

        return array_values($logs->map(fn (\App\Models\Audit\AuditLog $log): array => [
            'at' => $log->created_at,
            'label' => $log->eventLabel(),
            'quote' => $log->auditable_type === \App\Support\MorphMap::stableKey(\App\Models\Sales\Quote::class) ? $quotes->get($log->auditable_id) : null,
        ])->all());
    }
}
