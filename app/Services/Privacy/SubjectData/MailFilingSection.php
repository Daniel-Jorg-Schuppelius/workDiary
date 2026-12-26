<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Communication\{MailFiling, MailFilingEvent};
use App\Models\Customer\Customer;
use App\Models\Mail\MailSenderRule;
use App\Models\Platform\User;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Automatische Mail-Ablage (Feature 215, Phase 206). Beschäftigte: Ablagen, die
 * an sie gingen, ihre Schritte im Protokoll und ihre Absender-Regeln. Kunde:
 * Ablagen bei ihm und die Absenderadressen, die ihm zugeordnet sind. Mailtexte
 * stehen in den Kommunikationsnotizen, nicht hier.
 */
class MailFilingSection extends AbstractSubjectSection {
    public function key(): string {
        return 'mail_filings';
    }

    public function title(): string {
        return (string) __('mail_filing.privacy.title');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        if ($subject instanceof User) {
            $organizationId = (int) $subject->organization_id;
            $userId = (int) $subject->id;

            return ['families' => [
                $this->filings(MailFiling::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->where('recipient_user_id', $userId)),
                $this->steps($organizationId, $userId),
                $this->rules(MailSenderRule::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->where('created_by', $userId)),
            ]];
        }
        if (! $subject instanceof Customer) {
            throw new InvalidArgumentException(self::class . ' erwartet Customer oder User, erhielt ' . $subject::class . '.');
        }
        $organizationId = (int) $subject->organization_id;

        return ['families' => [
            $this->filings(MailFiling::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->where('customer_id', $subject->id)),
            $this->rules(MailSenderRule::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->where('customer_id', $subject->id)),
        ]];
    }

    private function column(string $key): string {
        return (string) __('mail_filing.privacy.column.' . $key);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<MailFiling>  $query
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function filings($query): array {
        return $this->rowFamily(
            'mail_filings',
            (string) __('mail_filing.privacy.family.filings'),
            [
                'filed_at' => $this->column('filed_at'),
                'subject' => $this->column('subject'),
                'status' => $this->column('status'),
                'reason' => $this->column('reason'),
                'trust' => $this->column('trust'),
                'tone' => $this->column('tone'),
            ],
            $query->orderBy('filed_at')->orderBy('id')->get(),
            fn (MailFiling $filing): array => [
                $this->str($filing->filed_at),
                $this->str($filing->subject),
                $this->str($filing->status),
                $this->str($filing->reason),
                $this->str($filing->trust_level),
                $this->str($filing->tone_level),
            ],
            static fn (MailFiling $filing): mixed => $filing->filed_at,
        );
    }

    /** @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>} */
    private function steps(int $organizationId, int $userId): array {
        $events = MailFilingEvent::query()
            ->where('actor_user_id', $userId)
            ->whereIn('mail_filing_id', MailFiling::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->select('id'))
            ->orderBy('occurred_at')->orderBy('id')
            ->get();

        return $this->rowFamily(
            'mail_filing_events',
            (string) __('mail_filing.privacy.family.steps'),
            [
                'occurred_at' => $this->column('occurred_at'),
                'event' => $this->column('event'),
            ],
            $events,
            fn (MailFilingEvent $event): array => [$this->str($event->occurred_at), $event->label()],
            static fn (MailFilingEvent $event): mixed => $event->occurred_at,
        );
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<MailSenderRule>  $query
     * @return array{table: string, label: string, count: int, from: string|null, to: string|null, columns: array<string, string>, rows: list<list<string|null>>}
     */
    private function rules($query): array {
        return $this->rowFamily(
            'mail_sender_rules',
            (string) __('mail_filing.privacy.family.rules'),
            [
                'sender' => $this->column('sender'),
                'created_at' => $this->column('created_at'),
            ],
            $query->orderBy('created_at')->orderBy('id')->get(),
            fn (MailSenderRule $rule): array => [$this->str($rule->sender_email), $this->str($rule->created_at)],
            static fn (MailSenderRule $rule): mixed => $rule->created_at,
        );
    }
}
