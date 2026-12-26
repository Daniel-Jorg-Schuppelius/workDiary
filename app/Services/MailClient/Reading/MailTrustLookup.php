<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustLookup.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Reading;

use App\Models\Communication\MailFiling;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\MailClient\MailMessage;
use App\Models\Platform\User;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\{MailIntakeService, ParsedMessage};
use Illuminate\Support\Facades\Gate;

/**
 * Echtheitsurteil zu einer Nachricht im Mailclient (Feature 214, MVP-2102):
 * Der Mailclient prüft nicht selbst, er zeigt das Urteil, das der Mail-Eingang
 * derselben Mail gegeben hat — aus dem Fall, seiner Ablage oder der
 * Eingangsrechnung. Ohne Eingangspostfach gibt es kein Urteil. Nur für die
 * Einzelansicht, nie je Listenzeile.
 */
final class MailTrustLookup {
    /**
     * Der Link führt nur dorthin, wo die Person den Fall bzw. Beleg sehen darf.
     *
     * @return array{verdict: MailTrustVerdict, url: ?string}|null
     */
    public function for(MailMessage $message, User $viewer): ?array {
        $bare = ParsedMessage::bareMessageId((string) $message->internet_message_id);
        if ($bare === null) {
            return null;
        }
        $ids = [$bare, '<' . $bare . '>'];

        $item = IntegrationInboxItem::query()->withoutGlobalScopes()
            ->where('organization_id', $message->organization_id)
            ->where('plugin_id', MailIntakeService::PLUGIN_ID)
            ->whereIn('dedupe_key', array_map(static fn (string $id): string => 'message:' . $id, $ids))
            ->orderBy('id')
            ->first();
        if ($item instanceof IntegrationInboxItem) {
            // Ohne gesperrte Anhänge: Ihre Freigabe gehört zum Fall, die Komponente zeigte sie ohne Fall als freigegeben.
            $snapshot = MailTrustVerdict::fromSnapshot($item->remote_snapshot);
            $verdict = $snapshot !== null ? new MailTrustVerdict($snapshot->level, $snapshot->reasons) : null;
            $filed = $verdict === null
                ? MailFiling::query()->withoutGlobalScopes()->where('integration_inbox_item_id', $item->id)->whereNotNull('trust_level')->first()
                : null;
            $verdict ??= $filed?->trust_level !== null ? new MailTrustVerdict($filed->trust_level) : null;
            if ($verdict !== null) {
                return [
                    'verdict' => $verdict,
                    'url' => $viewer->canManageBilling() ? route('admin.integration.inbox', ['plugin' => MailIntakeService::PLUGIN_ID, 'status' => $item->status->value]) : null,
                ];
            }
        }

        $invoice = IncomingEInvoice::query()->withoutGlobalScopes()
            ->where('organization_id', $message->organization_id)
            ->where('source', 'mail')
            ->whereIn('source_reference', $ids)
            ->whereNotNull('mail_trust_level')
            ->with('document')
            ->orderBy('id')
            ->first();
        if (! $invoice instanceof IncomingEInvoice || $invoice->mail_trust_level === null) {
            return null;
        }

        return [
            'verdict' => new MailTrustVerdict($invoice->mail_trust_level, array_values(array_filter((array) $invoice->mail_trust_reasons, 'is_string'))),
            'url' => $invoice->document !== null && Gate::forUser($viewer)->allows('view', $invoice->document) ? route('finance.incoming-invoices.show', $invoice->document) : null,
        ];
    }
}
