<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_21_410000_create_work_delegation_notes_table.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Übergabe bei Vertretung (Feature 202, MVP-2056): Übergabenotiz je Vorgang
 * am Übergabezettel und der Zeitpunkt, zu dem die zurückkehrende Person
 * „Während Sie weg waren“ gesehen hat. Bereits beendete Vertretungen gelten
 * als gesehen, sonst erschiene der Hinweis für alte Abwesenheiten.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('work_delegation_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('work_delegation_id')->constrained('work_delegations', indexName: 'wdn_delegation_fk')->cascadeOnDelete();
            $table->morphs('subject', 'wdn_subject_idx');
            $table->text('note');
            $table->foreignId('created_by')->constrained('users', indexName: 'wdn_created_by_fk')->cascadeOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users', indexName: 'wdn_updated_by_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['work_delegation_id', 'subject_type', 'subject_id'], 'wdn_subject_uq');
        });

        Schema::table('work_delegations', function (Blueprint $table): void {
            $table->timestamp('return_seen_at')->nullable()->after('ended_by');
        });

        DB::table('work_delegations')
            ->where(static fn ($q) => $q->whereNotNull('ended_at')->orWhere('valid_until', '<', now()->toDateString()))
            ->update(['return_seen_at' => now()]);
    }

    public function down(): void {
        Schema::table('work_delegations', function (Blueprint $table): void {
            $table->dropColumn('return_seen_at');
        });
        Schema::dropIfExists('work_delegation_notes');
    }
};
