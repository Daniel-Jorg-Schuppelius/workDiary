<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NullHandoverSheetPdfRenderer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Delegation\Contracts;

use App\Models\Delegation\WorkDelegation;
use App\Models\Platform\User;
use App\Modules\ModuleUnavailableException;

final class NullHandoverSheetPdfRenderer implements HandoverSheetPdfRenderer {
    public function render(WorkDelegation $delegation, User $viewer): string {
        throw ModuleUnavailableException::for('module.dokumentdesign');
    }
}
