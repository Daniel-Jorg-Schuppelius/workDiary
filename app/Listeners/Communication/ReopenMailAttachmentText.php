<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReopenMailAttachmentText.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Listeners\Communication;

use App\Events\Document\DocumentDeleted;
use App\Listeners\ModuleListener;
use App\Services\Communication\Mail\MailAttachmentTexts;

/** Fällt das DMS-Dokument eines Mail-Anhangs weg, trägt wieder die Datei an der Notiz den Text (MVP-2108). */
final class ReopenMailAttachmentText extends ModuleListener {
    public function __construct(private readonly MailAttachmentTexts $texts) {}

    protected function module(): string {
        return 'communication';
    }

    public function handle(DocumentDeleted $event): void {
        if ($this->shouldHandle($event->organizationId)) {
            $this->texts->documentRemoved($event->organizationId, $event->documentId);
        }
    }
}
