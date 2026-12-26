<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiContentRoute.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai\Dto;

use App\Enums\Ai\{AiContentFinding, AiSensitivity};

/**
 * Ergebnis der Weiche nach Inhalt (MVP-2058) für eine Anfrage: Stufe nach
 * Fähigkeit und Fundstellen, die Funde und ob sie eine Datenschutzfreigabe
 * verlangen. Die Funde tragen nie Werte, nur ihre Art.
 */
final readonly class AiContentRoute {
    /** @param list<AiContentFinding> $findings Funde, für die eine Stufe eingestellt ist */
    public function __construct(
        public AiSensitivity $sensitivity,
        public AiSensitivity $capabilitySensitivity,
        public array $findings = [],
    ) {}

    /** Ein eingestellter Fund verlangt eine Verbindung mit Datenschutzfreigabe. */
    public function requiresApproval(): bool {
        return $this->findings !== [];
    }

    public function raised(): bool {
        return $this->sensitivity !== $this->capabilitySensitivity;
    }

    /** @return list<string> */
    public function findingValues(): array {
        return array_map(static fn (AiContentFinding $finding): string => $finding->value, $this->findings);
    }

    /** Lesbare Aufzählung der Funde für Meldungen. */
    public function findingLabels(): string {
        return implode(', ', array_map(static fn (AiContentFinding $finding): string => $finding->label(), $this->findings));
    }

    /** @return array{sensitivity: string, capability_sensitivity: string, findings: list<string>} Grund im Audit, ohne Werte */
    public function toAudit(): array {
        return [
            'sensitivity' => $this->sensitivity->value,
            'capability_sensitivity' => $this->capabilitySensitivity->value,
            'findings' => $this->findingValues(),
        ];
    }
}
