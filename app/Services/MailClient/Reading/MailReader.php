<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailReader.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Reading;

use App\Enums\Attachments\UploadPurpose;
use App\Enums\MailClient\MailRight;
use App\Models\MailClient\{MailAccount, MailAttachment, MailMessage, MailMessageBody, MailMessageInvitation};
use App\Models\Platform\User;
use App\Services\Attachments\FileAttacher;
use App\Services\Attachments\Mail\Dto\MailFilePart;
use App\Services\Attachments\Mail\{MailFileReader, MailHtmlFrame};
use App\Services\MailClient\Contracts\MailProviderAdapter;
use App\Services\MailClient\Dto\{RemoteAttachment, RemoteMessageBody};
use App\Services\MailClient\Exceptions\{MailContentTooLargeException, MailMessageNotFoundException, MailProviderException, MailProviderUnavailableException};
use App\Services\MailClient\MailProviderRegistry;
use CommonToolkit\Helper\Data\StringHelper;
use CommonToolkit\Helper\FileSystem\File;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Lesen einer Nachricht im Mailclient (Feature 209, MVP-2039).
 *
 * Der Text kommt beim ersten Öffnen über `fetchBody()` vom Anbieter (ohne
 * Merker zu ändern) und liegt danach verschlüsselt in `mail_message_bodies`;
 * die Anhangsliste wird dabei je Anbieter-Kennung abgeglichen. Anhänge und
 * eingebettete Bilder lädt der Dienst nur auf Abruf und nur bis zur Grenze,
 * nichts davon wird abgelegt. Gibt es die Nachricht beim Anbieter nicht mehr,
 * wird sie im Zwischenspeicher als entfernt markiert wie beim Abgleich.
 *
 * Rechte prüft der Aufrufer ({@see \App\Services\MailClient\MailAccountAccess}),
 * vor jedem Abruf erneut. Nichts vom Inhalt geht in Log, Cache oder Journal.
 */
final class MailReader {
    /** Laufzeit der signierten Links auf Darstellung und Anhänge (wie bei abgelegten Mail-Dateien). */
    public const int LINK_MINUTES = 15;

    /** Text je Nachricht im Zwischenspeicher (Zeichen); das HTML begrenzt {@see MailHtmlFrame::MAX_HTML_BYTES}. */
    public const int MAX_TEXT_CHARS = MailFileReader::MAX_TEXT_CHARS;

    /** Anhänge je Nachricht in der Liste; die eingebetteten Bilder einer Darstellung begrenzt {@see MailHtmlFrame}. */
    public const int MAX_PARTS = 100;

    /** Größter Anhang, der auf Abruf geladen wird (wie `mail_files.max_attachment_kb`). */
    public const int MAX_ATTACHMENT_BYTES = 25 * 1024 * 1024;

    /** Zwischengespeicherte Texte je Konto; darüber fallen die zuerst geladenen weg und werden beim nächsten Öffnen neu geholt. */
    public const int MAX_CACHE_BYTES_PER_ACCOUNT = 256 * 1024 * 1024;

    /** Zusammengehörige Nachrichten auf der Seite. */
    public const int MAX_THREAD = 50;

    /** Räumen bis unter diesen Anteil der Grenze, damit nicht jedes Öffnen räumt. */
    private const float CACHE_TARGET_RATIO = 0.9;

    private const int EVICT_BATCH = 500;

    public function __construct(private readonly MailProviderRegistry $providers) {}

    /**
     * Öffnet eine Nachricht, deren Leserecht der Aufrufer geprüft hat. Ein
     * Fehler beim Anbieter bricht nicht ab, sondern steht in {@see MailReading::$failure}.
     */
    public function open(User $user, MailMessage $message): MailReading {
        $body = MailMessageBody::query()->withoutGlobalScopes()->where('mail_message_id', $message->getKey())->first();
        $failure = null;
        if ($body === null) {
            [$body, $failure] = $this->load($message);
        }

        return new MailReading(
            $body,
            MailAttachment::query()->withoutGlobalScopes()->where('mail_message_id', $message->getKey())->orderBy('id')->get(),
            $this->thread($user, $message),
            $failure,
        );
    }

    /**
     * Bereinigtes HTML für den abgeschotteten Rahmen; eingebettete Bilder
     * werden je Darstellung beim Anbieter nachgeladen. null = kein HTML im
     * Zwischenspeicher.
     */
    public function frame(MailMessage $message): ?string {
        $html = MailMessageBody::query()->withoutGlobalScopes()->where('mail_message_id', $message->getKey())->first()?->body_html;
        if ($html === null) {
            return null;
        }

        $account = $this->account($message);
        $adapter = $account !== null ? $this->adapterFor($account) : null;
        if ($account === null || $adapter === null) {
            // Ohne Abruf bleiben eingebettete Bilder leer, der Text erscheint trotzdem.
            return MailHtmlFrame::render($html, static fn (): ?array => null);
        }
        $inline = MailAttachment::query()->withoutGlobalScopes()
            ->where('mail_message_id', $message->getKey())
            ->whereNotNull('content_id')
            ->get();
        $stopped = false;

        return MailHtmlFrame::render($html, function (string $contentId, int $maxBytes) use ($account, $adapter, $message, $inline, &$stopped): ?array {
            $attachment = $inline->first(static fn (MailAttachment $a): bool => strtolower((string) $a->content_id) === $contentId);
            if ($stopped || $attachment === null || ($attachment->size_bytes !== null && $attachment->size_bytes > $maxBytes)) {
                return null;
            }
            try {
                $content = (string) $adapter->fetchAttachment($account, $message, $attachment, $maxBytes)->content;
            } catch (MailContentTooLargeException) {
                return null;
            } catch (MailProviderException) {
                // Nicht erreichbar oder abgelehnt: die übrigen Bilder würden genauso scheitern.
                $stopped = true;

                return null;
            }
            $mime = $content !== '' ? File::mimeTypeFromContent($content) : false;

            return $mime === false ? null : ['mime' => $mime, 'content' => $content];
        });
    }

    /**
     * Lädt einen Anhang auf Abruf: Name aus dem Zwischenspeicher, Typ am
     * Inhalt, ungeprüfte Typen nur als `.bin` ({@see MailFilePart::downloadName()}).
     * Findet der Anbieter den Anhang nicht, ist oft nur die Kennung veraltet
     * (IMAP-Abschnitt, verschobene Graph-Nachricht): der Text fällt aus dem
     * Zwischenspeicher, das nächste Öffnen lädt Text und Anhangsliste neu und
     * markiert eine wirklich entfernte Nachricht dort.
     *
     * Vorher {@see unavailableReason()} fragen; ist das Postfach inzwischen
     * nicht mehr abrufbar, kommt {@see MailProviderUnavailableException}.
     *
     * @throws MailProviderException
     */
    public function attachment(MailMessage $message, MailAttachment $attachment): MailFilePart {
        if ($attachment->size_bytes !== null && $attachment->size_bytes > self::MAX_ATTACHMENT_BYTES) {
            throw new MailContentTooLargeException('Anhang größer als die Grenze des Mailclients.');
        }
        $account = $this->account($message);
        $adapter = $account !== null ? $this->adapterFor($account) : null;
        if ($account === null || $adapter === null) {
            throw new MailProviderUnavailableException('Postfach nicht abrufbar.');
        }
        try {
            $remote = $adapter->fetchAttachment($account, $message, $attachment, self::MAX_ATTACHMENT_BYTES);
        } catch (MailMessageNotFoundException $e) {
            MailMessageBody::query()->withoutGlobalScopes()->where('mail_message_id', $message->getKey())->delete();

            throw $e;
        }
        $content = (string) $remote->content;
        if (strlen($content) > self::MAX_ATTACHMENT_BYTES) {
            throw new MailContentTooLargeException('Anhang größer als die Grenze des Mailclients.');
        }

        return MailFileReader::filePart((string) $attachment->filename, $content, (string) $attachment->mime, (bool) $attachment->is_inline, $attachment->content_id);
    }

    /** null = Abruf möglich; sonst der Code für {@see MailReading::textFor()}. */
    public function unavailableReason(MailAccount $account): ?string {
        if (! $account->status->allowsSync()) {
            return MailReading::ACCOUNT_INACTIVE;
        }

        return $this->providers->forAccount($account) === null ? 'provider_unavailable' : null;
    }

    /**
     * Angaben der Anhangsliste vor jedem Abruf. Typ ist die letzte Endung (ein
     * „rechnung.pdf.exe“ ist EXE); irreführend, wenn davor eine Endung der
     * Positivliste steht, die letzte aber nicht darauf. Ungeprüfte Endungen
     * gehen nur als `.bin` hinaus. Die Vorschau richtet sich hier nach der
     * Angabe des Anbieters, die Auslieferung prüft den Inhalt erneut.
     *
     * @return array{type: string, misleading: bool, unchecked: bool, previewable: bool, too_large: bool}
     */
    public static function describe(MailAttachment $attachment): array {
        $name = (string) $attachment->filename;
        $extension = strtolower(trim(File::extension($name)));
        $inner = strtolower(trim(File::extension(File::filename($name, false))));
        $allowed = UploadPurpose::Internal->extensions();
        $checked = $extension !== '' && in_array($extension, $allowed, true);
        $tooLarge = $attachment->size_bytes !== null && $attachment->size_bytes > self::MAX_ATTACHMENT_BYTES;

        return [
            'type' => $extension !== '' ? strtoupper($extension) : '',
            'misleading' => ! $checked && $inner !== '' && $inner !== $extension && in_array($inner, $allowed, true),
            'unchecked' => ! $checked,
            'previewable' => ! $tooLarge && $checked && in_array(strtolower((string) $attachment->mime), MailFilePart::PREVIEW_MIMES, true),
            'too_large' => $tooLarge,
        ];
    }

    /** Wie der Abgleich: die Zeile bleibt, bis ein Neuabgleich sie wieder findet oder die Aufbewahrung sie entfernt. */
    public function markGone(MailMessage $message): void {
        MailMessage::query()->withoutGlobalScopes()
            ->whereKey($message->getKey())
            ->whereNull('remote_deleted_at')
            ->update(['remote_deleted_at' => now()]);
        $message->remote_deleted_at ??= now();
    }

    /** @return array{0: MailMessageBody|null, 1: string|null} */
    private function load(MailMessage $message): array {
        $account = $this->account($message);
        if ($account === null) {
            return [null, MailReading::ACCOUNT_INACTIVE];
        }
        $adapter = $this->adapterFor($account);
        if ($adapter === null) {
            return [null, $this->unavailableReason($account) ?? 'provider_unavailable'];
        }

        try {
            $remote = $adapter->fetchBody($account, $message);
        } catch (MailMessageNotFoundException $e) {
            $this->markGone($message);

            return [null, $e->errorCode()];
        } catch (MailProviderException $e) {
            return [null, $e->errorCode()];
        }

        return [$this->store($message, $remote), null];
    }

    /**
     * Legt Text und Anhangsliste in einer Transaktion ab, die Nachricht
     * gesperrt. Hat ein paralleles Öffnen schon abgelegt, gilt dessen Stand.
     */
    private function store(MailMessage $message, RemoteMessageBody $remote): ?MailMessageBody {
        [$text, , $truncated] = MailFileReader::bodyText((string) $remote->text, $remote->html);
        $html = $remote->html !== null && trim($remote->html) !== '' ? mb_scrub($remote->html, 'UTF-8') : null;
        $omitted = $html !== null && ! MailHtmlFrame::fits($html);
        if ($omitted) {
            $html = null;
        }
        $text = $text !== '' ? $text : null;

        $body = DB::transaction(function () use ($message, $remote, $text, $html, $truncated, $omitted): ?MailMessageBody {
            $locked = MailMessage::query()->withoutGlobalScopes()->whereKey($message->getKey())->lockForUpdate()->first();
            if ($locked === null) {
                return null;
            }
            $existing = MailMessageBody::query()->withoutGlobalScopes()->where('mail_message_id', $locked->getKey())->first();
            if ($existing !== null) {
                return $existing;
            }
            $this->syncAttachments($locked, $remote->attachments);

            return MailMessageBody::query()->withoutGlobalScopes()->create([
                'organization_id' => $locked->organization_id,
                'mail_message_id' => $locked->getKey(),
                'body_text' => $text,
                'body_html' => $html,
                'size_bytes' => strlen((string) $text) + strlen((string) $html),
                'is_text_truncated' => $truncated,
                'is_html_omitted' => $omitted,
                'fetched_at' => now(),
            ]);
        });

        if ($body !== null && $body->wasRecentlyCreated) {
            $this->enforceBudget((int) $message->mail_account_id, (int) $body->getKey());
        }

        return $body;
    }

    /**
     * Anhangsliste je Anbieter-Kennung: vorhandene Zeilen behalten ihre
     * Kennung in workDiary (Entwürfe und Übernahmen verweisen darauf), neue
     * kommen hinzu, nicht mehr gemeldete fallen weg. Ohne Kennung lässt sich
     * ein Anhang nie abrufen und wird nicht aufgenommen.
     *
     * @param  list<RemoteAttachment>  $remote
     */
    private function syncAttachments(MailMessage $message, array $remote): void {
        $existing = MailAttachment::query()->withoutGlobalScopes()
            ->where('mail_message_id', $message->getKey())
            ->get()
            ->keyBy(static fn (MailAttachment $a): string => (string) $a->remote_id);
        $seen = [];
        foreach ($remote as $part) {
            $remoteId = StringHelper::trimToNull($part->remoteId);
            if ($remoteId === null || strlen($remoteId) > 255 || isset($seen[$remoteId])) {
                continue;
            }
            if (count($seen) >= self::MAX_PARTS) {
                break;
            }
            $seen[$remoteId] = true;
            $mime = StringHelper::trimToNull(strtolower(explode(';', (string) $part->mimeType, 2)[0]));
            $contentId = StringHelper::trimToNull(trim((string) $part->contentId, " \t<>"));

            $row = $existing->get($remoteId) ?? new MailAttachment([
                'organization_id' => $message->organization_id,
                'mail_message_id' => $message->getKey(),
                'remote_id' => $remoteId,
            ]);
            $row->fill([
                'filename' => FileAttacher::displayName($part->filename, 'attachment'),
                'mime' => $mime !== null && strlen($mime) <= 128 ? $mime : null,
                'size_bytes' => $part->sizeBytes !== null && $part->sizeBytes >= 0 ? $part->sizeBytes : null,
                'content_id' => $contentId !== null ? mb_scrub(StringHelper::truncate($contentId, 255, ''), 'UTF-8') : null,
                'is_inline' => $part->isInline,
            ])->save();
        }

        MailAttachment::query()->withoutGlobalScopes()
            ->where('mail_message_id', $message->getKey())
            ->where(static fn ($q) => $q->whereNull('remote_id')->orWhereNotIn('remote_id', array_keys($seen) === [] ? [''] : array_map('strval', array_keys($seen))))
            ->delete();
    }

    /** Hält den Zwischenspeicher eines Kontos unter {@see MAX_CACHE_BYTES_PER_ACCOUNT}; der eben geladene Text bleibt. */
    private function enforceBudget(int $accountId, int $keepBodyId): void {
        $bodies = static fn () => MailMessageBody::query()->withoutGlobalScopes()->whereIn(
            'mail_message_id',
            MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $accountId)->select('id'),
        );
        $total = (int) $bodies()->sum('size_bytes');
        if ($total <= self::MAX_CACHE_BYTES_PER_ACCOUNT) {
            return;
        }

        $excess = $total - (int) (self::MAX_CACHE_BYTES_PER_ACCOUNT * self::CACHE_TARGET_RATIO);
        $ids = [];
        $messageIds = [];
        foreach ($bodies()->whereKeyNot($keepBodyId)->orderBy('fetched_at')->orderBy('id')->limit(self::EVICT_BATCH)->get(['id', 'mail_message_id', 'size_bytes']) as $victim) {
            if ($excess <= 0) {
                break;
            }
            $ids[] = (int) $victim->getKey();
            $messageIds[] = (int) $victim->mail_message_id;
            $excess -= (int) $victim->size_bytes;
        }
        if ($ids !== []) {
            MailMessageInvitation::query()->withoutGlobalScopes()->whereIn('mail_message_id', $messageIds)->delete();
            MailMessageBody::query()->withoutGlobalScopes()->whereKey($ids)->delete();
        }
    }

    /**
     * Zusammengehörige Nachrichten desselben Kontos: gleicher Gesprächsschlüssel,
     * die Nachrichten, auf die sie antwortet, und die direkten Antworten. Nie
     * über einen gleichen Betreff.
     *
     * @return EloquentCollection<int, MailMessage>
     */
    private function thread(User $user, MailMessage $message): EloquentCollection {
        $base = static fn () => MailMessage::query()->withoutGlobalScopes()
            ->accessibleTo($user, MailRight::Read)
            ->present()
            ->where('mail_messages.mail_account_id', $message->mail_account_id)
            ->whereKeyNot($message->getKey())
            ->with('folder')
            ->orderByDesc('received_at')
            ->limit(self::MAX_THREAD);
        $parents = array_values(array_filter([$message->in_reply_to, ...($message->reference_ids ?? [])], static fn (mixed $id): bool => is_string($id) && $id !== ''));

        $found = new EloquentCollection;
        if ($message->thread_key !== null) {
            $found = $found->merge($base()->where('thread_key', $message->thread_key)->get());
        }
        if ($parents !== []) {
            $found = $found->merge($base()->whereIn('internet_message_id', $parents)->get());
        }
        if ($message->internet_message_id !== null) {
            $found = $found->merge($base()->where('in_reply_to', $message->internet_message_id)->get());
        }

        return $found->unique('id')
            ->sortBy(static fn (MailMessage $m): array => [$m->received_at?->getTimestamp() ?? 0, (int) $m->getKey()])
            ->take(-self::MAX_THREAD)
            ->values();
    }

    private function adapterFor(MailAccount $account): ?MailProviderAdapter {
        return $account->status->allowsSync() ? $this->providers->forAccount($account) : null;
    }

    private function account(MailMessage $message): ?MailAccount {
        return MailAccount::query()->withoutGlobalScopes()->whereKey($message->mail_account_id)->first();
    }
}
