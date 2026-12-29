<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExactCaseFileLoader.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Support\Translation;

use Illuminate\Translation\FileLoader;

/**
 * Lädt eine Sprachgruppe nur aus einer Datei, die genau so heißt.
 *
 * Deutsche Texte sind hier ihr eigener Schlüssel und stehen deshalb nicht in
 * `de.json`. Findet Laravel einen Schlüssel dort nicht, hält es ihn für den
 * Namen einer Gruppe: `__('Chat')` sucht `lang/de/Chat.php`. Unter Linux gibt
 * es die nicht, der Schlüssel bleibt der Text. Wo das Dateisystem Groß- und
 * Kleinschreibung nicht unterscheidet (Windows, macOS), trifft die Suche aber
 * `chat.php` — und statt des Wortes „Chat“ kommt die ganze Gruppe als Array
 * zurück. Jede Seite, die es ausgibt, scheitert dann.
 */
class ExactCaseFileLoader extends FileLoader {
    /** @var array<string, array<string, true>> Verzeichnis → Dateinamen, je Anfrage einmal gelesen */
    private array $listings = [];

    /**
     * @param  array<int, string>  $paths
     * @param  string  $locale
     * @param  string  $group
     * @return array<string, mixed>
     */
    protected function loadPaths(array $paths, $locale, $group) {
        return parent::loadPaths(
            array_values(array_filter($paths, fn (string $path): bool => $this->hasExactFile("{$path}/{$locale}/{$group}.php"))),
            $locale,
            $group,
        );
    }

    private function hasExactFile(string $file): bool {
        $directory = dirname($file);
        if (! isset($this->listings[$directory])) {
            // Das Dateisystem von Laravel nennt die Dateien, wie sie wirklich heißen.
            $this->listings[$directory] = array_fill_keys(array_map(basename(...), $this->files->glob($directory . '/*.php')), true);
        }

        return isset($this->listings[$directory][basename($file)]);
    }
}
