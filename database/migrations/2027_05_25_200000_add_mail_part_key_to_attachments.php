<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_25_200000_add_mail_part_key_to_attachments.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 209: Gleichnamige Mail-Anhänge (Feature 031, MVP-2108).
 *
 * Eine Datei an einer E-Mail-Notiz merkt sich den Anhang der Mail, aus dem
 * sie stammt — in der Form hinter `<Message-ID>#` im Verweis eines
 * DMS-Dokuments. So trifft die Ablage im DMS genau diese Datei, auch wenn
 * mehrere Anhänge gleich heißen.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('attachments', function (Blueprint $table): void {
            $table->string('mail_part_key', 64)->nullable()->after('meta_type');
        });
    }

    public function down(): void {
        Schema::table('attachments', function (Blueprint $table): void {
            $table->dropColumn('mail_part_key');
        });
    }
};
