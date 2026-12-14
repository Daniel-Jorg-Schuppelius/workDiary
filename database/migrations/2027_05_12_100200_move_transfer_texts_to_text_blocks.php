<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_12_100200_move_transfer_texts_to_text_blocks.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Die Vorlagentexte der Übergabe lagen als Organisationseinstellung neben dem
 * Bausteinkatalog (Feature 186, MVP-2012). Sie werden Bausteine der Belegart
 * „Übergabe“; die Einstellungen entfallen, damit es eine Quelle gibt.
 */
return new class extends Migration {
    /** @var array<string, array{key: string, name: string, slot: string}> Einstellung → Baustein */
    private const array BLOCKS = [
        'transfer_intro_text' => ['key' => 'uebergabe_einleitung', 'name' => 'Übergabe: Einleitung', 'slot' => 'intro'],
        'transfer_closing_text' => ['key' => 'uebergabe_schluss', 'name' => 'Übergabe: Schluss', 'slot' => 'closing'],
    ];

    /** @var array<string, string> alter Platzhalter → Platzhalter des Katalogs */
    private const array PLACEHOLDERS = [
        ':customer' => '{{customer_name}}',
        ':channel' => '{{channel}}',
        ':from' => '{{service_from}}',
        ':to' => '{{service_to}}',
    ];

    public function up(): void {
        foreach (DB::table('organizations')->whereNotNull('settings')->orderBy('id')->get(['id', 'settings', 'locale']) as $organization) {
            $settings = json_decode((string) $organization->settings, true);
            if (! is_array($settings) || ! is_array($settings['invoicing'] ?? null)) {
                continue;
            }
            $found = array_intersect_key($settings['invoicing'], self::BLOCKS);
            if ($found === []) {
                continue;
            }
            foreach ($found as $setting => $text) {
                $text = is_string($text) ? trim($text) : '';
                $block = self::BLOCKS[$setting];
                unset($settings['invoicing'][$setting]);
                if ($text === '' || DB::table('text_blocks')->where('organization_id', $organization->id)->where('key', $block['key'])->exists()) {
                    continue;
                }
                $locale = trim((string) $organization->locale) ?: 'de';
                DB::table('text_blocks')->insert([
                    'organization_id' => $organization->id,
                    'key' => $block['key'],
                    'name' => $block['name'],
                    'slot' => $block['slot'],
                    'document_kinds' => json_encode(['billing_transfer'], JSON_THROW_ON_ERROR),
                    'texts' => json_encode([$locale => strtr($text, self::PLACEHOLDERS)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'is_default' => true,
                    'is_active' => true,
                    'sort_order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::table('organizations')->where('id', $organization->id)->update(['settings' => json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void {
        foreach (self::BLOCKS as $setting => $block) {
            foreach (DB::table('text_blocks')->where('key', $block['key'])->get(['organization_id', 'texts']) as $row) {
                $texts = (array) json_decode((string) $row->texts, true);
                $settings = json_decode((string) DB::table('organizations')->where('id', $row->organization_id)->value('settings'), true);
                $settings = is_array($settings) ? $settings : [];
                $settings['invoicing'][$setting] = strtr((string) (reset($texts) ?: ''), array_flip(self::PLACEHOLDERS));
                DB::table('organizations')->where('id', $row->organization_id)->update(['settings' => json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            }
            DB::table('text_blocks')->where('key', $block['key'])->delete();
        }
    }
};
