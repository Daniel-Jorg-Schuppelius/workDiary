<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PostingRuleReferences.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting\Posting;

use App\Models\Accounting\AccountingPostingRule;
use App\Models\Platform\Organization;

/** Buchungsregeln hinter den Vorschlägen einer Liste (MVP-1948): die Kennung `rule:<id>@v<fassung>` nennt nur die Datenbank. */
final class PostingRuleReferences {
    /**
     * @param iterable<PostingProposal|null> $proposals
     * @return array<string, AccountingPostingRule> Kennung → Regel mit Konto; Kennungen ohne Regel (`asset:<id>`) fehlen
     */
    public function forProposals(Organization $organization, iterable $proposals): array {
        $ids = [];
        foreach ($proposals as $proposal) {
            foreach ($proposal?->ruleTags() ?? [] as $tag) {
                if (preg_match('/^rule:(\d+)@/', $tag, $match) === 1) {
                    $ids[$tag] = (int) $match[1];
                }
            }
        }
        if ($ids === []) {
            return [];
        }

        $rules = AccountingPostingRule::query()
            ->where('organization_id', $organization->id)
            ->whereKey(array_values(array_unique($ids)))
            ->with('account')
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        return array_filter(array_map(static fn (int $id): ?AccountingPostingRule => $rules->get($id), $ids));
    }
}
