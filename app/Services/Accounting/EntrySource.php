<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EntrySource.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Enums\Finance\{DirectBookingKind, PostingSourceKind};
use App\Enums\User\Permission;
use App\Models\Accounting\{AccountingEntry, FixedAsset};
use App\Models\Document\Document;
use App\Models\Finance\CashEntry;
use App\Models\Invoicing\{IncomingEInvoice, Invoice, OnlinePayment};
use App\Support\EntityType;
use Illuminate\Support\Facades\Gate;

/**
 * Lesbare Herkunft einer Buchung (MVP-1948): Art und Belegnummer, mit Verweis, wenn es eine Seite gibt und der Betrachter
 * sie öffnen darf. Die technische Kennung (`source_key`) bleibt nur Hinweis.
 */
final class EntrySource {
    /** @return array{label: string, url: string|null, key: string}|null null ohne Quelle (Handbuchung) */
    public function of(AccountingEntry $entry): ?array {
        $key = (string) $entry->source_key;
        if ($key === '') {
            return null;
        }

        return [
            'label' => trim($this->kind($entry, $key) . ' ' . $entry->document_reference),
            'url' => $this->url($entry),
            'key' => $key,
        ];
    }

    private function kind(AccountingEntry $entry, string $key): string {
        $direct = DirectBookingKind::of($entry);
        if ($direct instanceof DirectBookingKind) {
            return $direct->label();
        }
        $prefix = explode(':', $key, 2)[0];
        foreach (PostingSourceKind::cases() as $kind) {
            if ($kind->keyPrefix() === $prefix) {
                return $kind->label();
            }
        }

        return match ($prefix) {
            'reversal' => DirectBookingKind::Reversal->label(),
            'recurring' => (string) __('accounting.ledger.entry.source_recurring'),
            default => EntityType::label($entry->source_type) ?: (string) __('accounting.ledger.entry.source_other'),
        };
    }

    private function url(AccountingEntry $entry): ?string {
        if ($entry->reverses_entry_id !== null) {
            return $entry->reverses instanceof AccountingEntry ? route('finance.accounting.journal.show', $entry->reverses) : null;
        }
        $source = $entry->source;
        $invoice = $source instanceof OnlinePayment ? $source->invoice : $source;
        if ($invoice instanceof Invoice) {
            return Gate::allows('view', $invoice) ? route('invoices.show', $invoice) : null;
        }
        if ($source instanceof IncomingEInvoice) {
            $document = $source->document;

            return $document instanceof Document && Gate::allows('view', $document) ? route('finance.incoming-invoices.show', $document) : null;
        }
        if ($source instanceof CashEntry) {
            return Gate::allows(Permission::CashView->value) && $source->register !== null ? route('cash-registers.show', $source->register) : null;
        }
        if ($source instanceof FixedAsset) {
            return Gate::allows(Permission::AccountingLedgerView->value) ? route('finance.accounting.fixed-assets.show', $source) : null;
        }

        return null;
    }
}
