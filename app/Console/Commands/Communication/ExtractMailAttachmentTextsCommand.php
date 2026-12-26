<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExtractMailAttachmentTextsCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\Communication;

use App\Console\Commands\Search\Concerns\SelectsOrganization;
use App\Enums\Communication\CommunicationNoteType;
use App\Models\Attachments\{Attachment, AttachmentFileText, AttachmentText};
use App\Models\Communication\CommunicationNote;
use App\Services\Communication\Mail\MailAttachmentTexts;
use App\Support\MorphMap;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Volltext für Anhänge abgelegter Mails aus dem Bestand nachziehen (MVP-2081):
 * Dateien an E-Mail-Notizen und gelesene Mail-Dateien ohne Eintrag. Ein
 * Fehlschlag ist ein Eintrag; behebbare versucht erst `--retry-failed` neu.
 * `--limit` schneidet in Häppchen, denn bei `QUEUE_CONNECTION=sync` läuft
 * jede OCR sofort im Vordergrund.
 */
final class ExtractMailAttachmentTextsCommand extends Command {
    use SelectsOrganization;

    protected $signature = 'communication:extract-mail-attachment-texts
        {--organization= : Nur diese Organisation (ID)}
        {--limit=200 : Höchstens N Anhänge je Lauf (0 = alle)}
        {--retry-failed : Behebbare Fehlschläge erneut versuchen (fehlende Datei, gescheitertes oder abgebrochenes Lesen)}';

    protected $description = 'Zieht den Volltext für Anhänge abgelegter Mails nach (Anhangsuche).';

    public function handle(MailAttachmentTexts $texts): int {
        if (! config('search.indexing', true)) {
            $this->error('Die Indizierung ist abgeschaltet (search.indexing) — wie im DMS entsteht dann kein Dateitext.');

            return self::FAILURE;
        }
        $organizationId = $this->organizationOption();
        if ($organizationId === false) {
            return self::FAILURE;
        }
        $limit = max(0, (int) $this->option('limit'));
        $retryFailed = (bool) $this->option('retry-failed');

        $query = Attachment::query()->withoutGlobalScopes()
            ->whereNull('meta_type')
            ->when($organizationId !== null, fn (Builder $q) => $q->where('organization_id', $organizationId))
            ->where(function (Builder $q): void {
                $q->where(fn (Builder $note) => $note->where('attachable_type', MorphMap::alias(CommunicationNote::class))
                    ->whereIn('attachable_id', CommunicationNote::query()->withoutGlobalScopes()
                        ->whereNull('deleted_at')
                        ->where('type', CommunicationNoteType::Email->value)
                        ->select('id')))
                    // Mail-Dateien erst, wenn ihre Anhänge einzeln vorliegen.
                    ->orWhereIn('id', AttachmentText::query()->withoutGlobalScopes()
                        ->whereNotNull('extracted_at')
                        ->whereNull('failure_reason')
                        ->whereNotNull('parts_path')
                        ->select('attachment_id'));
            });

        $queued = 0;
        foreach ($query->lazyById(500) as $attachment) {
            /** @var Attachment $attachment */
            if (! $this->needsText($attachment, $retryFailed) || ($attachment->mailFormat() === null && ! $texts->coversNoteFile($attachment))) {
                continue;
            }
            if ($texts->queue($attachment) && ++$queued === $limit) {
                break;
            }
        }

        $this->info($queued === 0
            ? 'Kein Anhang einer abgelegten Mail ohne Volltext.'
            : sprintf('%d Anhang/Anhänge zur Textextraktion eingereiht (Warteschlange „media").', $queued));

        return self::SUCCESS;
    }

    /** Ohne Eintrag, mit `--retry-failed` auch nach behebbarem Fehlschlag (der Eintrag wird dann neu angelegt). */
    private function needsText(Attachment $attachment, bool $retryFailed): bool {
        $row = AttachmentFileText::query()->withoutGlobalScopes()->where('attachment_id', $attachment->id)->first();
        if ($row === null) {
            return true;
        }
        if (! $retryFailed || $row->failure_reason === null || ! $row->failure_reason->retryable()) {
            return false;
        }
        $row->delete();

        return true;
    }
}
