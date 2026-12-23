<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructedText.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai\Dto;

/**
 * Ungespeichertes KI-Ergebnis (Antwortentwurf, Kurzfassung „Neu seit“) mit der
 * angewandten Anweisungsfassung (MVP-2076); ohne Fassung galt die eingebaute.
 */
final class AiInstructedText {
    public function __construct(
        public readonly string $text,
        public readonly ?int $instructionVersionId = null,
        public readonly ?string $instructionLabel = null,
    ) {}

    public static function of(string $text, AiInvocationResult $result, ?AiInstructionText $instruction): self {
        $applied = $instruction !== null && $result->instructionVersionId === $instruction->versionId;

        return new self($text, $applied ? $instruction->versionId : null, $applied ? $instruction->label : null);
    }
}
