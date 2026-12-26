<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailReading.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Reading;

use App\Models\MailClient\{MailAttachment, MailMessage, MailMessageBody};
use App\Services\MailClient\MailErrorText;
use Illuminate\Support\Collection;

/**
 * Eine geöffnete Nachricht ({@see MailReader::open()}): Text aus dem
 * Zwischenspeicher, Anhangsliste, zusammengehörige Nachrichten und, wenn der
 * Text nicht geladen werden konnte, der Grund als Code.
 */
final readonly class MailReading {
    /** Kein Abruf, weil das Postfach nicht aktiv ist (pausiert, getrennt, Anmeldung nötig). */
    public const string ACCOUNT_INACTIVE = 'account_inactive';

    /**
     * @param  Collection<int, MailAttachment>  $attachments
     * @param  Collection<int, MailMessage>  $thread  ohne die Nachricht selbst, älteste zuerst
     * @param  string|null  $failure  Fehlercode des Anbieters, `provider_unavailable` oder {@see ACCOUNT_INACTIVE}
     */
    public function __construct(
        public ?MailMessageBody $body,
        public Collection $attachments,
        public Collection $thread,
        public ?string $failure = null,
    ) {}

    public function hasHtml(): bool {
        return $this->body !== null && $this->body->body_html !== null;
    }

    public function failureText(): ?string {
        return $this->failure === null ? null : self::textFor($this->failure);
    }

    public static function textFor(string $code): string {
        return $code === self::ACCOUNT_INACTIVE
            ? (string) __('mailclient_reading.failure.account_inactive')
            : MailErrorText::forSync($code);
    }
}
