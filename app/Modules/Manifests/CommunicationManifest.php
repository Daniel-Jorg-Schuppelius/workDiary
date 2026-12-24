<?php
/*
 * Created on   : Wed Sep 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CommunicationManifest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Modules\Manifests;

use App\Enums\Modules\ModuleKind;
use App\Enums\User\PermissionGroup;
use App\Modules\Manifest;

/** Modul „Kommunikationsnotizen, Kommentare, externe Teilnehmer“ (MVP-861). Zuordnung von Tabellen, Ordnern und Routen — bei Änderungen `php artisan modules:check`. */
final class CommunicationManifest extends Manifest {
    public function code(): string {
        return 'communication';
    }

    public function kind(): ModuleKind {
        return ModuleKind::Core;
    }

    public function label(): string {
        return 'Kommunikationsnotizen, Kommentare, externe Teilnehmer';
    }

    /** @return list<string> */
    public function folders(): array {
        return [
            'Communication',
            'ExternalParticipant',
        ];
    }

    /** @return list<string> */
    public function tables(): array {
        return [
            'comments',
            'communication_note_participants',
            'communication_notes',
            'external_participant_events',
            'external_participants',
            // Phase 206: Mail-Ablage (Feature 215, MVP-2061)
            'mail_filing_events',
            'mail_filings',
        ];
    }

    /** @return list<PermissionGroup> */
    public function permissionGroups(): array {
        return [
            PermissionGroup::Communication,
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function listeners(): array {
        return [
            // Phase 206: Volltext für Mail-Anhänge (MVP-2081).
            \App\Events\Attachments\AttachmentStored::class => [
                \App\Listeners\Communication\ReadMailAttachmentText::class,
            ],
            \App\Events\Attachments\MailFileRead::class => [
                \App\Listeners\Communication\ReadMailAttachmentText::class,
            ],
            \App\Events\Document\MailAttachmentFiled::class => [
                \App\Listeners\Communication\SkipFiledMailAttachmentText::class,
            ],
            // Phase 209: B — gelöschtes DMS-Dokument, die Datei an der Notiz wird wieder gelesen (MVP-2108).
            \App\Events\Document\DocumentDeleted::class => [
                \App\Listeners\Communication\ReopenMailAttachmentText::class,
            ],
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function extensions(): array {
        return [
            \App\Services\Notification\DeadlineScans\DeadlineScan::class => [
                \App\Services\Communication\DeadlineScans\CommunicationFollowupScan::class,
            ],
            \App\Services\Search\Indexing\Sources\SearchSource::class => [
                \App\Services\Communication\Search\CommunicationNoteSource::class,
            ],
            // Private Wiedervorlagen (MVP-2087) erinnern nur die Verfasserin; beim Austritt gehen private Notizen mit.
            \App\Services\WorkQueue\Contracts\WorkItemSource::class => [
                \App\Services\Communication\WorkQueue\CommunicationFollowupWorkItemSource::class,
                // Phase 206: Mail-Ablage (Feature 215) — automatisch abgelegte Mails bei der zuständigen Person.
                \App\Services\Communication\WorkQueue\MailFilingWorkItemSource::class,
            ],
            // Phase 206: Mail-Ablage (Feature 215, MVP-2061) — sichere Treffer nach den Annotatoren ablegen.
            \App\Services\Mail\Contracts\MailIntakeFiler::class => [
                \App\Services\Communication\Mail\AutoFiling\MailAutoFiler::class,
            ],
            // Phase 209: B — Gesendet-Ordner (MVP-2109): verschickte Mails mit Auftragskennung als ausgehende Notiz.
            \App\Services\Mail\Contracts\SentMailFiler::class => [
                \App\Services\Communication\Mail\AutoFiling\SentMailAutoFiler::class,
            ],
            \App\Services\Org\Contracts\OffboardingStep::class => [
                \App\Services\Communication\Offboarding\PrivateNotesOffboardingStep::class,
            ],
            // Phase 206: Kundenhinweise (Feature 213, MVP-2055) — Mails und Notizen in „Neu seit letztem Öffnen“.
            \App\Services\Timeline\Contracts\SinceVisitSource::class => [
                \App\Services\Communication\SinceVisit\CommunicationNoteSinceVisitSource::class,
            ],
            // Phase 206: Fragen und Übergabe (MVP-2056) — offene Rückrufbitten der vertretenen Person.
            \App\Services\Delegation\Contracts\HandoverSection::class => [
                \App\Services\Communication\Handover\CallbackHandoverSection::class,
            ],
            // Phase 209: Rückrufbitten bei der Vertretung (MVP-2105); private und vertrauliche Notizen bleiben.
            \App\Services\Delegation\Contracts\DelegableWork::class => [
                \App\Services\Communication\WorkQueue\CommunicationFollowupWorkItemSource::class,
            ],
        ];
    }
}
