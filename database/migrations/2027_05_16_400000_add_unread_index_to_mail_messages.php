<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_16_400000_add_unread_index_to_mail_messages.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mailclient (Feature 209, MVP-2038): Die Postfachseite zählt bei jedem Aufruf
 * die Ungelesenen je Ordner aller zugänglichen Konten. Der Index deckt die
 * Zählung vollständig ab, ohne die Nachrichtenzeilen zu lesen.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('mail_messages', function (Blueprint $table): void {
            $table->index(['mail_account_id', 'is_read', 'remote_deleted_at', 'mail_folder_id'], 'mail_messages_account_unread_idx');
        });
    }

    public function down(): void {
        Schema::table('mail_messages', function (Blueprint $table): void {
            $table->dropIndex('mail_messages_account_unread_idx');
        });
    }
};
