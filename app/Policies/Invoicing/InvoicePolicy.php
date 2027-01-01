<?php
/*
 * Created on   : Fri May 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvoicePolicy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Policies\Invoicing;

use App\Enums\Invoicing\InvoiceStatus;
use App\Enums\User\Permission;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\User;

class InvoicePolicy {
    public function viewAny(User $user): bool {
        return $this->holds($user, Permission::InvoiceViewAny);
    }

    public function view(User $user, Invoice $invoice): bool {
        return $this->holds($user, Permission::InvoiceView);
    }

    public function create(User $user): bool {
        return $user->canManageBilling();
    }

    /** Ein Storno-Entwurf (Altbestand) gehört zu einer schon stornierten Rechnung: nur ausstellen, nicht ändern oder löschen. */
    public function update(User $user, Invoice $invoice): bool {
        return $user->canManageBilling() && $invoice->status === InvoiceStatus::Draft && ! $invoice->isCancellationDraft();
    }

    /** Belegtexte (Feature 186): nur am Entwurf ohne eingefrorenen Stand, ein Storno trägt keine. */
    public function editTexts(User $user, Invoice $invoice): bool {
        return $this->update($user, $invoice) && $invoice->party_snapshot === null && $invoice->textDocument() !== null;
    }

    public function delete(User $user, Invoice $invoice): bool {
        return $this->holds($user, Permission::InvoiceDelete) && $invoice->status === InvoiceStatus::Draft && ! $invoice->isCancellationDraft();
    }

    public function issue(User $user, Invoice $invoice): bool {
        return $this->holds($user, Permission::InvoiceIssue) && $invoice->status === InvoiceStatus::Draft;
    }

    public function pay(User $user, Invoice $invoice): bool {
        return $this->holds($user, Permission::InvoicePay) && $invoice->status === InvoiceStatus::Issued
            && ! $invoice->settlesThroughLedger();
    }

    /**
     * Storno: für unbezahlte Rechnungen (draft/issued) und teilbezahlte, die
     * allein freiwerdende Vorauszahlungen decken (MVP-1544). Bezahlte
     * Rechnungen müssen über eine Korrekturrechnung
     * (siehe {@see createCreditNote}) storniert werden.
     */
    public function cancel(User $user, Invoice $invoice): bool {
        return $user->canManageBilling() && $invoice->canBeCancelled();
    }

    /**
     * Gutschrift (Korrekturrechnung): nur für bezahlte Original-Rechnungen,
     * und nur genau einmal pro Original (siehe Invoice::needsCreditNoteToCancel()).
     */
    public function createCreditNote(User $user, Invoice $invoice): bool {
        return $user->canManageBilling() && $invoice->needsCreditNoteToCancel();
    }

    /**
     * Mailversand: alle Rechnungen außer Drafts ohne Empfänger-Eingabe.
     * Drafts werden beim Versand automatisch auf "issued" gehoben.
     * Stornierte Rechnungen dürfen nochmal verschickt werden (z.B. zur Info).
     */
    public function send(User $user, Invoice $invoice): bool {
        return $user->canManageBilling();
    }

    /** Ohne Admin-Bypass: der Status (Entwurf, gestellt) gilt auch für Admins. */
    private function holds(User $user, Permission $permission): bool {
        return $user->isAdmin() || $user->can($permission->value);
    }
}
