<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_18_100000_add_send_state_to_mail_dispatches.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mailclient (Feature 209, MVP-2041): Der Entwurf hält den Bearbeitungsstand
 * beim Öffnen der Antwort fest, gegen den vor dem Senden geprüft wird. Der
 * Versandauftrag führt die Ablage der Gesendet-Kopie getrennt von der
 * Zustellung (eigene Versuche, verschlüsselte Mail als Datei bis zur Ablage)
 * und hält fest, wie ein Klärfall erledigt wurde.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('mail_drafts', function (Blueprint $table): void {
            $table->string('handling_snapshot')->nullable()->after('reference_ids');
        });

        Schema::table('mail_dispatches', function (Blueprint $table): void {
            $table->string('sent_mime_path', 1024)->nullable()->after('sent_copy_status');
            $table->unsignedSmallInteger('sent_copy_attempts')->default(0)->after('sent_mime_path');
            $table->string('sent_copy_error', 64)->nullable()->after('sent_copy_attempts');
            $table->string('resolution', 16)->nullable()->after('error_note');
            $table->dateTime('resolved_at')->nullable()->after('resolution');
            $table->index(['user_id', 'status'], 'mail_dispatches_user_status_index');
        });
    }

    public function down(): void {
        Schema::table('mail_dispatches', function (Blueprint $table): void {
            $table->dropIndex('mail_dispatches_user_status_index');
            $table->dropColumn(['sent_mime_path', 'sent_copy_attempts', 'sent_copy_error', 'resolution', 'resolved_at']);
        });

        Schema::table('mail_drafts', function (Blueprint $table): void {
            $table->dropColumn('handling_snapshot');
        });
    }
};
