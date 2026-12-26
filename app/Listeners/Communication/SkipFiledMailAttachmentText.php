<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SkipFiledMailAttachmentText.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Listeners\Communication;

use App\Events\Document\MailAttachmentFiled;
use App\Listeners\ModuleListener;
use App\Services\Communication\Mail\MailAttachmentTexts;

/** Liegt ein Mail-Anhang im DMS, trägt dort das Dokument den Text — kein zweiter Treffer an der Notiz (MVP-2081). */
final class SkipFiledMailAttachmentText extends ModuleListener {
    public function __construct(private readonly MailAttachmentTexts $texts) {}

    protected function module(): string {
        return 'communication';
    }

    public function handle(MailAttachmentFiled $event): void {
        if ($this->shouldHandle($event->organizationId)) {
            $this->texts->documentFiled($event->organizationId, $event->externalId, $event->originalName);
        }
    }
}
