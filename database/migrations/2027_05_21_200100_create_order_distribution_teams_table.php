<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_21_200100_create_order_distribution_teams_table.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stapel „Zu vergeben“ (Phase 206, Feature 212, MVP-2052): welche Teams
 * Aufträge einer Eintragsart nehmen dürfen. Eine Eintragsart ohne Zeile
 * steht allen mit dem Recht offen.
 */
return new class extends Migration {
    public function up(): void {
        Schema::create('order_distribution_teams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('entry_type_id')->constrained('entry_types')->cascadeOnDelete();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['entry_type_id', 'team_id'], 'order_distribution_teams_type_team_unique');
            $table->index(['organization_id', 'team_id'], 'order_distribution_teams_org_team_idx');
        });
    }

    public function down(): void {
        Schema::dropIfExists('order_distribution_teams');
    }
};
