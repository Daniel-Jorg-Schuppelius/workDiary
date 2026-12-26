<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkDigestMail.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Mail;

use App\Services\WorkQueue\Dto\WorkDigestBlock;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\{Content, Envelope};

/** Tageskurzfassung des Arbeitsvorrats (Feature 179, MVP-2057); Inhalt nach den Rechten der empfangenden Person. */
class WorkDigestMail extends Mailable {
    use Queueable;

    /**
     * @param  array{total: int, sources: list<array{label: string, count: int}>, urgent: list<array{title: string, source: string, due: ?string, url: ?string, on_behalf_of: ?string}>, blocks: list<WorkDigestBlock>}  $digest
     */
    public function __construct(
        public readonly string $recipientName,
        public readonly string $dayLabel,
        public readonly array $digest,
    ) {}

    public function envelope(): Envelope {
        return new Envelope(subject: __('work_digest.mail.subject', ['date' => $this->dayLabel, 'count' => $this->digest['total']]));
    }

    public function content(): Content {
        return new Content(markdown: 'mail.work-digest', with: [
            'recipientName' => $this->recipientName,
            'dayLabel' => $this->dayLabel,
            'digest' => $this->digest,
        ]);
    }
}
