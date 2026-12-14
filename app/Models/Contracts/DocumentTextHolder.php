<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentTextHolder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Contracts;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};

/**
 * Beleg mit Einleitung, Bedingungen und Schluss (Feature 186, MVP-2009). Die
 * Spalten tragen Platzhalter; ab der Ausstellung gilt der Wortlaut in
 * `text_snapshot`. Umgesetzt in {@see \App\Models\Concerns\HasDocumentTexts}.
 */
interface DocumentTextHolder {
    /** Belegart für die Bausteine; null = dieser Beleg trägt keine (Storno). */
    public function textDocument(): ?TextBlockDocument;

    public function documentLocale(): string;

    /** Text, wie er auf dem Beleg steht; null ohne Text. */
    public function documentText(TextBlockSlot $slot): ?string;

    /** Belegt die Anlage Standardbausteine vor? */
    public function takesTextDefaults(): bool;

    /**
     * Aufgelöste Texte zum Einfrieren; null, wenn der Beleg keine trägt.
     *
     * @return array<string, string>|null Position → Text
     */
    public function textSnapshot(): ?array;
}
