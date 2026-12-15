<?php
/*
 * Created on   : Tue Dec 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DunningBlockKind.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\Invoicing;

/**
 * Herkunft einer Mahnsperre (MVP-2031). Eine Sperre aus dem offenen Posten
 * (strittig, Ausbuchung) hebt der Posten selbst wieder auf, eine von Hand
 * gesetzte nie. Erkannt wurde das früher am übersetzten Grundtext — der
 * stimmt nicht mehr, sobald jemand in anderer Sprache den Storno bucht.
 */
enum DunningBlockKind: string {
    case Manual = 'manual';
    case Dispute = 'dispute';
    case WriteOff = 'write_off';

    /** Gesetzt vom offenen Posten, nicht von Hand. */
    public function fromOpenItem(): bool {
        return $this !== self::Manual;
    }
}
