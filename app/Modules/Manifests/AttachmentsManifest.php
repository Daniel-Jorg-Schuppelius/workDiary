<?php
/*
 * Created on   : Wed Sep 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AttachmentsManifest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Modules\Manifests;

use App\Enums\Modules\ModuleKind;
use App\Modules\Manifest;

/** Modul „Anhänge“ (MVP-861). Zuordnung von Tabellen, Ordnern und Routen — bei Änderungen `php artisan modules:check`. */
final class AttachmentsManifest extends Manifest {
    public function code(): string {
        return 'attachments';
    }

    public function kind(): ModuleKind {
        return ModuleKind::Platform;
    }

    public function label(): string {
        return 'Anhänge';
    }

    /** @return list<string> */
    public function folders(): array {
        return [
            'Attachments',
        ];
    }

    /** @return list<string> */
    public function tables(): array {
        return [
            'attachment_confirmations',
            // Phase 206: Volltext für Mail-Anhänge (MVP-2081).
            'attachment_file_texts',
            // Suchtext abgelegter Mail-Dateien (Feature 204).
            'attachment_texts',
            'attachments',
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function extensions(): array {
        return [
            \App\Services\Search\Contracts\SearchDomain::class => [
                \App\Services\Attachments\Search\AttachmentSearchDomain::class,
            ],
            // Erfundene abgelegte Mail am Hauptauftrag (Feature 204).
            \App\Services\Demo\Contracts\DemoBlock::class => [
                \App\Services\Attachments\Demo\MailFileDemoBlock::class,
            ],
        ];
    }
}
