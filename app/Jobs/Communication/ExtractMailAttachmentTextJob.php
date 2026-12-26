<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExtractMailAttachmentTextJob.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs\Communication;

use App\Models\Attachments\Attachment;
use App\Services\Communication\Mail\MailAttachmentTexts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Throwable;

/**
 * Volltext eines Anhangs aus einer abgelegten Mail (MVP-2081). Wie
 * {@see \App\Jobs\ExtractDocumentTextJob} in der Medien-Warteschlange mit
 * einem Versuch: OCR läuft minutenlang, und was an der Datei scheitert,
 * scheitert beim zweiten Mal genauso. Ein Abbruch endet als „abgebrochen“.
 */
class ExtractMailAttachmentTextJob implements ShouldQueue {
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 3600;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $attachmentId) {
        $this->onQueue('media');

        // retry_after gilt pro Verbindung (siehe TranscodeVideoJob).
        if (config('queue.default') !== 'sync') {
            $this->onConnection('media');
        }
    }

    public function handle(MailAttachmentTexts $texts): void {
        // Ohne Organisations-Scope: der Job läuft ohne Anmeldung, die ID kommt nur vom Anlegen.
        $attachment = Attachment::query()->withoutGlobalScopes()->find($this->attachmentId);
        if ($attachment !== null) {
            $texts->extract($attachment);
        }
    }

    public function failed(?Throwable $exception): void {
        app(MailAttachmentTexts::class)->markAborted($this->attachmentId);
    }
}
