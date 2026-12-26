<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailInvitationReader.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Invitations;

use App\Models\MailClient\{MailAccount, MailAttachment, MailMessage, MailMessageBody, MailMessageInvitation};
use App\Models\Platform\Organization;
use App\Services\Licensing\ModuleExtensions;
use App\Services\MailClient\Contracts\{MailCalendarPartSource, MailProviderAdapter};
use App\Services\MailClient\Exceptions\{MailContentTooLargeException, MailProviderException};
use App\Services\MailClient\Invitations\Dto\MailInvitation;
use App\Services\MailClient\MailProviderRegistry;
use App\Support\Tz;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Erkennt Einladungen an einer Mail (MVP-2085). Der Kalenderteil kommt einmal
 * vom Anbieter — als Anhang ({@see MailProviderAdapter::fetchAttachment()},
 * IMAP) oder über eine {@see MailCalendarPartSource} (Graph) — und bleibt
 * verschlüsselt am Zwischenspeicher der Nachricht. Ohne geladenen Text ist
 * die Anhangsliste unbekannt; dann wird noch nichts entschieden.
 */
final class MailInvitationReader {
    /** Teams-Einladungen sind einige Kilobyte groß; mehr ist kein Kalenderteil, den jemand liest. */
    public const int MAX_CALENDAR_BYTES = 262144;

    private const int MAX_PARTS = 3;

    private const array CALENDAR_MIMES = ['text/calendar', 'application/ics'];

    public function __construct(
        private readonly MailProviderRegistry $providers,
        private readonly ModuleExtensions $extensions,
        private readonly Container $container,
    ) {}

    /**
     * Einladung der Nachricht, deren Leserecht der Aufrufer geprüft hat. null =
     * keine Einladung oder (noch) nicht lesbar; ein Fehler beim Anbieter wird
     * nicht gemerkt, der nächste Aufruf fragt erneut.
     */
    public function forMessage(MailMessage $message): ?MailInvitation {
        $row = MailMessageInvitation::query()->withoutGlobalScopes()->where('mail_message_id', $message->getKey())->first()
            ?? $this->detect($message);
        if ($row?->calendar === null) {
            return null;
        }

        return MailInvitation::parse($row->calendar, $this->zoneOf($message));
    }

    private function detect(MailMessage $message): ?MailMessageInvitation {
        $account = MailAccount::query()->withoutGlobalScopes()->whereKey($message->mail_account_id)->first();
        $adapter = $account !== null && $account->status->allowsSync() ? $this->providers->forAccount($account) : null;
        if ($account === null || $adapter === null) {
            return null;
        }
        $source = $this->sourceFor($account);
        $hasBody = MailMessageBody::query()->withoutGlobalScopes()->where('mail_message_id', $message->getKey())->exists();
        if ($source === null && ! $hasBody) {
            return null;
        }

        try {
            $parts = $source?->calendarParts($account, $message, self::MAX_CALENDAR_BYTES) ?? [];
            if ($parts === [] && ! $hasBody) {
                return null;
            }
            if ($parts === []) {
                $parts = $this->attachmentParts($adapter, $account, $message);
            }
        } catch (MailContentTooLargeException) {
            $parts = [];
        } catch (MailProviderException) {
            return null;
        }

        $calendar = null;
        $method = null;
        foreach ($parts as $part) {
            $part = StringHelper::repairInvalidUtf8($part);
            $invitation = MailInvitation::parse($part, $this->zoneOf($message));
            if ($invitation !== null) {
                $calendar = $part;
                $method = $invitation->method !== '' ? mb_substr($invitation->method, 0, 16) : null;
                break;
            }
        }

        try {
            return MailMessageInvitation::query()->withoutGlobalScopes()->create([
                'organization_id' => (int) $message->organization_id,
                'mail_message_id' => (int) $message->getKey(),
                'calendar' => $calendar,
                'method' => $method,
                'checked_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return MailMessageInvitation::query()->withoutGlobalScopes()->where('mail_message_id', $message->getKey())->first();
        }
    }

    /**
     * @return list<string>
     *
     * @throws MailProviderException
     */
    private function attachmentParts(MailProviderAdapter $adapter, MailAccount $account, MailMessage $message): array {
        $parts = [];
        $attachments = MailAttachment::query()->withoutGlobalScopes()->where('mail_message_id', $message->getKey())->orderBy('id')->get();
        foreach ($attachments as $attachment) {
            if (count($parts) >= self::MAX_PARTS) {
                break;
            }
            if (! self::isCalendarPart($attachment) || ($attachment->size_bytes !== null && $attachment->size_bytes > self::MAX_CALENDAR_BYTES)) {
                continue;
            }
            try {
                $parts[] = (string) $adapter->fetchAttachment($account, $message, $attachment, self::MAX_CALENDAR_BYTES)->content;
            } catch (MailContentTooLargeException) {
                continue;
            }
        }

        return $parts;
    }

    private static function isCalendarPart(MailAttachment $attachment): bool {
        $mime = mb_strtolower(trim((string) $attachment->mime));
        foreach (self::CALENDAR_MIMES as $calendarMime) {
            if (str_starts_with($mime, $calendarMime)) {
                return true;
            }
        }

        return str_ends_with(mb_strtolower(trim((string) $attachment->filename)), '.ics');
    }

    private function sourceFor(MailAccount $account): ?MailCalendarPartSource {
        foreach ($this->extensions->activeFor(MailCalendarPartSource::class, (int) $account->organization_id) as $class) {
            $source = $this->container->make($class);
            if ($source instanceof MailCalendarPartSource && $source->key() === (string) $account->provider) {
                return $source;
            }
        }

        return null;
    }

    /** Zeitzone für Angaben ohne TZID: die der Organisation des Postfachs. */
    private function zoneOf(MailMessage $message): string {
        $organization = Organization::query()->find($message->organization_id);

        return $organization instanceof Organization ? Tz::ofOrganization($organization) : Tz::current();
    }
}
