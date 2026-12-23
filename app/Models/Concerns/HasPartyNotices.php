<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HasPartyNotices.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Customer\PartyNotice;
use App\Models\Timeline\SubjectVisit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Hinweise an einer Partei (Feature 213). Die Morph-Bezüge haben keinen
 * Fremdschlüssel: Hinweise samt Bestätigungen und die Besuche gehen deshalb
 * hier mit der Partei; weiche Löschung behält sie.
 *
 * @mixin Model
 */
trait HasPartyNotices {
    public static function bootHasPartyNotices(): void {
        static::deleted(static function (Model $party): void {
            if (method_exists($party, 'isForceDeleting') && ! $party->isForceDeleting()) {
                return;
            }
            $alias = $party->getMorphClass();
            PartyNotice::query()->withoutGlobalScopes()
                ->where('party_type', $alias)->where('party_id', $party->getKey())->delete();
            SubjectVisit::query()->withoutGlobalScopes()
                ->where('subject_type', $alias)->where('subject_id', $party->getKey())->delete();
        });
    }

    /** @return MorphMany<PartyNotice, $this> */
    public function partyNotices(): MorphMany {
        return $this->morphMany(PartyNotice::class, 'party');
    }
}
