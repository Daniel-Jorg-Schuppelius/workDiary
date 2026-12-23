<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Customer\Customer;
use App\Models\Mail\{MailTrustEvent, SenderBankFingerprint};
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Services\Stammdaten\ContactPersons;
use App\Support\Crypto\BlindIndex;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Echtheitsprüfung der Mails (Feature 214, Phase 206). Kunde und Lieferant:
 * die Bankverbindungen, die ihre Adressen in Mails genannt haben — nur die
 * letzten vier Stellen, mehr wird nicht gespeichert. Beschäftigte: ihre
 * Freigaben gesperrter Anhänge und Prüfvermerke, mit Absenderdomain.
 */
class MailTrustSection extends AbstractSubjectSection {
    public function key(): string {
        return 'mail_trust';
    }

    public function title(): string {
        return (string) __('mail_trust.privacy.title');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        if ($subject instanceof User) {
            return ['families' => [$this->events((int) $subject->organization_id, (int) $subject->id)]];
        }
        if (! $subject instanceof Customer && ! $subject instanceof Supplier) {
            throw new InvalidArgumentException(self::class . ' erwartet Customer, Supplier oder User, erhielt ' . $subject::class . '.');
        }

        return ['families' => [$this->fingerprints($subject)]];
    }

    private function column(string $key): string {
        return (string) __('mail_trust.privacy.column.' . $key);
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function fingerprints(Customer|Supplier $party): array {
        $addresses = $party instanceof Customer ? $party->knownEmailAddresses() : [(string) $party->email];
        if ($party instanceof Supplier) {
            foreach (ContactPersons::normalizeAll((array) ($party->contact_persons ?? [])) as $person) {
                $addresses[] = (string) ($person['email'] ?? '');
            }
        }
        $hashes = [];
        foreach ($addresses as $address) {
            array_push($hashes, ...BlindIndex::emailCandidates($address));
        }
        $rows = $hashes === [] ? collect() : SenderBankFingerprint::query()->withoutGlobalScopes()
            ->where('organization_id', (int) $party->organization_id)
            ->whereIn('sender_email_hash', array_values(array_unique($hashes)))
            ->orderBy('first_seen_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'sender_bank_fingerprints',
            (string) __('mail_trust.privacy.family.fingerprints'),
            [
                'sender' => $this->column('sender'),
                'iban_last4' => $this->column('iban_last4'),
                'first_seen_at' => $this->column('first_seen_at'),
                'is_change' => $this->column('is_change'),
                'verified_at' => $this->column('verified_at'),
            ],
            $rows,
            fn (SenderBankFingerprint $row): array => [
                $this->str($row->sender_email),
                $this->str($row->iban_last4),
                $this->str($row->first_seen_at),
                $this->str($row->is_change),
                $this->str($row->verified_at),
            ],
            static fn (SenderBankFingerprint $row): mixed => $row->first_seen_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function events(int $organizationId, int $userId): array {
        $events = MailTrustEvent::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('actor_user_id', $userId)
            ->orderBy('occurred_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'mail_trust_events',
            (string) __('mail_trust.privacy.family.events'),
            [
                'occurred_at' => $this->column('occurred_at'),
                'event' => $this->column('event'),
                'sender_domain' => $this->column('sender_domain'),
            ],
            $events,
            fn (MailTrustEvent $event): array => [
                $this->str($event->occurred_at),
                $event->label(),
                $this->str(((array) ($event->payload ?? []))['sender_domain'] ?? null),
            ],
            static fn (MailTrustEvent $event): mixed => $event->occurred_at,
        );
    }
}
