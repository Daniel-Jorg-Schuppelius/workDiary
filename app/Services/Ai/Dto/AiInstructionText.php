<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionText.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai\Dto;

/**
 * Freigegebene Anweisung der Organisation im Aufruf (Feature 025, MVP-2076):
 * Fassung und Text. Sprachmodelle bekommen den Text nach den festen Regeln
 * der Fähigkeit; Übersetzungsdienste ohne Anweisungsfeld (DeepL, Azure,
 * LibreTranslate) lassen ihn weg, dann vermerkt das Ergebnis keine Fassung.
 */
final class AiInstructionText {
    public function __construct(
        public readonly int $versionId,
        public readonly string $text,
        public readonly string $label = '',
    ) {}

    public function withText(string $text): self {
        return new self($this->versionId, $text, $this->label);
    }

    /** @return array{version_id: int, text: string} Teil des Fingerabdrucks; das Etikett ändert die Antwort nicht. */
    public function toArray(): array {
        return ['version_id' => $this->versionId, 'text' => $this->text];
    }
}
