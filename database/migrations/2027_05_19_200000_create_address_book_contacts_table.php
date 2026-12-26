<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_19_200000_create_address_book_contacts_table.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adressbuch (Feature 209, MVP-2086): persönliche Kontakte (`owner_user_id`
 * gesetzt, nur die Person) und das gemeinsame Adressbuch der Organisation
 * (`owner_user_id` leer, erst durch Freigabe). Anschriften liegen im
 * Satelliten `contact_addresses`.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('address_book_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            // Persönliche Kontakte gehen mit der Person; gemeinsame tragen keinen Eigentümer.
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->dateTime('shared_at')->nullable();
            $table->foreignId('shared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('contact_salutation', 16)->nullable();
            $table->string('contact_title', 64)->nullable();
            $table->string('contact_first_name', 128)->nullable();
            $table->string('contact_middle_names', 128)->nullable();
            $table->string('contact_last_name', 128)->nullable();
            $table->string('contact_name', 255)->nullable();
            $table->string('company', 160)->nullable();
            $table->string('job_title', 120)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 64)->nullable();
            $table->string('mobile', 64)->nullable();
            $table->text('note')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'owner_user_id'], 'abc_org_owner_idx');
            $table->index(['organization_id', 'email'], 'abc_org_email_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('address_book_contacts');
    }
};
