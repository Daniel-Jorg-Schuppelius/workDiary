<?php
/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IsolatesStoragePath.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Support\Facades\File;

/**
 * Eigenes storage/ je Test. In parallelen Läufen heißt die Organisation in jedem
 * Prozess 1 — wer prüft, dass ein Ordner darunter leer bleibt, sähe sonst die
 * Dateien eines anderen Prozesses. Laravel ruft setUp… und tearDown… selbst auf.
 */
trait IsolatesStoragePath {
    private ?string $isolatedStoragePath = null;

    protected function setUpIsolatesStoragePath(): void {
        $this->isolatedStoragePath = sys_get_temp_dir() . '/wd-storage-' . bin2hex(random_bytes(8));
        mkdir($this->isolatedStoragePath . '/app', 0775, true);
        $this->app->useStoragePath($this->isolatedStoragePath);
    }

    protected function tearDownIsolatesStoragePath(): void {
        if ($this->isolatedStoragePath !== null) {
            File::deleteDirectory($this->isolatedStoragePath);
            $this->isolatedStoragePath = null;
        }
    }
}
