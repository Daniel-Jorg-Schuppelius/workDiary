<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReadMailAttachmentText.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Listeners\Communication;

use App\Events\Attachments\{AttachmentStored, MailFileRead};
use App\Listeners\ModuleListener;
use App\Models\Attachments\Attachment;
use App\Models\Communication\CommunicationNote;
use App\Services\Communication\Mail\MailAttachmentTexts;
use App\Support\MorphMap;

/**
 * Volltext für Mail-Anhänge anstoßen (MVP-2081): eine Datei an einer
 * E-Mail-Notiz gleich nach dem Ablegen, eine Mail-Datei erst, wenn ihre
 * Anhänge einzeln vorliegen.
 */
final class ReadMailAttachmentText extends ModuleListener {
    public function __construct(private readonly MailAttachmentTexts $texts) {}

    protected function module(): string {
        return 'communication';
    }

    public function handle(AttachmentStored|MailFileRead $event): void {
        if ($event instanceof AttachmentStored && ! MorphMap::is($event->attachableType, CommunicationNote::class)) {
            return;
        }
        if (! $this->shouldHandle($event->organizationId)) {
            return;
        }
        $attachment = Attachment::query()->withoutGlobalScopes()->find($event->attachmentId);
        if ($attachment === null || ($event instanceof AttachmentStored && ! $this->texts->coversNoteFile($attachment))) {
            return;
        }

        $this->texts->queue($attachment);
    }
}
