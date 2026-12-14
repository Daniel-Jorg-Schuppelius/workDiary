<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_12_100100_add_document_texts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Einleitung, Schluss und Bedingungen an den Belegen (Feature 186, MVP-2009).
 * Die Textspalten tragen Platzhalter; `text_snapshot` hält den Wortlaut ab der
 * Ausstellung fest. Bedingungen (`terms`) hatte bisher nur das Angebot.
 */
return new class extends Migration {
    /** @var array<string, string> Tabelle → Spalte, hinter der die Texte stehen */
    private const array WITHOUT_TERMS = [
        'order_confirmations' => 'note',
        'delivery_notes' => 'note',
        'invoices' => 'notes',
    ];

    public function up(): void {
        Schema::table('quotes', function (Blueprint $table): void {
            $table->text('intro_text')->nullable()->after('terms');
            $table->text('closing_text')->nullable()->after('intro_text');
            $table->json('text_snapshot')->nullable()->after('closing_text');
        });
        foreach (self::WITHOUT_TERMS as $name => $after) {
            Schema::table($name, function (Blueprint $table) use ($after): void {
                $table->text('intro_text')->nullable()->after($after);
                $table->text('closing_text')->nullable()->after('intro_text');
                $table->text('terms')->nullable()->after('closing_text');
                $table->json('text_snapshot')->nullable()->after('terms');
            });
        }
    }

    public function down(): void {
        foreach (array_keys(self::WITHOUT_TERMS) as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn(['intro_text', 'closing_text', 'terms', 'text_snapshot']);
            });
        }
        Schema::table('quotes', function (Blueprint $table): void {
            $table->dropColumn(['intro_text', 'closing_text', 'text_snapshot']);
        });
    }
};
