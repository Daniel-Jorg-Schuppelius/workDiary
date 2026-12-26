<?php
/*
 * Created on   : Thu Aug 20 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LexofficeWebhookController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Lexoffice\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Plugins\Lexoffice\Jobs\{SyncContactsJob, SyncVouchersJob};
use App\Plugins\Lexoffice\LexofficeConfig;
use App\Plugins\Lexoffice\Models\LexofficeWebhookDelivery;
use App\Plugins\Support\{PluginTenantGate, RecordsWebhookDeliveries, WebhookSignature};
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Http\{JsonResponse, Request};
use InvalidArgumentException;
use JsonException;
use Lexoffice\API\WebhookSignature as LexwareSignature;
use Lexoffice\Entities\EventSubscriptions\WebhookCallback;
use UnexpectedValueException;

/**
 * Sessionloser Lexoffice-Webhook-Endpunkt (Audit 2026-08, Welle 1.3).
 * Reihenfolge ist sicherheitsrelevant (Muster Todoist/Zammad):
 *  1. URL-Token je Organisation (Lexoffice erlaubt keine eigenen Header —
 *     das Secret steckt als Pfadsegment in der Callback-URL), Konstantzeit-
 *     Vergleich; 404 statt 401/403, keine Auskunft über Existenz/Zustand.
 *  2. RSA-Signatur des `X-Lxo-Signature`-Headers ist Pflicht. Geprüft wird
 *     gegen den Lexware-Schlüssel aus der SDK; `webhook_public_key` ersetzt
 *     ihn nur, wenn Lexware den Schlüssel wechselt, bevor die SDK nachzieht.
 *  3. Deduplizierung über den Inhalts-Hash, persistiert VOR der Verarbeitung.
 * Der Webhook ist nur IMPULS: er stößt die vorhandenen idempotenten
 * Pull-Syncs als unique Queue-Jobs an (Burst-Dedup über ShouldBeUnique) und
 * übernimmt NIE Daten aus dem Payload. Fällt er aus, holt der geplante
 * Sync lückenlos nach.
 */
class LexofficeWebhookController extends Controller {
    use RecordsWebhookDeliveries;

    public function __invoke(Request $request, int $organization, string $token): JsonResponse {
        $config = LexofficeConfig::resolve($organization);
        $secret = is_string($config['webhook_secret']) ? $config['webhook_secret'] : null;

        if (! $config['enabled'] || ! WebhookSignature::tokenValid($secret, $token)) {
            return response()->json(['status' => 'ignored'], 404);
        }

        $raw = (string) $request->getContent();

        if (! LexwareSignature::verify($raw, $request->headers->get(LexwareSignature::HEADER), $config['webhook_public_key'])) {
            return response()->json(['status' => 'invalid_signature'], 403);
        }
        // Gesperrter Mandant: nichts verarbeiten (Entscheidung 2026-10-05) — erst nach der Signaturprüfung, kein Rückschluss von außen.
        if (PluginTenantGate::blocks($organization)) {
            return PluginTenantGate::refusal();
        }

        try {
            $callback = WebhookCallback::fromJson($raw);
        } catch (JsonException|InvalidArgumentException|UnexpectedValueException) {
            $callback = null; // signiert, aber unlesbar: protokollieren, nichts anstoßen
        }
        $eventType = $callback?->getEventTypeName() ?? '';
        $resourceId = $callback?->getResourceId()?->getValue();

        $delivery = $this->recordDelivery(fn (): LexofficeWebhookDelivery => LexofficeWebhookDelivery::query()->create([
            'delivery_hash' => CryptoHelper::hash($raw),
            'event_type' => $eventType !== '' ? $eventType : null,
            'resource_id' => is_string($resourceId) && $resourceId !== '' ? $resourceId : null,
            'organization_id' => $organization,
            'received_at' => now(),
        ]));
        if ($delivery === null) {
            return response()->json(['status' => 'duplicate']);
        }

        // Impuls → vorhandene idempotente Syncs; unbekannte Events bleiben
        // protokolliert liegen (kein Fehler — Abo-Umfang kann drüben wachsen).
        if (str_starts_with($eventType, 'contact.')) {
            SyncContactsJob::dispatch($organization);
        } elseif (str_starts_with($eventType, 'voucher.') || str_starts_with($eventType, 'payment.')) {
            SyncVouchersJob::dispatch($organization);
        }

        $delivery->forceFill(['processed_at' => now()])->save();

        return response()->json(['status' => 'queued']);
    }
}
