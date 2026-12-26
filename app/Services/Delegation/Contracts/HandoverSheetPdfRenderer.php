<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HandoverSheetPdfRenderer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Delegation\Contracts;

use App\Models\Delegation\WorkDelegation;
use App\Models\Platform\User;

/**
 * Übergabezettel als PDF (Feature 202, MVP-2056). Die Vertretung ist
 * Plattform, die PDF-Erzeugung Kern (Dokumentdesign) — gebunden im Manifest
 * des Dokumentdesigns, ohne es {@see NullHandoverSheetPdfRenderer}.
 */
interface HandoverSheetPdfRenderer {
    /** PDF-Bytes mit demselben Inhalt wie die Seite, nach den Rechten des Betrachters. */
    public function render(WorkDelegation $delegation, User $viewer): string;
}
