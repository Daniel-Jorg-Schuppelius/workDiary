<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalChangeReview.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\PortalChanges;

use App\Enums\Customer\{PortalChangeKind, PortalChangeRequestStatus};
use App\Enums\User\Permission;
use App\Mail\PortalBankChangeNoticeMail;
use App\Models\Approval\Approval;
use App\Models\Customer\{Customer, PortalChangeRequest};
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Approval\{ApprovalInbox, ApprovalService};
use App\Services\DocumentDesign\IssuerIdentity;
use App\Services\Mail\Trust\{SenderBankFingerprints, SenderContext};
use App\Services\Stammdaten\ContactPersons;
use App\Support\Database\DeadlockRetry;
use App\Support\{DocumentLocale, MorphMap, Tz};
use CommonToolkit\Helper\Data\{EmailHelper, PhoneNumberHelper};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Gate, Mail};
use InvalidArgumentException;
use RuntimeException;

/**
 * Interne Prüfung der Änderungsmeldungen (Feature 218, MVP-2071). Übernommen
 * wird erst mit der letzten Stufe der Freigabekette: eine Bankverbindung
 * braucht zwei verschiedene Personen mit `portal.changes.decide` — die
 * Sperre gegen dieselbe Person liegt im {@see ApprovalService}. Hat sich der
 * Stamm seit der Meldung geändert, bestätigt nur, wer das ausdrücklich bestätigt.
 */
final class PortalChangeReview {
    /** Zeitraum, in dem eine übernommene Kontaktänderung aus dem Portal eine Bankänderung verdächtig macht. */
    public const int RECENT_CONTACT_DAYS = 30;

    public function __construct(
        private readonly ApprovalService $approvals,
        private readonly ApprovalInbox $inbox,
        private readonly PortalChangeFields $fields,
        private readonly SenderBankFingerprints $fingerprints,
    ) {}

    /** Offene Stufe der geltenden Runde (die niedrigste), null ohne. */
    public function openStep(PortalChangeRequest $request): ?Approval {
        return Approval::query()->withoutGlobalScopes()
            ->where('organization_id', $request->organization_id)
            ->where('approvable_type', $request->getMorphClass())
            ->where('approvable_id', $request->id)
            ->currentRound()
            ->where(static fn ($query) => $query->whereNull('decision')->orWhere('decision', 'question'))
            ->orderBy('step')->orderBy('id')
            ->first();
    }

    /** Hat sich der Stamm seit der Meldung geändert? */
    public function drifted(PortalChangeRequest $request, ?Customer $customer = null): bool {
        $customer ??= Customer::query()->withoutGlobalScopes()->whereKey($request->customer_id)->first();
        if (! $customer instanceof Customer) {
            return false;
        }

        return $this->fields->differs($request->kind, $this->fields->current($customer, $request->kind), $request->previous_values);
    }

    /** Darf `$user` die offene Stufe jetzt entscheiden? Wer die erste Bestätigung gab, nie die zweite. */
    public function canDecide(PortalChangeRequest $request, User $user): bool {
        return Gate::forUser($user)->allows(Permission::PortalChangesDecide->value)
            && $request->status->isOpen()
            && (int) $request->confirmed_user_id !== (int) $user->id
            && $this->openStep($request) !== null;
    }

    /**
     * Entscheidet die offene Stufe; mit der letzten Freigabe geht die Meldung
     * in den Stamm. Rückfrage und Delegation lassen sie offen.
     *
     * @return 'approved_all'|'rejected'|'pending'
     *
     * @throws RuntimeException|InvalidArgumentException fachliche Ablehnung
     */
    public function decide(Approval $approval, User $actor, string $decision, ?string $reason, ?int $delegateUserId = null, bool $acknowledgeDrift = false): string {
        Gate::forUser($actor)->authorize(Permission::PortalChangesDecide->value);
        if ($decision === 'delegated') {
            $delegate = $delegateUserId !== null ? User::query()->whereKey($delegateUserId)->where('organization_id', $approval->organization_id)->first() : null;
            if (! $delegate instanceof User || Gate::forUser($delegate)->denies(Permission::PortalChangesDecide->value)) {
                throw new InvalidArgumentException((string) __('portal_changes.review.delegate_without_right'));
            }
        }
        if (! MorphMap::is($approval->approvable_type, PortalChangeRequest::class)) {
            throw new InvalidArgumentException((string) __('portal_changes.review.not_open'));
        }
        $source = PortalChangeRequest::query()->withoutGlobalScopes()
            ->whereKey($approval->approvable_id)
            ->where('organization_id', $approval->organization_id)
            ->firstOrFail();

        $bankNotice = null;
        $result = DB::transaction(function () use ($approval, $actor, $decision, $reason, $delegateUserId, $acknowledgeDrift, $source, &$bankNotice): string {
            // Sperrfolge Kunde → Meldung, wie beim Melden.
            $customer = Customer::query()->withoutGlobalScopes()->whereKey($source->customer_id)->lockForUpdate()->firstOrFail();
            $request = PortalChangeRequest::query()->withoutGlobalScopes()->whereKey($source->id)->lockForUpdate()->firstOrFail();
            if (! $request->status->canTransitionTo(PortalChangeRequestStatus::Adopted)) {
                throw new RuntimeException((string) __('portal_changes.review.not_open'));
            }
            $approval->refresh();
            if (! $this->inbox->isLowestOpenStep($approval)) {
                throw new RuntimeException((string) __('portal_changes.review.not_open'));
            }
            $drifted = $decision === 'approved' && $this->drifted($request, $customer);
            if ($drifted && ! $acknowledgeDrift) {
                throw new RuntimeException((string) __('portal_changes.review.drift_requires_ack'));
            }

            $blocked = $request->confirmed_user_id !== null ? (int) $request->confirmed_user_id : null;
            $result = $this->approvals->decide($approval, $actor, $decision, $reason, $blocked, $delegateUserId);
            $now = Carbon::now();

            if ($result === 'approved_all') {
                $bankNotice = $request->kind === PortalChangeKind::BankAccount ? $this->bankNoticeRecipients($customer) : null;
                $this->fields->apply($customer, $request->kind, $request->proposed_values);
                if ($request->kind === PortalChangeKind::BankAccount && $request->phone_verified_at !== null && $request->phone_verified_user_id !== null) {
                    $this->trustVerifiedIban($customer, $request);
                }
                $request->forceFill([
                    'status' => PortalChangeRequestStatus::Adopted,
                    'decided_user_id' => $actor->id,
                    'closed_at' => $now,
                    'is_drift_acknowledged' => $request->is_drift_acknowledged || $drifted,
                ])->save();
            } elseif ($result === 'rejected') {
                $request->forceFill([
                    'status' => PortalChangeRequestStatus::Rejected,
                    'decided_user_id' => $actor->id,
                    'decision_reason' => $reason !== null ? trim($reason) : null,
                    'closed_at' => $now,
                ])->save();
            } elseif ($decision === 'approved') {
                $request->forceFill([
                    'status' => PortalChangeRequestStatus::Confirmed,
                    'confirmed_user_id' => $actor->id,
                    'confirmed_at' => $now,
                    'is_drift_acknowledged' => $request->is_drift_acknowledged || $drifted,
                ])->save();
            }

            return $result;
        }, DeadlockRetry::ATTEMPTS);

        if ($result === 'approved_all' && $bankNotice !== null) {
            $this->sendBankNotice($source, $bankNotice);
        }

        return $result;
    }

    /**
     * Adressen für den Hinweis nach einer übernommenen Bankänderung (MVP-2097):
     * die Adresse im Stamm und, falls sie über eine Portalmeldung kam, die davor —
     * rückwärts, bis eine Adresse nicht aus dem Portal stammt. Ein Angreifer, der
     * erst die Mailadresse und Wochen später die Bank meldet, liest so nicht
     * allein mit.
     *
     * @return list<string>
     */
    private function bankNoticeRecipients(Customer $customer): array {
        $replaced = [];
        $adoptions = $this->contactAdoptions($customer->organization_id, $customer->id)
            ->where('kind', PortalChangeKind::Contact->value)
            ->orderBy('closed_at')->orderBy('id')
            ->get(['id', 'previous_values', 'proposed_values']);
        foreach ($adoptions as $adopted) {
            $new = EmailHelper::normalize((string) ($adopted->proposed_values['email'] ?? ''));
            $old = trim((string) ($adopted->previous_values['email'] ?? ''));
            if ($new !== '' && $new !== EmailHelper::normalize($old)) {
                $replaced[$new] = $old;
            }
        }

        $recipients = [];
        $seen = [];
        $address = trim((string) $customer->email);
        while ($address !== '' && ! isset($seen[$key = EmailHelper::normalize($address)])) {
            $seen[$key] = true;
            if (EmailHelper::isEmail($address)) {
                $recipients[] = $address;
            }
            $address = $replaced[$key] ?? '';
        }

        return $recipients;
    }

    /** @param list<string> $recipients */
    private function sendBankNotice(PortalChangeRequest $request, array $recipients): void {
        $customer = Customer::query()->withoutGlobalScopes()->whereKey($request->customer_id)->first();
        $organization = Organization::query()->whereKey($request->organization_id)->first();
        $issuer = IssuerIdentity::for($organization);
        $locale = DocumentLocale::for($customer, $organization);
        $adoptedOn = Tz::day(Carbon::now(), $organization)->format('d.m.Y');
        foreach ($recipients as $address) {
            Mail::to($address)->locale($locale)->queue(new PortalBankChangeNoticeMail(
                $issuer['name'],
                (string) $request->iban_last4,
                $adoptedOn,
                $issuer['contact_phone'],
                $issuer['contact_email'],
            ));
        }
        $request->audit('portal.changes.bank_notice_sent', ['recipients' => count($recipients)]);
    }

    /**
     * Vermerk „telefonisch geprüft“ an einer offenen Bankmeldung. Für den
     * Absenderabgleich zählt er erst mit der Übernahme: eine abgelehnte oder
     * zurückgezogene Meldung macht keine IBAN bekannt.
     */
    public function verifyByPhone(PortalChangeRequest $request, User $actor): void {
        Gate::forUser($actor)->authorize(Permission::PortalChangesDecide->value);

        DB::transaction(function () use ($request, $actor): void {
            $locked = PortalChangeRequest::query()->withoutGlobalScopes()->whereKey($request->id)
                ->where('organization_id', $request->organization_id)
                ->lockForUpdate()->firstOrFail();
            if ($locked->kind !== PortalChangeKind::BankAccount || ! $locked->status->isOpen()) {
                throw new RuntimeException((string) __('portal_changes.review.not_open'));
            }
            $locked->forceFill(['phone_verified_user_id' => $actor->id, 'phone_verified_at' => Carbon::now()])->save();
        }, DeadlockRetry::ATTEMPTS);
    }

    /**
     * Wurde kurz vor der Meldung (oder seitdem) eine Kontaktänderung desselben
     * Kunden aus dem Portal übernommen? Dann kann ein Angreifer seine Adresse
     * eingeschleust haben. Gerechnet ab der Meldung, damit Warten bis zur Prüfung
     * den Hinweis nicht verschwinden lässt.
     */
    public function recentContactAdoption(PortalChangeRequest $request): ?PortalChangeRequest {
        $since = Carbon::parse($request->created_at ?? Carbon::now())->subDays(self::RECENT_CONTACT_DAYS);

        return $this->contactAdoptions($request->organization_id, $request->customer_id)
            ->where('closed_at', '>=', $since)
            ->latest('closed_at')
            ->first();
    }

    /**
     * Rückrufnummern aus dem Stamm, nie aus der Meldung — und ohne Nummern, die
     * eine übernommene Portalmeldung in den Stamm gebracht hat: Wer das
     * Portalkonto übernommen hat, könnte sonst seine eigene Nummer vorbereiten.
     *
     * @return array{phones: list<array{label: string, number: string}>, withheld: int}
     */
    public function callbackPhones(Customer $customer): array {
        $fromPortal = [];
        foreach ($this->contactAdoptions($customer->organization_id, $customer->id)->get(['id', 'previous_values', 'proposed_values']) as $adopted) {
            $fromPortal += array_diff_key(self::phonesIn((array) $adopted->proposed_values), self::phonesIn((array) $adopted->previous_values));
        }

        $candidates = [];
        foreach (['phone', 'mobile'] as $field) {
            $candidates[] = [(string) __('validation.attributes.' . $field), trim((string) $customer->getAttribute($field))];
        }
        foreach (ContactPersons::normalizeAll($customer->contact_persons ?? []) as $person) {
            $candidates[] = [(string) ($person['name'] ?? __('validation.attributes.phone')), trim((string) ($person['phone'] ?? ''))];
        }

        $phones = [];
        $withheld = 0;
        foreach ($candidates as [$label, $number]) {
            if ($number === '') {
                continue;
            }
            if (isset($fromPortal[self::phoneKey($number)])) {
                $withheld++;

                continue;
            }
            $phones[] = ['label' => $label, 'number' => $number];
        }

        return ['phones' => $phones, 'withheld' => $withheld];
    }

    /** @return Builder<PortalChangeRequest> */
    private function contactAdoptions(int|string|null $organizationId, int|string|null $customerId): Builder {
        return PortalChangeRequest::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->whereIn('kind', [PortalChangeKind::Contact->value, PortalChangeKind::ContactPersons->value])
            ->where('status', PortalChangeRequestStatus::Adopted->value);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, true>
     */
    private static function phonesIn(array $values): array {
        $numbers = [$values['phone'] ?? null, $values['mobile'] ?? null];
        foreach ((array) ($values['contact_persons'] ?? []) as $person) {
            $numbers[] = is_array($person) ? ($person['phone'] ?? null) : null;
        }
        $keys = [];
        foreach ($numbers as $number) {
            $number = trim((string) $number);
            if ($number !== '') {
                $keys[self::phoneKey($number)] = true;
            }
        }

        return $keys;
    }

    private static function phoneKey(string $number): string {
        return PhoneNumberHelper::toE164($number) ?? PhoneNumberHelper::normalize($number);
    }

    /**
     * Die telefonisch geprüfte IBAN gilt im Absenderabgleich unter den Adressen
     * des Kunden als bekannt — außer unter Adressen, die auch ein Lieferant
     * führt, damit sie dort keinen Zahlungsweg freischaltet.
     */
    private function trustVerifiedIban(Customer $customer, PortalChangeRequest $request): void {
        $iban = (string) ($request->proposed_values['bank_iban'] ?? '');
        $fingerprint = SenderBankFingerprints::fingerprint($iban);
        $organization = Organization::query()->find($request->organization_id);
        $verifier = User::query()->withoutGlobalScopes()->whereKey($request->phone_verified_user_id)->where('organization_id', $request->organization_id)->first();
        if ($fingerprint === null || ! $organization instanceof Organization || ! $verifier instanceof User) {
            return;
        }
        foreach ($this->customerOnlyAddresses($customer) as $address) {
            $this->fingerprints->verify($organization, $address, $fingerprint, (string) PortalChangeFields::last4($iban), $verifier);
        }
    }

    /** @return list<string> */
    private function customerOnlyAddresses(Customer $customer): array {
        $addresses = [];
        foreach ($customer->knownEmailAddresses() as $email) {
            $normalized = EmailHelper::normalize($email);
            if (! EmailHelper::isEmail($normalized) || in_array($normalized, $addresses, true)) {
                continue;
            }
            if (SenderContext::partiesWithAddress(Supplier::class, (int) $customer->organization_id, $normalized) !== []) {
                continue;
            }
            $addresses[] = $normalized;
        }

        return $addresses;
    }
}
