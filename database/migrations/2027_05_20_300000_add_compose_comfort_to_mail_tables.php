<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_20_300000_add_compose_comfort_to_mail_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mailclient (Feature 209, MVP-2090): formatierter Text, Priorität und
 * Lesebestätigung am Entwurf; persönliche Mailvorlagen im Katalog
 * `text_blocks` (Eigentümer, leer = gemeinsam) mit eigenen Anhängen.
 */
return new class extends Migration {
    public function up(): void {
        Schema::table('mail_drafts', function (Blueprint $table): void {
            $table->longText('body_html')->nullable()->after('body_text');
            $table->string('priority', 8)->default('normal')->after('subject');
            $table->boolean('is_read_receipt_requested')->default(false)->after('priority');
        });

        Schema::table('text_blocks', function (Blueprint $table): void {
            $table->foreignId('owner_user_id')->nullable()->after('organization_id')->constrained('users')->cascadeOnDelete();
            $table->index(['organization_id', 'owner_user_id'], 'text_blocks_org_owner_idx');
        });

        Schema::create('mail_template_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('text_block_id')->constrained('text_blocks')->cascadeOnDelete();
            $table->string('filename');
            $table->string('mime', 128)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('storage_path', 1024);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void {
        Schema::dropIfExists('mail_template_attachments');

        Schema::table('text_blocks', function (Blueprint $table): void {
            $table->dropIndex('text_blocks_org_owner_idx');
            $table->dropConstrainedForeignId('owner_user_id');
        });

        Schema::table('mail_drafts', function (Blueprint $table): void {
            $table->dropColumn(['body_html', 'priority', 'is_read_receipt_requested']);
        });
    }
};
