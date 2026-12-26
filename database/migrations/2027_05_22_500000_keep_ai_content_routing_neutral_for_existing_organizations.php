<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_22_500000_keep_ai_content_routing_neutral_for_existing_organizations.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use CommonToolkit\Helper\Data\JsonHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Weiche nach Inhalt (MVP-2058): Jeder eingestellte Fund verlangt eine
 * Verbindung mit Datenschutzfreigabe. Organisationen, die ausdrücklich keine
 * Freigabe verlangen (Bestand, Migration 2027_04_18_500100), behalten ihr Verhalten:
 * Die Weiche steht für sie neutral, bis sie im Datenschutz-Dialog Stufen wählen.
 */
return new class extends Migration {
    private const array FINDINGS = ['customer_name', 'iban', 'vat_id', 'tax_number', 'tax_id', 'email', 'phone', 'customer_document'];

    public function up(): void {
        DB::table('organizations')
            ->orderBy('id')
            ->select(['id', 'settings'])
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $settings = $row->settings === null || $row->settings === '' ? [] : JsonHelper::decode((string) $row->settings, true);
                    if (! is_array($settings)) {
                        continue;
                    }
                    // Ohne gespeicherten Wert gilt die Freigabepflicht aus der Config (neue Organisationen).
                    if (data_get($settings, 'ai.privacy.require_approval') !== false
                        || (is_array($settings['ai'] ?? null) && array_key_exists('content_routing', $settings['ai']))) {
                        continue;
                    }
                    data_set($settings, 'ai.content_routing', array_fill_keys(self::FINDINGS, null));
                    DB::table('organizations')->where('id', $row->id)->update(['settings' => JsonHelper::encode($settings)]);
                }
            });
    }

    public function down(): void {}
};
