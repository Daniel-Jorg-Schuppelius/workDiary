<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailHandlingWorkItemSource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\WorkQueue;

use App\Enums\MailClient\{MailHandlingStatus, MailRight};
use App\Enums\WorkQueue\WorkItemCategory;
use App\Models\MailClient\{MailAccount, MailMessageHandling};
use App\Models\Platform\{Organization, User};
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\WorkQueue\Contracts\WorkItemSource;
use App\Services\WorkQueue\Dto\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Gate;

/**
 * Mir zugewiesene, offene Mails gemeinsamer Postfächer (Feature 209,
 * MVP-2043) — nur aus Postfächern, die die Person gerade lesen darf, und nur
 * solange die Mail im Cache noch vorhanden ist.
 *
 * Die Zeile nennt Postfach und zuweisende Person, nicht den Betreff: der
 * Arbeitsvorrat liegt im Cache, und Mailinhalt gehört in keinen Cache. Den
 * Betreff zeigt erst die verlinkte Nachricht nach der Rechteprüfung. Keine
 * Vertretung ({@see \App\Services\Delegation\Contracts\DelegableWork}): fremde
 * Postfächer öffnet nur die Mitgliedschaft.
 */
final class MailHandlingWorkItemSource implements WorkItemSource {
    public const string KEY = 'mailclient_assigned';

    private const string ROUTE = 'mailclient.index';

    public function __construct(private readonly FeatureFlagResolver $features) {}

    public function key(): string {
        return self::KEY;
    }

    public function label(): string {
        return (string) __('mailclient_team.work_queue.label');
    }

    public function category(): WorkItemCategory {
        return WorkItemCategory::Inbox;
    }

    public function available(User $viewer): bool {
        return $this->features->routeEnabled(self::ROUTE) && Gate::forUser($viewer)->allows('viewAny', MailAccount::class);
    }

    public function items(User $viewer, Organization $organization): iterable {
        $handlings = MailMessageHandling::query()->withoutGlobalScopes()
            ->where('mail_message_handlings.organization_id', $organization->id)
            ->where('mail_message_handlings.assigned_user_id', $viewer->id)
            ->where('mail_message_handlings.handling_status', MailHandlingStatus::Open->value)
            ->accessibleTo($viewer, MailRight::Read)
            ->whereExists(static fn (QueryBuilder $message) => $message->selectRaw('1')->from('mail_messages')
                ->whereColumn('mail_messages.mail_account_id', 'mail_message_handlings.mail_account_id')
                ->whereColumn('mail_messages.stable_key', 'mail_message_handlings.stable_key')
                ->whereNull('mail_messages.remote_deleted_at'))
            ->with(['account' => static fn ($q) => $q->withoutGlobalScopes()->select(['id', 'name']), 'assigner:id,name'])
            ->orderByDesc('mail_message_handlings.assigned_at')
            ->get();

        foreach ($handlings as $handling) {
            $assigner = $handling->assigner;
            yield new WorkItem(
                source: $this->key(),
                key: $handling->getMorphClass() . ':' . $handling->id,
                title: (string) __('mailclient_team.work_queue.item', ['account' => (string) $handling->account?->name]),
                url: route('mailclient.handlings.show', $handling),
                detail: $assigner !== null && (int) $assigner->id !== (int) $viewer->id ? (string) __('mailclient_team.work_queue.assigned_by', ['name' => $assigner->name]) : null,
                personal: true,
                movedAt: $handling->assigned_at !== null ? CarbonImmutable::instance($handling->assigned_at) : null,
            );
        }
    }
}
