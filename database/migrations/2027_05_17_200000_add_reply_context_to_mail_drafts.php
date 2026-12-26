<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_17_200000_add_reply_context_to_mail_drafts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Mailclient (Feature 209, MVP-2040): Antwort und Weiterleitung halten ihren
 * Bezug am Entwurf fest — Thread-Kopfzeilen und das Zitat zum Zeitpunkt des
 * Entwurfs, damit beides den Abgleich der Ausgangsnachricht übersteht. Ein
 * Anhang aus der Ausgangsnachricht liegt beim Anbieter und hat keine eigene
 * Datei.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('mail_drafts', function (Blueprint $table): void {
            $table->string('in_reply_to')->nullable()->after('source_message_id');
            $table->json('reference_ids')->nullable()->after('in_reply_to');
            $table->longText('quoted_text')->nullable()->after('body_text');
        });

        Schema::table('mail_draft_attachments', function (Blueprint $table): void {
            $table->string('storage_path', 1024)->nullable()->change();
        });
    }

    public function down(): void {
        DB::table('mail_draft_attachments')->whereNull('storage_path')->delete();
        Schema::table('mail_draft_attachments', function (Blueprint $table): void {
            $table->string('storage_path', 1024)->nullable(false)->change();
        });

        Schema::table('mail_drafts', function (Blueprint $table): void {
            $table->dropColumn(['in_reply_to', 'reference_ids', 'quoted_text']);
        });
    }
};
