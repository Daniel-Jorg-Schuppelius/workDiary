<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_17_100000_add_reading_cache_to_mail_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mailclient (Feature 209, MVP-2039): Lesen.
 *
 * - `mail_message_bodies.size_bytes` trägt die Grenze des Zwischenspeichers je
 *   Konto, ohne die verschlüsselten Texte zu lesen; die beiden Merker sagen der
 *   Ansicht, ob der Text gekürzt bzw. das HTML wegen seiner Größe nicht abgelegt wurde.
 * - Anhänge sind je Nachricht über die Kennung des Anbieters eindeutig (Upsert beim Öffnen).
 * - Zusammengehörige Antworten werden auch über `In-Reply-To` und die
 *   Message-ID gefunden, nie über den Betreff.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('mail_message_bodies', function (Blueprint $table): void {
            $table->unsignedBigInteger('size_bytes')->default(0)->after('body_html');
            $table->boolean('is_text_truncated')->default(false)->after('size_bytes');
            $table->boolean('is_html_omitted')->default(false)->after('is_text_truncated');
        });

        Schema::table('mail_attachments', function (Blueprint $table): void {
            $table->unique(['mail_message_id', 'remote_id'], 'mail_attachments_message_remote_uq');
        });

        Schema::table('mail_messages', function (Blueprint $table): void {
            $table->index(['mail_account_id', 'internet_message_id'], 'mail_messages_account_msgid_idx');
            $table->index(['mail_account_id', 'in_reply_to'], 'mail_messages_account_reply_idx');
        });
    }

    public function down(): void {
        Schema::table('mail_messages', function (Blueprint $table): void {
            $table->dropIndex('mail_messages_account_reply_idx');
            $table->dropIndex('mail_messages_account_msgid_idx');
        });

        Schema::table('mail_attachments', function (Blueprint $table): void {
            $table->dropUnique('mail_attachments_message_remote_uq');
        });

        Schema::table('mail_message_bodies', function (Blueprint $table): void {
            $table->dropColumn(['size_bytes', 'is_text_truncated', 'is_html_omitted']);
        });
    }
};
