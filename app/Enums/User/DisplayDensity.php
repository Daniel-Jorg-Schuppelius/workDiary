<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DisplayDensity.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Enums\User;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;
use App\Models\Platform\User;

/**
 * Darstellungsdichte je Person (Feature 081, MVP-2080), gespeichert unter
 * `users.preferences.density`. „Normal“ rendert das Layout unverändert;
 * „kompakt“ setzt eine Klasse am `<body>`, über die CSS-Variablen Zeilenhöhe,
 * Polster und Abstände verkleinern.
 */
enum DisplayDensity: string implements HasLabel {
    use HasOptions;

    case Normal = 'normal';
    case Compact = 'compact';

    public const string PREFERENCE_KEY = 'density';

    public function label(): string {
        return (string) __('user.density.' . $this->value);
    }

    /** Klasse am `<body>`; „normal“ setzt keine, damit das Layout byte-gleich bleibt. */
    public function bodyClass(): ?string {
        return $this === self::Compact ? 'density-compact' : null;
    }

    public static function of(?User $user): self {
        $stored = $user?->getPreference(self::PREFERENCE_KEY);

        return is_string($stored) ? (self::tryFrom($stored) ?? self::Normal) : self::Normal;
    }
}
