<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReleaseInvoicesOnVerifiedBankDetails.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Listeners\Invoicing;

use App\Events\Mail\SenderBankDetailsVerified;
use App\Listeners\ModuleListener;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Platform\User;
use App\Services\Invoicing\Mail\IncomingInvoiceMailTrust;
use App\Support\MorphMap;

/**
 * Telefonisch geprüfte Bankverbindung am Mail-Fall (Feature 214, MVP-2099):
 * Rechnungen aus dieser Mail — übernommen aus dem Fall oder über die Message-ID —
 * verlieren die Sperre, wenn ihre IBAN die geprüfte ist und das Urteil ohne
 * Bankgründe nicht mehr rot wäre.
 */
final class ReleaseInvoicesOnVerifiedBankDetails extends ModuleListener {
    public function __construct(private readonly IncomingInvoiceMailTrust $trust) {}

    protected function module(): string {
        return 'invoicing';
    }

    public function handle(SenderBankDetailsVerified $event): void {
        if (! $this->shouldHandle($event->organizationId)) {
            return;
        }
        $actor = User::query()->withoutGlobalScopes()->find($event->actorUserId);
        if (! $actor instanceof User) {
            return;
        }

        $invoices = IncomingInvoiceMailTrust::invoicesOfMail($event->organizationId, $event->messageId)->keyBy('id');
        $item = IntegrationInboxItem::query()->withoutGlobalScopes()
            ->where('organization_id', $event->organizationId)
            ->find($event->inboxItemId);
        if ($item instanceof IntegrationInboxItem && $item->resolved_to_id !== null && MorphMap::is($item->resolved_to_type, IncomingEInvoice::class)) {
            $resolved = IncomingEInvoice::query()->withoutGlobalScopes()
                ->where('organization_id', $event->organizationId)
                ->find($item->resolved_to_id);
            if ($resolved instanceof IncomingEInvoice) {
                $invoices->put($resolved->id, $resolved);
            }
        }

        foreach ($invoices as $invoice) {
            $this->trust->releaseByVerifiedIban($invoice, $event->fingerprint, $actor, $event->inboxItemId);
        }
    }
}
