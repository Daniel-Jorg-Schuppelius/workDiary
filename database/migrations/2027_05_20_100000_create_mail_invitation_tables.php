<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_20_100000_create_mail_invitation_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Einladungspost (Feature 209, MVP-2085). `mail_message_invitations` hält den
 * Kalenderteil einer Mail verschlüsselt wie der Text-Zwischenspeicher und fällt
 * mit der Nachricht. `mail_invitation_links` merkt je Person, welche Einladung
 * (UID, Instanz) sie mit welchem Stand beantwortet hat und welcher Termin daraus
 * entstand — nur darüber darf eine spätere Mail desselben Organisators ihn ändern.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('mail_message_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('mail_message_id')->unique()->constrained('mail_messages')->cascadeOnDelete();
            // null = geprüft, keine Einladung
            $table->mediumText('calendar')->nullable();
            $table->string('method', 16)->nullable();
            $table->timestamp('checked_at');
            $table->timestamps();
        });

        Schema::create('mail_invitation_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('attendee_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
            $table->foreignId('mail_account_id')->nullable()->constrained('mail_accounts')->nullOnDelete();
            $table->char('uid_hash', 64);
            // '' = ganze Besprechung, sonst RECURRENCE-ID in UTC (Ymd\THis\Z bzw. Ymd)
            $table->string('recurrence_key', 20)->default('');
            $table->string('organizer_address', 254);
            $table->unsignedInteger('sequence')->default(0);
            $table->string('response', 16);
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('details')->nullable();
            $table->timestamps();

            $table->unique(['attendee_user_id', 'uid_hash', 'recurrence_key'], 'mail_invitation_links_unique');
        });
    }

    public function down(): void {
        Schema::dropIfExists('mail_invitation_links');
        Schema::dropIfExists('mail_message_invitations');
    }
};
