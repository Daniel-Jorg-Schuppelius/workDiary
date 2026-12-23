<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HandoverSheetPdf.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\DocumentDesign\Handover;

use App\Enums\DocumentDesign\RenderDocumentKind;
use App\Models\Delegation\WorkDelegation;
use App\Models\Platform\User;
use App\Services\Delegation\Contracts\HandoverSheetPdfRenderer;
use App\Services\Delegation\Handover\HandoverSheet;
use App\Services\DocumentDesign\DocumentDesignRenderer;

/** Übergabezettel als PDF (Feature 202, MVP-2056) — derselbe Inhalt wie die Seite, nach den Rechten des Betrachters. */
final class HandoverSheetPdf implements HandoverSheetPdfRenderer {
    public const string VIEW = 'delegations.sheet.pdf';

    public function __construct(
        private readonly HandoverSheet $sheet,
        private readonly DocumentDesignRenderer $renderer,
    ) {}

    public function render(WorkDelegation $delegation, User $viewer): string {
        $scope = $this->sheet->scope($delegation, $viewer);

        return $this->renderer->renderPdf(RenderDocumentKind::Report, self::VIEW, [
            'delegation' => $delegation,
            'scope' => $scope,
            'sections' => $this->sheet->sections($scope),
            'notes' => $this->sheet->notes($delegation),
        ], $scope->organization);
    }
}
