<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : 2027_05_25_300000_remove_orphaned_subject_visits.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Supplier\Supplier;
use App\Support\MorphMap;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Besuche gelöschter Aufträge, Kunden und Lieferanten (MVP-2104): bis jetzt
 * räumte nur das Löschen von Kunde und Lieferant ab, Aufträge blieben als
 * Waisen in `subject_visits`. Idempotent; ein Zurück gibt es nicht.
 */
return new class extends Migration {
    /** @var list<class-string<\Illuminate\Database\Eloquent\Model>> */
    private const array SUBJECTS = [Customer::class, Supplier::class, DiaryEntry::class];

    public function up(): void {
        if (! Schema::hasTable('subject_visits')) {
            return;
        }
        foreach (self::SUBJECTS as $class) {
            $table = (new $class)->getTable();
            DB::table('subject_visits')
                ->where('subject_type', MorphMap::alias($class))
                ->whereNotExists(static fn ($query) => $query->select(DB::raw(1))->from($table)->whereColumn($table . '.id', 'subject_visits.subject_id'))
                ->delete();
        }
    }

    public function down(): void {}
};
