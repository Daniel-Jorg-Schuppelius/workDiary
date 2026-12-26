<?php
/*
 * Created on   : Tue Aug 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerNameMasker.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai\Support;

use App\Models\Customer\Customer;
use App\Models\Platform\Organization;

/**
 * Datenschutz-Vorfilter aller KI-Prompts (Feature 084, Vollaudit 2026-07
 * M35; seit MVP-711 geteilt): maskiert Namen aus dem eigenen Kundenstamm im
 * Prompttext, BEVOR der Text einen (ggf. Cloud-)Provider erreicht. Namen
 * unter 4 Zeichen bleiben unberührt (False-Positive-Schutz); Obergrenze
 * 5000 Namen je Organisation.
 *
 * Werte, die ohne Stammdaten erkennbar sind (IBAN, USt-IdNr., Steuer-IDs,
 * E-Mail, Telefon), maskiert {@see SensitiveDataMask} je Verbindung im
 * {@see \App\Services\Ai\AiInvocationService} — umkehrbar, mit Rückersetzung
 * in der Antwort (MVP-1671).
 */
final class CustomerNameMasker {
    public const string PLACEHOLDER = '[Kunde]';

    public function mask(Organization $organization, string $text): string {
        if (trim($text) === '') {
            return $text;
        }

        foreach ($this->patterns($organization) as $pattern) {
            $text = preg_replace($pattern, self::PLACEHOLDER, $text) ?? $text;
        }

        return $text;
    }

    /**
     * Steht ein Name aus dem Kundenstamm im Text oder hat ein Dienst ihn schon
     * maskiert? Grundlage der Weiche nach Inhalt (MVP-2058).
     */
    public function contains(Organization $organization, string $text): bool {
        if (trim($text) === '') {
            return false;
        }
        if (str_contains($text, self::PLACEHOLDER)) {
            return true;
        }
        foreach ($this->patterns($organization) as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> Suchmuster je 200 Namen, längste zuerst */
    private function patterns(Organization $organization): array {
        $names = Customer::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->orderBy('id')
            ->limit(5000)
            ->pluck('name')
            ->map(static fn($n): string => trim((string) $n))
            ->filter(static fn(string $n): bool => mb_strlen($n) >= 4)
            ->sortByDesc(static fn(string $n): int => mb_strlen($n))
            ->values();

        $patterns = [];
        foreach ($names->chunk(200) as $chunk) {
            $patterns[] = '/(?:' . $chunk->map(static fn(string $n): string => preg_quote($n, '/'))->implode('|') . ')/iu';
        }

        return $patterns;
    }
}
