<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiContentFinding.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Ai;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

/**
 * Fundart der KI-Weiche nach Inhalt (Feature 025, MVP-2058): was die
 * Maskierung in einer Anfrage gefunden hat oder der Aufrufer meldet (Dokument
 * eines Kunden). Je Fundart stellt die Organisation unter `ai.content_routing`
 * die Stufe ein, auf die die Anfrage steigt.
 */
enum AiContentFinding: string implements HasLabel {
    use HasOptions;

    case CustomerName = 'customer_name';
    case Iban = 'iban';
    case VatId = 'vat_id';
    case TaxNumber = 'tax_number';
    case TaxId = 'tax_id';
    case Email = 'email';
    case Phone = 'phone';
    case CustomerDocument = 'customer_document';

    public function label(): string {
        return (string) __('enums.ai.content_finding.' . $this->value);
    }

    public static function fromMaskKind(AiMaskKind $kind): self {
        return self::from($kind->value);
    }
}
