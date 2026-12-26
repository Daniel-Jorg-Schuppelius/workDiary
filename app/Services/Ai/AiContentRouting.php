<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiContentRouting.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\Ai\{AiContentFinding, AiMaskKind, AiSensitivity};
use App\Models\Platform\Organization;
use App\Services\Ai\Contracts\AiRequestInterface;
use App\Services\Ai\Dto\{AiCapability, AiContentRoute};
use App\Services\Ai\Support\{CustomerNameMasker, SensitiveDataMask};
use App\Settings\SettingsRegistry;

/**
 * Weiche nach Inhalt (Feature 025, MVP-2058): Vor dem Routing durchsucht
 * dieselbe Maskierung, die vor dem Anbieter läuft, die Anfrage. Findet sie
 * Kundennamen, IBANs, Steuer- oder Personenkennungen oder meldet der
 * Aufrufer ein Dokument eines Kunden, steigt die Stufe der Anfrage auf die
 * für diese Fundart eingestellte (`ai.content_routing`); jeder eingestellte
 * Fund verlangt zusätzlich eine Datenschutzfreigabe der Verbindung, auch wenn
 * die Organisation sie sonst nicht vorschreibt.
 *
 * Die Einstellung ist je Fundart eine Stufe oder leer (keine Anhebung). Fehlt
 * eine Fundart in der Organisationseinstellung, gilt die Vorgabe aus
 * `config/ai.php`.
 */
final class AiContentRouting {
    public const string SETTING = 'ai.content_routing';

    public function __construct(
        private readonly SettingsRegistry $settings,
        private readonly CustomerNameMasker $names,
    ) {}

    /**
     * Eingestellte Stufe je Fundart; null = Fund hebt nicht an.
     *
     * @return array<string, AiSensitivity|null>
     */
    public function levels(Organization $organization): array {
        $configured = $this->settings->effective(self::SETTING, $organization)->value;
        $configured = is_array($configured) ? $configured : [];
        $defaults = (array) config(self::SETTING, []);

        $levels = [];
        foreach (AiContentFinding::cases() as $finding) {
            $value = array_key_exists($finding->value, $configured) ? $configured[$finding->value] : ($defaults[$finding->value] ?? null);
            $levels[$finding->value] = is_string($value) ? AiSensitivity::tryFrom($value) : null;
        }

        return $levels;
    }

    /**
     * Stufe und Funde einer Anfrage.
     *
     * @param  list<AiContentFinding>  $declared  vom Aufrufer gemeldete Funde (Dokument eines Kunden)
     */
    public function route(Organization $organization, AiCapability $capability, AiRequestInterface $request, array $declared = []): AiContentRoute {
        $levels = $this->levels($organization);
        $sensitivity = $capability->sensitivity;
        $findings = [];

        foreach ($this->findings($organization, $request, $declared) as $finding) {
            $level = $levels[$finding->value] ?? null;
            if ($level === null) {
                continue;
            }
            $findings[] = $finding;
            if (self::rank($level) > self::rank($sensitivity)) {
                $sensitivity = $level;
            }
        }

        return new AiContentRoute($sensitivity, $capability->sensitivity, $findings);
    }

    /**
     * @param  list<AiContentFinding>  $declared
     * @return list<AiContentFinding> in der Reihenfolge der Fundarten
     */
    private function findings(Organization $organization, AiRequestInterface $request, array $declared): array {
        $texts = [];
        $request->mapTexts(static function (string $text) use (&$texts): string {
            $texts[] = $text;

            return $text;
        });

        $found = array_fill_keys(array_map(static fn (AiContentFinding $finding): string => $finding->value, $declared), true);

        $mask = new SensitiveDataMask();
        foreach ($texts as $text) {
            $mask->mask($text);
        }
        foreach (array_keys($mask->counts()) as $kind) {
            $maskKind = AiMaskKind::tryFrom((string) $kind);
            if ($maskKind !== null) {
                $found[AiContentFinding::fromMaskKind($maskKind)->value] = true;
            }
        }

        if ($texts !== [] && $this->names->contains($organization, implode("\n", $texts))) {
            $found[AiContentFinding::CustomerName->value] = true;
        }

        return array_values(array_filter(AiContentFinding::cases(), static fn (AiContentFinding $finding): bool => isset($found[$finding->value])));
    }

    private static function rank(AiSensitivity $sensitivity): int {
        return match ($sensitivity) {
            AiSensitivity::Low => 1,
            AiSensitivity::Medium => 2,
            AiSensitivity::High => 3,
        };
    }
}
