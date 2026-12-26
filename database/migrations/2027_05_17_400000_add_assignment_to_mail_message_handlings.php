<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_17_400000_add_assignment_to_mail_message_handlings.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mailclient (Feature 209, MVP-2043): Wer hat wann zugewiesen und wer hat
 * zuletzt geantwortet. Die Prüfung vor dem Senden blendet damit eigene
 * Änderungen aus; die Benachrichtigung nennt die zuweisende Person.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('mail_message_handlings', function (Blueprint $table): void {
            $table->foreignId('assigner_user_id')->nullable()->after('assigned_user_id')->constrained('users')->nullOnDelete();
            $table->dateTime('assigned_at')->nullable()->after('assigner_user_id');
            $table->foreignId('last_reply_user_id')->nullable()->after('last_reply_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void {
        Schema::table('mail_message_handlings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assigner_user_id');
            $table->dropConstrainedForeignId('last_reply_user_id');
            $table->dropColumn('assigned_at');
        });
    }
};
