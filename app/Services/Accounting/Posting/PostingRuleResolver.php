<?php
/*
 * Created on   : Fri Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PostingRuleResolver.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting\Posting;

use App\Enums\Finance\{PostingAccountRole, PostingSourceKind};
use App\Models\Accounting\{AccountingAccount, AccountingPostingRule};
use App\Models\Finance\BankTransaction;
use App\Models\Platform\Organization;
use Carbon\CarbonImmutable;

/**
 * Löst „welches Konto für diese Rolle?" auf (Feature 125, MVP-673).
 *
 * Auswahl: gültige Regeln der Quelle und Rolle, deren Merkmale zum Kontext
 * passen; es gewinnt die höhere Priorität, bei Gleichstand die spezifischere
 * Regel. Findet sich keine, gibt es **kein** Ersatzkonto — der Aufrufer
 * erzeugt einen Blocker.
 */
class PostingRuleResolver {
    /** @param array<string, mixed> $context */
    public function resolve(
        Organization $organization,
        PostingSourceKind $kind,
        PostingAccountRole $role,
        array $context,
        CarbonImmutable $on,
    ): ?AccountingPostingRule {
        // Im Buchungs-Eingang fragt jeder Vorgang dieselben Regeln: je Art, Rolle und Tag einmal laden.
        $candidates = app(PostingInboxWindow::class)->remember(
            implode('|', ['rules', $organization->id, $kind->value, $role->value, $on->toDateString()]),
            static fn () => AccountingPostingRule::query()
                ->where('organization_id', $organization->id)
                ->where('source_kind', $kind->value)
                ->where('role', $role->value)
                ->validOn($on)
                ->with(['account', 'taxCode'])
                ->get(),
        )
            ->filter(fn (AccountingPostingRule $rule): bool => $rule->matches($context))
            ->filter(fn (AccountingPostingRule $rule): bool => $rule->account?->is_active === true);

        return $candidates
            ->sortByDesc(fn (AccountingPostingRule $rule): string => sprintf('%05d%05d', $rule->priority, $rule->specificity()))
            ->first();
    }

    /**
     * Sachkonto eines Bankumsatzes: das am Bankkonto hinterlegte, sonst das der
     * Regel „Bank“. Eine hinterlegte Nummer, die der Kontenplan nicht kennt, ist
     * ein Hindernis — ein stiller Rückfall buchte auf das falsche Konto.
     *
     * @return array{account: ?AccountingAccount, blocker: ?string}
     */
    public function bankLedger(Organization $organization, ?BankTransaction $transaction, CarbonImmutable $on): array {
        $bankAccount = $transaction?->statement?->bankAccount;
        $number = trim((string) $bankAccount?->datev_account_no);
        if ($number !== '') {
            $own = app(PostingInboxWindow::class)->remember(
                implode('|', ['bank-ledger', $organization->id, $number]),
                static fn (): ?AccountingAccount => AccountingAccount::query()
                    ->where('organization_id', $organization->id)
                    ->where('is_active', true)
                    ->where(static fn ($query) => $query->where('number', $number)->orWhere('datev_account', $number))
                    ->orderByRaw('CASE WHEN number = ? THEN 0 ELSE 1 END', [$number])
                    ->first(),
            );

            return $own instanceof AccountingAccount
                ? ['account' => $own, 'blocker' => null]
                : ['account' => null, 'blocker' => (string) __('accounting.inbox.blocker.bank_ledger_unknown', ['account' => $number, 'bank' => (string) $bankAccount?->label])];
        }

        $account = $this->resolve($organization, PostingSourceKind::Payment, PostingAccountRole::Bank, [], $on)?->account;

        return $account instanceof AccountingAccount
            ? ['account' => $account, 'blocker' => null]
            : ['account' => null, 'blocker' => (string) __('accounting.inbox.blocker.missing_rule', ['role' => PostingAccountRole::Bank->label(), 'criteria' => ''])];
    }

    /**
     * Alle Regeln einer Organisation für die Pflegeoberfläche.
     *
     * @return \Illuminate\Support\Collection<int, AccountingPostingRule>
     */
    public function all(Organization $organization): \Illuminate\Support\Collection {
        return AccountingPostingRule::query()
            ->where('organization_id', $organization->id)
            ->with(['account', 'taxCode'])
            ->orderBy('source_kind')
            ->orderBy('role')
            ->orderByDesc('priority')
            ->get();
    }
}
