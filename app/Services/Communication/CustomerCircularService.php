<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerCircularService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Communication;

use App\Enums\Communication\{CommunicationVisibility, CustomerCircularRecipientStatus, CustomerCircularStatus};
use App\Jobs\Communication\CustomerCircularSendJob;
use App\Mail\CustomerCircularMail;
use App\Models\Communication\{CustomerCircular, CustomerCircularRecipient};
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Services\Stammdaten\ContactPersons;
use App\Support\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Mail};
use RuntimeException;
use Throwable;

/**
 * Kundenrundschreiben (Feature 119, MVP-608).
 *
 * Der Versand ist ein **Geschäftsvorgang mit Nachweis**, kein Newsletter: Je
 * Empfänger entsteht eine Zeile — auch für Übersprungene. Die Mitteilung
 * landet zusätzlich als Kommunikationsnotiz in der Kundenakte, wo man sie
 * sucht, statt in einem Versand-Log daneben.
 */
class CustomerCircularService {
    /** Org-Einstellung „Versand braucht eine zweite Freigabe" (Feature 119). */
    public const string APPROVAL_SETTING = 'communication.circular_approval';

    public function __construct(private readonly CommunicationNoteService $notes) {}

    /**
     * Empfängerkreis auflösen — über die BESTEHENDEN Kundenfilter, kein
     * zweiter Filtermechanismus. Ein Verteiler (MVP-2068) ergänzt Kunden von
     * Hand (`include`) und nimmt welche aus (`exclude`); ohne Filterkriterium
     * bilden die ergänzten Kunden allein den Kreis. Es sind immer nur Kunden
     * der eigenen Organisation.
     *
     * @param array<string, mixed> $filters
     * @return Collection<int, Customer>
     */
    public function audience(array $filters, bool $mandatory = false): Collection {
        return $this->audienceQuery($filters, $mandatory)->orderBy('name')->get();
    }

    /**
     * @param array<string, mixed> $filters
     * @return Builder<Customer>
     */
    public function audienceQuery(array $filters, bool $mandatory = false): Builder {
        $include = self::customerIds($filters['include'] ?? []);
        $exclude = self::customerIds($filters['exclude'] ?? []);
        $search = trim((string) ($filters['search'] ?? ''));
        $hasCriteria = $search !== '' || filled($filters['city'] ?? null) || filled($filters['zip_prefix'] ?? null) || ! empty($filters['with_active_projects']);

        $query = Customer::query()->whereNull('archived_at');
        $query->where(function (Builder $circle) use ($filters, $search, $hasCriteria, $include): void {
            if ($hasCriteria || $include === []) {
                $circle->where(function (Builder $match) use ($filters, $search): void {
                    if ($search !== '') {
                        $match->search($search);
                    }
                    if (filled($filters['city'] ?? null)) {
                        $match->where('address_city', $filters['city']);
                    }
                    if (filled($filters['zip_prefix'] ?? null)) {
                        // whereLikeEscaped statt rohem LIKE: sonst wirkt ein `%` aus der
                        // Eingabe als Platzhalter (App-Konvention).
                        $match->whereLikeEscaped('address_zip', (string) $filters['zip_prefix'], 'prefix');
                    }
                    if (! empty($filters['with_active_projects'])) {
                        $match->whereHas('projects', fn ($q) => $q->whereNull('archived_at'));
                    }
                });
            }
            if ($include !== []) {
                $circle->orWhereIn('id', $include);
            }
        });
        if ($exclude !== []) {
            $query->whereNotIn('id', $exclude);
        }

        // Werbe-Opt-out gilt IMMER — außer bei Pflichtmitteilungen, und die
        // sind ausdrücklich als solche markiert.
        if (! $mandatory) {
            $query->where('no_bulk_mail', false);
        }

        return $query;
    }

    /**
     * Versand anstoßen: prüft Freigabe und Empfängerkreis, setzt `sending`
     * und übergibt an die Queue ({@see CustomerCircularSendJob}) — die SMTP-
     * Schleife gehört nicht in den HTTP-Request (Vollscan 2026-08-23, A3/J4).
     * Ein hängendes `sending` (abgebrochener Lauf) darf erneut angestoßen
     * werden; der Job überspringt bereits erreichte Empfänger.
     */
    public function send(CustomerCircular $circular, User $actor): CustomerCircular {
        if ($circular->is_template) {
            throw new RuntimeException((string) __('circular.template.not_sendable'));
        }
        $resume = $circular->status === CustomerCircularStatus::Sending;
        if (! $resume && ! $circular->status->canTransitionTo(CustomerCircularStatus::Sending)) {
            throw new RuntimeException((string) __('circular.already_sent'));
        }
        if (! $resume && $this->approvalRequired() && ! $circular->isApproved()) {
            throw new RuntimeException((string) __('circular.error.approval_missing'));
        }

        $recipients = $this->audience((array) ($circular->filters ?? []), (bool) $circular->is_mandatory);
        if ($recipients->isEmpty()) {
            throw new RuntimeException((string) __('circular.no_recipients'));
        }

        $circular->forceFill(['status' => CustomerCircularStatus::Sending])->save();
        if (! $resume) {
            $circular->audit('circular.send_started', ['recipients' => $recipients->count(), 'by_user_id' => (int) $actor->id]);
        }

        CustomerCircularSendJob::dispatch((int) $circular->id, (int) $actor->id);

        return $circular->refresh();
    }

    /**
     * Zustellung (Queue): je Empfänger eine Nachweiszeile und eine
     * Kommunikationsnotiz. Idempotent über die Unique (circular, customer) —
     * Empfänger mit Status sent/skipped werden beim Wiederanlauf übersprungen,
     * fehlgeschlagene erneut versucht. Liefert false, solange nach dem Batch
     * noch Empfänger offen sind.
     */
    public function deliver(CustomerCircular $circular, User $actor, ?int $batchSize = null): bool {
        if ($circular->status !== CustomerCircularStatus::Sending) {
            return true;
        }

        $batchSize = max(1, $batchSize ?? (int) config('circular.batch_size', 200));
        $recipients = $this->audience((array) ($circular->filters ?? []), (bool) $circular->is_mandatory);
        $done = CustomerCircularRecipient::query()
            ->where('customer_circular_id', $circular->id)
            ->whereIn('status', [CustomerCircularRecipientStatus::Sent, CustomerCircularRecipientStatus::Skipped])
            ->pluck('customer_id')
            ->flip();

        $open = $recipients->reject(fn (Customer $customer): bool => $done->has((int) $customer->id))->values();
        foreach ($open->take($batchSize) as $customer) {
            $this->sendTo($circular, $customer, $actor);
        }
        if ($open->count() > $batchSize) {
            return false; // nächster Batch folgt (Job reicht sich weiter)
        }

        $circular->forceFill([
            'status' => CustomerCircularStatus::Sent,
            'sent_at' => CarbonImmutable::now(),
            'sent_by' => $actor->id,
        ])->save();

        $circular->audit('circular.sent', [
            'recipients' => $recipients->count(),
            'mandatory' => (bool) $circular->is_mandatory,
        ]);

        return true;
    }

    /**
     * Vier-Augen-Freigabe: Eine Mail an alle Kunden ist der Fall, in dem ein
     * zweites Paar Augen am meisten wert ist. Bewusst als Org-Einstellung mit
     * Default AUS — wer allein arbeitet, hätte sonst eine Sperre ohne Ausweg.
     */
    public function approvalRequired(): bool {
        return (bool) Setting::get(self::APPROVAL_SETTING, false);
    }

    /**
     * Freigabe erteilen. Die freigebende Person muss eine andere sein als die
     * anlegende — sonst wäre es keine Kontrolle, sondern ein zweiter Klick.
     */
    /** Kopie als Vorlage (MVP-1285): Inhalt, Filter und Anhänge, ohne Versand- und Freigabestand. */
    public function asTemplate(CustomerCircular $circular, ?User $actor): CustomerCircular {
        return DB::transaction(function () use ($circular, $actor): CustomerCircular {
            $template = CustomerCircular::query()->create([
                'organization_id' => $circular->organization_id,
                'subject' => $circular->subject,
                'body' => $circular->body,
                'body_html' => $circular->body_html,
                'circular_list_id' => $circular->circular_list_id,
                'is_mandatory' => $circular->is_mandatory,
                'portal_notice' => $circular->portal_notice,
                'filters' => $circular->filters,
                'is_template' => true,
                'created_by' => $actor?->id,
            ]);
            $this->copyAttachments($circular, $template, $actor);

            return $template;
        });
    }

    /** Anhänge als eigene Dateien kopieren — eine Vorlage überlebt das Löschen ihrer Kopien und umgekehrt. */
    public function copyAttachments(CustomerCircular $from, CustomerCircular $to, ?User $actor): void {
        foreach ($from->attachments as $attachment) {
            $path = 'attachments/' . now()->format('Y/m') . '/' . \Illuminate\Support\Str::uuid()->toString() . '.' . (\CommonToolkit\Helper\FileSystem\File::extension((string) $attachment->path) ?: 'bin');
            \Illuminate\Support\Facades\Storage::disk((string) $attachment->disk)->copy((string) $attachment->path, $path);
            $to->attachments()->create([
                'organization_id' => $to->organization_id,
                'user_id' => $actor->id ?? $attachment->user_id,
                'disk' => $attachment->disk,
                'path' => $path,
                'original_name' => $attachment->original_name,
                'mime' => $attachment->mime,
                'size' => $attachment->size,
            ]);
        }
    }

    public function approve(CustomerCircular $circular, User $actor): CustomerCircular {
        if ($circular->is_template) {
            throw new RuntimeException((string) __('circular.template.not_sendable'));
        }
        if (! $circular->isDraft()) {
            throw new RuntimeException((string) __('circular.already_sent'));
        }
        if ((int) $circular->created_by === (int) $actor->id) {
            throw new RuntimeException((string) __('circular.error.approval_self'));
        }

        $circular->forceFill([
            'approved_by' => $actor->id,
            'approved_at' => CarbonImmutable::now(),
        ])->save();

        $circular->audit('circular.approved', ['by_user_id' => (int) $actor->id]);

        return $circular->refresh();
    }

    private function sendTo(CustomerCircular $circular, Customer $customer, User $actor): void {
        // Empfänger nach Bereich, sonst Hauptkontakt (Feature 217) — dieselbe Wahl wie überall.
        $recipient = ContactPersons::recipientFor($customer, self::area($circular));
        $email = (string) ($recipient['email'] ?? '');
        $values = $this->placeholders($customer, $recipient);
        $body = strtr((string) $circular->body, $values);
        $html = $circular->body_html !== null && $circular->body_html !== ''
            ? strtr($circular->body_html, array_map(static fn (string $value): string => e($value), $values))
            : null;

        if ($email === '') {
            // Ohne Adresse ist der Kunde NICHT erreicht — das ist die
            // wichtigere Zeile als ein „versendet".
            $this->recordRecipient($circular, $customer, null, CustomerCircularRecipientStatus::Skipped, 'no_email');

            return;
        }

        try {
            Mail::to($email)->send(new CustomerCircularMail($circular, $customer, $body, $html));
        } catch (Throwable $e) {
            $this->recordRecipient($circular, $customer, $email, CustomerCircularRecipientStatus::Failed, class_basename($e));

            return;
        }

        $note = null;
        try {
            $note = $this->notes->create($customer, $actor, [
                'type' => 'email',
                'direction' => 'outbound',
                'occurred_at' => CarbonImmutable::now()->toDateTimeString(),
                'subject' => (string) $circular->subject,
                'body' => $body,
                // Nur ausdrücklich freigegebene Rundschreiben erscheinen im
                // Kundenportal — Default bleibt intern.
                'visibility' => $circular->portal_notice
                    ? CommunicationVisibility::Customer->value
                    : CommunicationVisibility::Internal->value,
            ]);
        } catch (Throwable) {
            // Der Nachweis in der Kundenakte ist wichtig, aber er darf den
            // bereits erfolgten Versand nicht als Fehlschlag erscheinen lassen.
        }

        $this->recordRecipient($circular, $customer, $email, CustomerCircularRecipientStatus::Sent, null, $note?->id);
    }

    private function recordRecipient(
        CustomerCircular $circular,
        Customer $customer,
        ?string $email,
        CustomerCircularRecipientStatus $status,
        ?string $reason = null,
        ?int $noteId = null,
    ): void {
        DB::transaction(function () use ($circular, $customer, $email, $status, $reason, $noteId): void {
            CustomerCircularRecipient::query()->updateOrCreate(
                ['customer_circular_id' => $circular->id, 'customer_id' => $customer->id],
                [
                    'organization_id' => $circular->organization_id,
                    'email' => $email,
                    'status' => $status,
                    'reason' => $reason,
                    'sent_at' => $status === CustomerCircularRecipientStatus::Sent ? CarbonImmutable::now() : null,
                    'communication_note_id' => $noteId,
                ],
            );
        });
    }

    /** Bereich des Kreises, wie ihn das Rundschreiben beim Anlegen übernommen hat. */
    public static function area(CustomerCircular $circular): ?string {
        $area = $circular->filters['area'] ?? null;

        return is_string($area) && $area !== '' ? $area : null;
    }

    /**
     * Platzhalter der Anrede — bewusst wenige und ohne Fallback-Erfindung.
     * `:ansprechpartner` ist die Person, an die die Mail geht.
     *
     * @param array<string, mixed>|null $recipient
     * @return array<string, string>
     */
    private function placeholders(Customer $customer, ?array $recipient): array {
        return [
            ':firma' => (string) ($customer->company ?? $customer->name ?? ''),
            ':kunde' => (string) ($customer->name ?? ''),
            ':ansprechpartner' => $recipient !== null ? (string) ($recipient['name'] ?? '') : (string) ($customer->contact_name ?? ''),
        ];
    }

    /** @return list<int> */
    private static function customerIds(mixed $ids): array {
        return array_values(array_unique(array_filter(array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, is_array($ids) ? $ids : []))));
    }
}
