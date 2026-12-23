<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientOffboardingStep.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Lifecycle;

use App\Enums\MailClient\MailAccountKind;
use App\Models\Invoicing\TextBlock;
use App\Models\MailClient\{MailAccount, MailAccountMember, MailDraft, MailInvitationLink, MailRule};
use App\Models\Platform\User;
use App\Services\MailClient\Compose\MailDraftService;
use App\Services\MailClient\Compose\Templates\MailTemplates;
use App\Services\MailClient\Team\{MailAccountMembers, MailMessageHandlings, MailTeamOffboarding};
use App\Services\Org\Contracts\OffboardingStep;
use Illuminate\Database\Eloquent\Builder;

/**
 * Austritt (Feature 209, MVP-2045). Blockiert nie; beim Vollzug:
 *
 * - persönliche Postfächer trennen (Abgleich, Versand und Anmeldung enden) und
 *   Zwischenspeicher, Entwürfe und Versandaufträge löschen — das Konto mit
 *   Journal bleibt;
 * - Entwürfe der Person an gemeinsamen Postfächern löschen, ihre wartenden
 *   Aufträge abbrechen, Zuständigkeiten und Anbieter-Anmeldungen lösen;
 * - Mitgliedschaften an gemeinsamen Postfächern beenden — außer dort, wo die
 *   Person als Einzige verwaltet. Dort bleibt ihr „Verwalten“ (ein
 *   deaktiviertes Konto öffnet nichts) und der Abruf pausiert, bis die
 *   Übergabe ({@see MailClientOffboardingHandover}) es an die Nachfolge gibt;
 * - Persönliches löschen: eigene Regeln und Schnellaktionen, persönliche
 *   Vorlagen samt Anhängen und die Zuordnungen beantworteter Einladungen.
 *
 * Der Austritts-Dialog übergibt erst nach dem Vollzug, wenn der Austritt
 * sofort gilt; ohne die bleibende Mitgliedschaft fände die Übergabe das
 * Postfach nicht mehr, und niemand könnte es je wieder verwalten. Deshalb
 * nicht {@see MailTeamOffboarding::release()}, sondern dessen Bausteine.
 * Idempotent.
 */
final class MailClientOffboardingStep implements OffboardingStep {
    public function __construct(
        private readonly MailAccountLifecycle $lifecycle,
        private readonly MailTeamOffboarding $team,
        private readonly MailAccountMembers $members,
        private readonly MailMessageHandlings $handlings,
        private readonly MailDraftService $drafts,
        private readonly MailTemplates $templates,
    ) {}

    public function blockers(User $member): array {
        return [];
    }

    public function onExit(User $member): void {
        $organizationId = (int) $member->organization_id;

        $personal = MailAccount::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('kind', MailAccountKind::Personal->value)
            ->where('owner_user_id', $member->id)
            ->get();
        foreach ($personal as $account) {
            $this->lifecycle->disconnect($account, null, MailAccountLifecycle::CAUSE_OFFBOARDING);
            $this->lifecycle->purgeDrafts($account);
            $this->lifecycle->purgeDispatches($account);
            $this->lifecycle->purgeCache($account);
        }

        $shared = static fn (Builder $q) => $q->withoutGlobalScopes()->where('kind', MailAccountKind::Shared->value);
        foreach (MailDraft::query()->withoutGlobalScopes()->where('author_user_id', $member->id)->whereHas('account', $shared)->get() as $draft) {
            $this->drafts->delete($draft);
        }
        $this->lifecycle->cancelQueued(null, (int) $member->id, MailAccountLifecycle::CANCEL_SENDER_REMOVED);

        $sole = $this->team->soleManagedAccounts($member)->keyBy('id');
        $memberships = MailAccountMember::query()->withoutGlobalScopes()
            ->where('user_id', $member->id)
            ->whereHas('account', $shared)
            ->get();
        foreach ($memberships as $membership) {
            $account = MailAccount::query()->withoutGlobalScopes()->find($membership->mail_account_id);
            if ($account instanceof MailAccount && ! $sole->has($account->id)) {
                $this->members->detach($account, $membership, false);
            }
        }
        $this->handlings->releaseAssignments($member);
        $grants = MailAccount::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('kind', MailAccountKind::Shared->value)
            ->where('oauth_user_id', $member->id)
            ->get();
        foreach ($grants as $account) {
            $this->members->revokeGrantOf($account, $member);
        }
        foreach ($sole as $account) {
            $this->lifecycle->pauseForOffboarding($account, $member);
        }

        MailRule::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->where('owner_user_id', $member->id)->delete();
        MailInvitationLink::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->where('attendee_user_id', $member->id)->delete();
        foreach (TextBlock::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->where('owner_user_id', $member->id)->get() as $template) {
            $this->templates->delete($template);
        }
    }
}
