<?php
/*
 * Created on   : Wed Sep 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailManifest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Modules\Manifests;

use App\Enums\Modules\ModuleKind;
use App\Modules\Manifest;

/** Modul „Mail-Eingang und -Versand“ (MVP-861). Zuordnung von Tabellen, Ordnern und Routen — bei Änderungen `php artisan modules:check`. */
final class MailManifest extends Manifest {
    public function code(): string {
        return 'mail';
    }

    public function kind(): ModuleKind {
        return ModuleKind::Platform;
    }

    public function label(): string {
        return 'Mail-Eingang und -Versand';
    }

    /** @return list<string> */
    public function folders(): array {
        return [
            'Mail',
        ];
    }

    /** @return list<string> */
    public function tables(): array {
        return [
            // Phase 206: Echtheitsprüfung (Feature 214, MVP-2059/2060)
            'mail_trust_events',
            'sender_bank_fingerprints',
            // Phase 209: A — Urteil je Datei-Hash (Feature 214, MVP-2100).
            'mail_file_verdicts',
            // Phase 206: Mail-Ablage (Feature 215) — Absender → Kunde aus Korrekturen.
            'mail_sender_rules',
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function extensions(): array {
        return [
            // Phase 206: Echtheitsprüfung (Feature 214) — Urteil in den Snapshot des Inbox-Falls.
            \App\Services\Mail\Contracts\MailIntakeAnnotator::class => [
                \App\Services\Mail\Trust\MailTrustInspector::class,
                // Phase 206: KI im Mailweg (Feature 216, MVP-2065) — Ton-Ampel nach der Echtheit.
                \App\Services\Mail\Tone\MailToneAnnotator::class,
            ],
            // Phase 206: KI im Mailweg (Feature 216, MVP-2065) — gelbe Ampeln in die Tageskurzfassung.
            \App\Services\WorkQueue\Contracts\WorkDigestSection::class => [
                \App\Services\Mail\Tone\MailToneDigestSection::class,
            ],
        ];
    }
}
