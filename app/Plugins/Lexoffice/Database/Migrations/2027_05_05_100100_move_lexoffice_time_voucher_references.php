<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_05_100100_move_lexoffice_time_voucher_references.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use CommonToolkit\Helper\Data\JsonHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MVP-1856 — Bestand der Lexoffice-Zeitbelege: je Referenz am Kunden ein
 * Belegdatensatz, die Referenz behält ihre ID (Soll-Befunde zeigen darauf) und
 * hängt danach am Datensatz. Ohne DDL, damit der Weg hin und zurück prüfbar bleibt.
 */
return new class extends Migration {
    private const string PLUGIN = 'lexoffice';

    private const string EXTERNAL_TYPE = 'voucher';

    private const string VOUCHER_ALIAS = 'lexoffice_time_vouchers';

    private const string CUSTOMER_ALIAS = 'customers';

    /** Alias und die Klassennamen von vor der Morph-Map. */
    private const array CUSTOMER_TYPES = [self::CUSTOMER_ALIAS, 'App\\Models\\Customer\\Customer', 'App\\Models\\Customer'];

    public function up(): void {
        DB::table('external_references')
            ->where('plugin_id', self::PLUGIN)
            ->where('external_type', self::EXTERNAL_TYPE)
            ->whereIn('referenceable_type', self::CUSTOMER_TYPES)
            ->orderBy('id')
            ->chunkById(200, function ($references): void {
                foreach ($references as $reference) {
                    $organizationId = DB::table('customers')->where('id', $reference->referenceable_id)->value('organization_id');
                    // Ohne Kunde kein Ziel: die verwaiste Referenz bleibt, wie sie ist.
                    if ($organizationId === null) {
                        continue;
                    }
                    $raw = (string) ($reference->payload ?? '');
                    $payload = JsonHelper::isValid($raw) ? JsonHelper::decode($raw) : null;
                    $payload = is_array($payload) ? $payload : [];
                    $number = trim((string) ($payload['voucherNumber'] ?? ''));
                    [$startsOn, $endsOn] = $this->period((string) ($payload['remark'] ?? ''));
                    $stamp = $reference->synced_at ?? $reference->created_at ?? now();

                    $voucherId = DB::table('lexoffice_time_vouchers')->insertGetId([
                        'organization_id' => $organizationId,
                        'customer_id' => $reference->referenceable_id,
                        'voucher_number' => $number !== '' ? mb_substr($number, 0, 64) : null,
                        'service_starts_on' => $startsOn,
                        'service_ends_on' => $endsOn,
                        'external_id' => mb_substr((string) $reference->external_id, 0, 64),
                        'completed_at' => $stamp,
                        'created_at' => $reference->created_at ?? $stamp,
                        'updated_at' => $stamp,
                    ]);

                    DB::table('external_references')->where('id', $reference->id)->update([
                        'referenceable_type' => self::VOUCHER_ALIAS,
                        'referenceable_id' => $voucherId,
                    ]);
                }
            });
    }

    public function down(): void {
        $references = DB::table('external_references')
            ->join('lexoffice_time_vouchers', 'lexoffice_time_vouchers.id', '=', 'external_references.referenceable_id')
            ->where('external_references.plugin_id', self::PLUGIN)
            ->where('external_references.external_type', self::EXTERNAL_TYPE)
            ->where('external_references.referenceable_type', self::VOUCHER_ALIAS)
            ->orderBy('external_references.id')
            ->get(['external_references.id', 'external_references.referenceable_id', 'lexoffice_time_vouchers.customer_id']);

        // Am Kunden trägt `extref_unique` nur eine Referenz: mit einem zweiten Beleg ist der alte Stand nicht darstellbar.
        if ($references->count() !== $references->unique('customer_id')->count()) {
            throw new RuntimeException('lexoffice_time_vouchers: ein Kunde hat mehrere Zeitbelege, die Referenzen passen nicht zurück an den Kunden.');
        }

        foreach ($references as $reference) {
            DB::table('external_references')->where('id', $reference->id)->update([
                'referenceable_type' => self::CUSTOMER_ALIAS,
                'referenceable_id' => $reference->customer_id,
            ]);
            DB::table('lexoffice_time_vouchers')->where('id', $reference->referenceable_id)->delete();
        }
    }

    /**
     * Leistungszeitraum aus dem Belegtext „Zeiterfassung TT.MM.JJJJ – TT.MM.JJJJ: …“.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function period(string $remark): array {
        if (preg_match('/^Zeiterfassung (\d{2})\.(\d{2})\.(\d{4}) – (\d{2})\.(\d{2})\.(\d{4})/u', $remark, $m) !== 1
            || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3]) || ! checkdate((int) $m[5], (int) $m[4], (int) $m[6])) {
            return [null, null];
        }

        return ["{$m[3]}-{$m[2]}-{$m[1]}", "{$m[6]}-{$m[5]}-{$m[4]}"];
    }
};
