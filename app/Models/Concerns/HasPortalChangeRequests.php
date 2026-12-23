<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HasPortalChangeRequests.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Approval\Approval;
use App\Models\Customer\PortalChangeRequest;
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Änderungsmeldungen aus dem Portal (Feature 218). Die Meldungen gehen per
 * Fremdschlüssel mit dem Kunden; ihre Freigabeketten hängen nur über den
 * Morph-Bezug daran und werden deshalb hier mit abgeräumt.
 *
 * @mixin Model
 */
trait HasPortalChangeRequests {
    public static function bootHasPortalChangeRequests(): void {
        static::deleted(static function (Model $customer): void {
            Approval::query()->withoutGlobalScopes()
                ->where('organization_id', $customer->getAttribute('organization_id'))
                ->where('approvable_type', MorphMap::alias(PortalChangeRequest::class))
                ->whereNotIn('approvable_id', PortalChangeRequest::query()->withoutGlobalScopes()
                    ->where('organization_id', $customer->getAttribute('organization_id'))
                    ->select('id'))
                ->delete();
        });
    }

    /** @return HasMany<PortalChangeRequest, $this> */
    public function portalChangeRequests(): HasMany {
        return $this->hasMany(PortalChangeRequest::class);
    }
}
