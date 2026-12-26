<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HasSubjectVisits.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Timeline\SubjectVisit;
use Illuminate\Database\Eloquent\Model;

/**
 * Besuche für „Neu seit letztem Öffnen“ (Feature 213, MVP-2104) an Kunde,
 * Lieferant und Auftrag. Der Morph-Bezug hat keinen Fremdschlüssel: die
 * Besuche gehen hier mit dem Datensatz; weiche Löschung behält sie.
 * Massenlöschungen ohne Model-Events räumen selbst ab.
 *
 * @mixin Model
 */
trait HasSubjectVisits {
    public static function bootHasSubjectVisits(): void {
        static::deleted(static function (Model $subject): void {
            if (method_exists($subject, 'isForceDeleting') && ! $subject->isForceDeleting()) {
                return;
            }
            SubjectVisit::query()->withoutGlobalScopes()
                ->where('subject_type', $subject->getMorphClass())
                ->where('subject_id', $subject->getKey())
                ->delete();
        });
    }
}
