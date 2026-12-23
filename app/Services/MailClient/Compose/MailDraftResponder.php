<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailDraftResponder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Compose;

use App\Enums\MailClient\MailDraftMode;
use App\Models\Communication\CommunicationNote;
use App\Models\Diary\DiaryEntry;
use App\Models\MailClient\{MailAccount, MailMessage, MailMessageBody};
use App\Models\Scopes\OrganizationScope;
use App\Services\Communication\Mail\MailToCommunicationNote;
use App\Services\Mail\OrderMailTag;
use App\Services\MailClient\Dto\MailAddress;
use App\Services\MailClient\Filing\MailFilingService;
use App\Support\{CarbonFmt, MorphMap};
use CommonToolkit\Helper\Data\{EmailHelper, StringHelper};

/**
 * Vorbelegung von Antworten und Weiterleitungen (Feature 209, MVP-2040). Sie
 * legt nur den Entwurf vor; der Versand (MVP-2041) setzt dieselben Regeln
 * erneut durch:
 *
 * - Antwort an Reply-To, sonst an den Absender; Allen antworten nimmt An
 *   und Cc dazu. Eine eigene gesendete Mail beantwortet man an ihre Empfänger.
 * - Adressen des eigenen Postfachs fallen heraus, Bcc wird nie übernommen.
 * - In-Reply-To und References nur bei Antworten; das Zitat bzw. der
 *   weitergeleitete Text wird beim Anlegen festgehalten.
 */
final class MailDraftResponder {
    public function __construct(private readonly MailToCommunicationNote $notes) {}

    /** Längstes Zitat in Zeichen; der Rest des Originals bleibt beim Anbieter. */
    public const int MAX_QUOTE_LENGTH = 100000;

    /** References wachsen mit jeder Antwort; behalten wird der jüngste Teil der Kette. */
    private const int MAX_REFERENCES = 20;

    /**
     * Spalten des Entwurfs aus der Ausgangsnachricht.
     *
     * @return array{to_addresses: list<array{address: string, name: string|null}>, cc_addresses: list<array{address: string, name: string|null}>, subject: string, quoted_text: string|null, in_reply_to: string|null, reference_ids: list<string>|null}
     */
    public function prefill(MailMessage $source, MailDraftMode $mode): array {
        $account = $source->account()->withoutGlobalScopes()->firstOrFail();
        [$to, $cc] = $this->recipients($source, $account, $mode);
        $reply = $mode !== MailDraftMode::Forward;

        return [
            'to_addresses' => MailAddressList::toStored($to),
            'cc_addresses' => MailAddressList::toStored($cc),
            'subject' => $this->orderTagged($source, $this->subject($source->subject, $mode), $reply),
            'quoted_text' => $this->quote($source, $mode),
            'in_reply_to' => $reply ? $this->messageId($source->internet_message_id) : null,
            'reference_ids' => $reply ? $this->references($source) : null,
        ];
    }

    /**
     * @return array{0: list<MailAddress>, 1: list<MailAddress>}
     */
    private function recipients(MailMessage $source, MailAccount $account, MailDraftMode $mode): array {
        if ($mode === MailDraftMode::Forward) {
            return [[], []];
        }

        $own = array_flip(array_filter([
            EmailHelper::normalize((string) $account->email_address),
            EmailHelper::normalize((string) $account->graph_mailbox_address),
        ]));
        $from = $source->from_address !== null ? [['address' => $source->from_address, 'name' => $source->from_name]] : [];
        $fromOwn = $source->from_address !== null && isset($own[EmailHelper::normalize($source->from_address)]);

        $primary = $fromOwn ? ($source->to_addresses ?? []) : (($source->reply_to_addresses ?? []) !== [] ? $source->reply_to_addresses : $from);
        $to = $this->usable([...$primary, ...($mode === MailDraftMode::ReplyAll && ! $fromOwn ? $source->to_addresses ?? [] : [])], $own);
        $cc = $mode === MailDraftMode::ReplyAll ? $this->usable($source->cc_addresses ?? [], $own + $this->keys($to)) : [];

        return [$to, $cc];
    }

    /**
     * Gültige, fremde Adressen ohne Dubletten; Namen ohne Zeilenumbrüche.
     *
     * @param  list<array{address?: string, name?: string|null}>  $entries
     * @param  array<string, int>  $exclude
     * @return list<MailAddress>
     */
    private function usable(array $entries, array $exclude): array {
        $result = [];
        foreach ($entries as $entry) {
            $address = EmailHelper::normalize((string) ($entry['address'] ?? ''));
            if ($address === '' || isset($exclude[$address]) || isset($result[$address]) || ! MailAddressList::isAcceptable($address)) {
                continue;
            }
            $name = StringHelper::trimToNull(StringHelper::normalizeWhitespace((string) ($entry['name'] ?? ''), true));
            $result[$address] = new MailAddress($address, $name);
        }

        return array_values($result);
    }

    /**
     * @param  list<MailAddress>  $addresses
     * @return array<string, int>
     */
    private function keys(array $addresses): array {
        return array_flip(array_map(static fn (MailAddress $a): string => $a->address, $addresses));
    }

    /** Vorhandenes AW:/Re:/WG:/Fwd: bleibt; Zeilenumbrüche aus fremden Betreffzeilen werden Leerzeichen. */
    private function subject(?string $subject, MailDraftMode $mode): string {
        $subject = StringHelper::normalizeWhitespace((string) $subject, true);
        $prefixed = $mode === MailDraftMode::Forward
            ? '/^(wg|fwd?|tr|i|rv)\s*:/iu'
            : '/^(aw|re|antw|sv|r|rif)\s*:/iu';
        if (preg_match($prefixed, $subject) === 1) {
            return $subject;
        }

        return trim((string) __('mailclient_compose.prefix.' . ($mode === MailDraftMode::Forward ? 'forward' : 'reply')) . $subject);
    }

    /**
     * Ist die Mail an genau einem Auftrag abgelegt, trägt die Antwort dessen
     * Kennung (Feature 215, MVP-2062); die Antwort des Kunden findet so zurück.
     */
    private function orderTagged(MailMessage $source, string $subject, bool $reply): string {
        if (! $reply) {
            return $subject;
        }
        $orderIds = $this->notes->notesForMail((int) $source->organization_id, MailFilingService::externalId($source))
            ->filter(static fn (CommunicationNote $note): bool => MorphMap::is($note->notable_type, DiaryEntry::class))
            ->map(static fn (CommunicationNote $note): int => (int) $note->notable_id)
            ->unique()
            ->values();
        if ($orderIds->count() !== 1) {
            return $subject;
        }
        $order = DiaryEntry::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $source->organization_id)
            ->find($orderIds->first());

        return $order instanceof DiaryEntry ? OrderMailTag::append($subject, $order) : $subject;
    }

    private function quote(MailMessage $source, MailDraftMode $mode): ?string {
        $body = MailMessageBody::query()->withoutGlobalScopes()->where('mail_message_id', $source->id)->first();
        $text = $body === null ? '' : trim((string) ($body->body_text ?? ''));
        if ($text === '' && $body !== null) {
            $text = StringHelper::htmlToText($body->body_html);
        }
        if ($text === '') {
            return null;
        }
        $text = StringHelper::truncate($text, self::MAX_QUOTE_LENGTH, '…');
        $sender = $source->from_name !== null ? $source->from_name . ' <' . $source->from_address . '>' : (string) $source->from_address;
        $date = $source->sent_at ?? $source->received_at;

        if ($mode !== MailDraftMode::Forward) {
            $lines = array_map(static fn (string $line): string => '> ' . $line, StringHelper::lines($text));

            return (string) __('mailclient_compose.quote.reply_header', ['date' => $date !== null ? CarbonFmt::fdatetime($date) : '—', 'sender' => $sender])
                . "\n" . implode("\n", $lines);
        }

        $header = array_filter([
            (string) __('mailclient_compose.quote.forward_header'),
            (string) __('mailclient_compose.quote.subject') . ': ' . StringHelper::normalizeWhitespace((string) $source->subject, true),
            $date !== null ? (string) __('mailclient_compose.quote.date') . ': ' . CarbonFmt::fdatetime($date) : null,
            (string) __('mailclient_compose.quote.from') . ': ' . $sender,
            ($source->to_addresses ?? []) !== [] ? (string) __('mailclient_compose.quote.to') . ': ' . MailAddressList::format($source->to_addresses) : null,
            ($source->cc_addresses ?? []) !== [] ? (string) __('mailclient_compose.quote.cc') . ': ' . MailAddressList::format($source->cc_addresses) : null,
        ]);

        return implode("\n", $header) . "\n\n" . $text;
    }

    /** @return list<string>|null */
    private function references(MailMessage $source): ?array {
        $ids = [];
        foreach ([...($source->reference_ids ?? []), $source->internet_message_id] as $id) {
            $id = $this->messageId(is_string($id) ? $id : null);
            if ($id !== null && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids === [] ? null : array_slice($ids, -self::MAX_REFERENCES);
    }

    /** Message-ID ohne spitze Klammern; Leerraum und Steuerzeichen machen sie unbrauchbar. */
    private function messageId(?string $id): ?string {
        $id = trim((string) $id, " \t<>");

        return $id === '' || preg_match('/[\s\x00-\x1F\x7F<>]/', $id) === 1 ? null : $id;
    }
}
