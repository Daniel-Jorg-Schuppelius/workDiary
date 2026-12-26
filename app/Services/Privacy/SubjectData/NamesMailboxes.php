<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NamesMailboxes.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\MailClient\MailAccount;

/**
 * Postfächer einer Organisation als „Bezeichnung (Adresse)“ für die Spalte
 * Postfach der Auskunft — auch getrennte Postfächer, solange sie gespeichert sind.
 *
 * @mixin AbstractSubjectSection
 */
trait NamesMailboxes {
    /** @var array<int, array<int, string>> Organisation → Postfach-ID → Bezeichnung */
    private array $mailboxLabels = [];

    protected function mailboxLabel(int $organizationId, ?int $accountId): ?string {
        if ($accountId === null) {
            return null;
        }
        if (! array_key_exists($organizationId, $this->mailboxLabels)) {
            $this->mailboxLabels[$organizationId] = MailAccount::query()->withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->get(['id', 'name', 'email_address'])
                ->mapWithKeys(static fn (MailAccount $account): array => [(int) $account->id => trim($account->name . ' (' . $account->email_address . ')')])
                ->all();
        }

        return $this->mailboxLabels[$organizationId][$accountId] ?? null;
    }
}
