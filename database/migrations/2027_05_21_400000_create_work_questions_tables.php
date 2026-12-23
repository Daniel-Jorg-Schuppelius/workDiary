<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_21_400000_create_work_questions_tables.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Frage an eine Person und Tageskurzfassung (Feature 179, MVP-2057):
 * interne Fragen am Vorgang (Morph-Alias) mit Verlauf als Journal und die
 * versandten Tageskurzfassungen je Person und Ortstag (gegen doppelten Versand).
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('work_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->morphs('subject', 'work_questions_subject_idx');
            $table->foreignId('addressee_user_id')->constrained('users')->cascadeOnDelete();
            $table->text('question');
            $table->string('status', 16);
            $table->string('answer_kind', 16)->nullable();
            $table->text('answer')->nullable();
            $table->foreignId('answerer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('snoozed_until')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'addressee_user_id', 'status'], 'work_questions_addressee_idx');
            $table->index(['organization_id', 'created_by', 'status'], 'work_questions_asker_idx');
        });

        Schema::create('work_question_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_question_id')->constrained('work_questions', indexName: 'wqe_question_fk')->cascadeOnDelete();
            $table->string('event', 40);
            $table->foreignId('actor_user_id')->nullable()->constrained('users', indexName: 'wqe_actor_fk')->nullOnDelete();
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at')->useCurrent();

            $table->index(['work_question_id', 'occurred_at'], 'wqe_chrono_idx');
        });

        Schema::create('work_digest_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('digest_day');
            $table->unsignedInteger('item_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'digest_day'], 'work_digest_deliveries_day_uq');
        });
    }

    public function down(): void {
        Schema::dropIfExists('work_digest_deliveries');
        Schema::dropIfExists('work_question_events');
        Schema::dropIfExists('work_questions');
    }
};
