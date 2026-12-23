<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Filing;

use App\Enums\Communication\CommunicationDirection;
use App\Enums\MailClient\MailFolderRole;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\MailClient\{MailAccount, MailAttachment, MailFolder, MailMessage, MailMessageBody};
use App\Models\Platform\{Organization, User};
use App\Models\Project\Project;
use App\Services\Attachments\FileAttacher;
use App\Services\Attachments\Mail\Dto\MailFilePart;
use App\Services\Communication\Mail\{MailNoteSnapshot, MailToCommunicationNote};
use App\Services\Document\Mail\MailAttachmentsToDms;
use App\Services\Mail\{MailIntakeService, MailReferenceMatcher};
use App\Services\MailClient\Exceptions\{MailContentTooLargeException, MailProviderException};
use App\Services\MailClient\Filing\Exceptions\MailFilingRefusedException;
use App\Services\MailClient\Reading\MailReader;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\{CryptoHelper, EmailHelper, StringHelper};
use Illuminate\Database\Eloquent\{Collection, Model};
use Illuminate\Support\Facades\{Cache, DB, Gate, Lang};

/**
 * Übernahme einer Mail in die Fachakte (Feature 209, MVP-2044): eine bewusst
 * gewählte Nachricht wird Kommunikationsnotiz an Kunde, Projekt oder Auftrag,
 * gewählte Anhänge hängen an der Notiz oder werden Dokumente am Ziel.
 *
 * Übernommen werden Kopf (ohne Bcc), Text und Anhänge, nie der Verlauf und nie
 * die Bearbeitung im Team. Die Herkunft steht im Verweis des Mail-Eingangs
 * (Message-ID, ohne sie Konto und stabiler Schlüssel), daher liegt dieselbe
 * Mail an einem Ziel nur einmal, auch wenn sie schon über den Eingang gebucht
 * wurde. Die Notiz gehört danach der Akte: Sie bleibt nach einer Kontotrennung
 * und öffnet ihren Lesern kein Postfach.
 *
 * Rechte prüft der Aufrufer: Leserecht am Postfach, Notiz (bzw. Dokument)
 * anlegen und das Ziel sehen.
 */
final class MailFilingService {
    /** Zielarten der Auswahl; abgelegt wird beim genauesten gewählten Ziel. */
    public const array TARGETS = [
        'order' => DiaryEntry::class,
        'project' => Project::class,
        'customer' => Customer::class,
    ];

    public const int MAX_ATTACHMENTS = 20;

    /** Alle gewählten Anhänge zusammen; jeder einzelne zusätzlich bis {@see FileAttacher::maxKb()}. */
    public const int MAX_TOTAL_BYTES = 2 * MailReader::MAX_ATTACHMENT_BYTES;

    /** Herkunft ohne Message-ID: Konto und stabiler Schlüssel, wie die Bearbeitung im Team. */
    public const string FALLBACK_PREFIX = 'mailclient:';

    public const string SOURCE = 'mailclient';

    private const int LOCK_SECONDS = 120;

    private const int LOCK_WAIT_SECONDS = 15;

    public function __construct(
        private readonly MailReader $reader,
        private readonly MailToCommunicationNote $notes,
        private readonly MailAttachmentsToDms $documents,
        private readonly MailIntakeService $intake,
        private readonly MailReferenceMatcher $references,
    ) {}

    /** Herkunftsschlüssel der Mail im Verweis: `<Message-ID>`, sonst Konto und stabiler Schlüssel. */
    public static function externalId(MailMessage $message): string {
        $core = trim((string) $message->internet_message_id, "<> \t");
        if ($core !== '') {
            return '<' . $core . '>';
        }

        return StringHelper::truncate(self::FALLBACK_PREFIX . $message->mail_account_id . ':' . $message->stable_key, 255, '');
    }

    /** Ziel einer Art in der Organisation; fremde und unbekannte ergeben null. */
    public function target(int $organizationId, string $kind, int $id): ?Model {
        $class = self::TARGETS[$kind] ?? null;
        if ($class === null || $id < 1) {
            return null;
        }

        return $class::query()->where('organization_id', $organizationId)->whereKey($id)->first();
    }

    /**
     * Kunden aus Absender (bei gesendeten Mails dem ersten Empfänger) und
     * Referenznummern, Projekte aus ihrer Nummer — dasselbe Matching wie im
     * Mail-Eingang.
     */
    public function suggestions(MailMessage $message, ?string $text): MailFilingSuggestions {
        $organization = Organization::query()->withoutGlobalScopes()->find($message->organization_id);
        $account = MailAccount::query()->withoutGlobalScopes()->find($message->mail_account_id);
        if ($organization === null || $account === null) {
            return new MailFilingSuggestions;
        }

        [$email, $name] = $this->counterpart($message, $account);
        $haystack = StringHelper::truncate(($message->subject ?? '') . "\n" . ($text ?? ''), MailToCommunicationNote::MAX_BODY_CHARS, '');

        $customers = [];
        foreach ($this->intake->customerCandidates($organization, $email, $name, $haystack) as $candidate) {
            if ($candidate['model'] instanceof Customer) {
                $customers[] = ['customer' => $candidate['model'], 'reasons' => array_map(self::reasonLabel(...), $candidate['reasons'])];
            }
        }

        return new MailFilingSuggestions($customers, $this->references->projectCandidates($organization, $haystack));
    }

    /**
     * Notizen dieser Mail in der Organisation, die die Person sehen darf
     * (mit Träger und Verfasser geladen).
     *
     * @return Collection<int, CommunicationNote>
     */
    public function filings(User $viewer, MailMessage $message): Collection {
        return $this->notes->notesForMail((int) $message->organization_id, self::externalId($message))
            ->load(['notable', 'creator:id,name'])
            ->filter(static fn (CommunicationNote $note): bool => Gate::forUser($viewer)->allows('view', $note))
            ->values();
    }

    /**
     * Übernimmt die Mail an das Ziel. Liegt sie dort schon (aus einem Postfach
     * oder dem Mail-Eingang), wird nichts angelegt und die vorhandene Notiz
     * zurückgegeben. Anhänge werden vor dem Anlegen geladen und geprüft;
     * scheitert einer, entsteht nichts.
     *
     * @param  list<MailAttachment>  $attachments  Anhänge dieser Nachricht
     *
     * @throws MailFilingRefusedException
     * @throws \Illuminate\Validation\ValidationException Speicherkontingent erschöpft
     * @throws \Illuminate\Contracts\Cache\LockTimeoutException
     */
    public function file(User $actor, MailMessage $message, Model $target, array $attachments = [], bool $toDocuments = false, bool $confidential = false): MailFilingResult {
        $externalId = self::externalId($message);
        $existing = $this->notes->existingNote($target, $externalId);
        if ($existing !== null) {
            return new MailFilingResult($existing, false);
        }

        $reading = $this->reader->open($actor, $message);
        if ($reading->body === null) {
            throw new MailFilingRefusedException(MailFilingRefusedException::BODY_UNAVAILABLE, failure: $reading->failure);
        }
        $files = $this->load($message, $attachments);
        $bytes = array_sum(array_map(static fn (array $file): int => $file[1]->size, $files));
        if ($bytes > 0) {
            FileAttacher::ensureQuota($bytes, 'attachments', (int) $message->organization_id);
        }
        $account = MailAccount::query()->withoutGlobalScopes()->findOrFail($message->mail_account_id);
        $snapshot = $this->snapshot($message, $account, $reading->body, $externalId);

        // Zwei Übernahmen derselben Mail (auch aus zwei Postfächern) laufen nacheinander.
        return Cache::lock('mailclient-filing:' . $message->organization_id . ':' . CryptoHelper::hash($externalId), self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, function () use ($actor, $target, $externalId, $snapshot, $files, $toDocuments, $confidential): MailFilingResult {
                $existing = $this->notes->existingNote($target, $externalId);
                if ($existing !== null) {
                    return new MailFilingResult($existing, false);
                }

                $note = DB::transaction(function () use ($actor, $target, $externalId, $snapshot, $files, $toDocuments, $confidential): CommunicationNote {
                    $note = $this->notes->bookSnapshot($target, $actor, $snapshot, $toDocuments ? [] : array_column($files, 1), $confidential);
                    if ($toDocuments) {
                        foreach ($files as [$attachment, $file]) {
                            $this->documents->importContent($target, $actor, $file, StringHelper::truncate($externalId . '#' . $attachment->remote_id, 255, ''), (string) $snapshot->messageId, $snapshot->subject, $confidential);
                        }
                    }

                    return $note;
                });

                return new MailFilingResult($note, true);
            });
    }

    /**
     * Lädt die gewählten Anhänge über den Leser (Größengrenze, Typ am Inhalt)
     * und prüft sie wie einen Upload.
     *
     * @param  list<MailAttachment>  $attachments
     * @return list<array{0: MailAttachment, 1: MailFilePart}>
     */
    private function load(MailMessage $message, array $attachments): array {
        $maxBytes = FileAttacher::maxKb() * 1024;
        $total = 0;
        $files = [];
        foreach ($attachments as $attachment) {
            $name = (string) $attachment->filename;
            if (MailReader::describe($attachment)['too_large'] || ($attachment->size_bytes !== null && $attachment->size_bytes > $maxBytes)) {
                throw new MailFilingRefusedException(MailFilingRefusedException::ATTACHMENT_TOO_LARGE, $name);
            }
            try {
                $file = $this->reader->attachment($message, $attachment);
            } catch (MailContentTooLargeException) {
                throw new MailFilingRefusedException(MailFilingRefusedException::ATTACHMENT_TOO_LARGE, $name);
            } catch (MailProviderException $e) {
                throw new MailFilingRefusedException(MailFilingRefusedException::ATTACHMENT_UNAVAILABLE, $name, $e->errorCode());
            }
            if (! $file->safe || $file->isMessage()) {
                throw new MailFilingRefusedException(MailFilingRefusedException::ATTACHMENT_REJECTED, $name);
            }
            if ($file->size > $maxBytes) {
                throw new MailFilingRefusedException(MailFilingRefusedException::ATTACHMENT_TOO_LARGE, $name);
            }
            $total += $file->size;
            if ($total > self::MAX_TOTAL_BYTES) {
                throw new MailFilingRefusedException(MailFilingRefusedException::TOTAL_TOO_LARGE);
            }
            $files[] = [$attachment, $file];
        }

        return $files;
    }

    /** Kopf ohne Bcc, Text und Herkunft — keine Zuständigkeit, kein Stand, kein Verlauf. */
    private function snapshot(MailMessage $message, MailAccount $account, MailMessageBody $body, string $externalId): MailNoteSnapshot {
        $outbound = $this->isOutbound($message, $account);
        $at = $outbound ? ($message->sent_at ?? $message->received_at) : ($message->received_at ?? $message->sent_at);
        $messageId = trim((string) $message->internet_message_id, "<> \t");

        return new MailNoteSnapshot(
            direction: $outbound ? CommunicationDirection::Outbound : CommunicationDirection::Inbound,
            externalId: $externalId,
            messageId: $messageId !== '' ? $messageId : null,
            fromEmail: StringHelper::trimToNull($message->from_address),
            fromName: StringHelper::trimToNull($message->from_name),
            to: self::addresses($message->to_addresses),
            cc: self::addresses($message->cc_addresses),
            subject: StringHelper::trimToNull($message->subject) ?? (string) __('mailclient.mailbox.no_subject'),
            body: (string) $body->body_text,
            at: $at !== null ? CarbonImmutable::instance($at) : CarbonImmutable::now(),
            origin: [
                'source' => self::SOURCE,
                'mail_account_id' => (int) $account->getKey(),
                'stable_key' => (string) $message->stable_key,
            ],
        );
    }

    /** Gesendet ist, was im Gesendet- oder Entwurfsordner liegt oder vom Postfach selbst stammt. */
    private function isOutbound(MailMessage $message, MailAccount $account): bool {
        $role = MailFolder::query()->withoutGlobalScopes()->whereKey($message->mail_folder_id)->value('role');
        if (in_array($role instanceof MailFolderRole ? $role->value : $role, [MailFolderRole::Sent->value, MailFolderRole::Drafts->value], true)) {
            return true;
        }
        $from = EmailHelper::normalize((string) $message->from_address);

        return $from !== '' && in_array($from, array_map(static fn (?string $a): string => EmailHelper::normalize((string) $a), [$account->email_address, $account->graph_mailbox_address]), true);
    }

    /** @return array{0: string, 1: string} Adresse und Name der Gegenseite */
    private function counterpart(MailMessage $message, MailAccount $account): array {
        if ($this->isOutbound($message, $account)) {
            $first = ($message->to_addresses ?? [])[0] ?? [];

            return [trim((string) ($first['address'] ?? '')), trim((string) ($first['name'] ?? ''))];
        }

        return [trim((string) $message->from_address), trim((string) $message->from_name)];
    }

    /**
     * @param  list<array{address: string, name: string|null}>|null  $list
     * @return list<string>
     */
    private static function addresses(?array $list): array {
        $addresses = [];
        foreach ($list ?? [] as $entry) {
            $address = trim($entry['address']);
            if ($address !== '') {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /** Gründe des Kundenprofils sind Schlüssel, die der Referenzsuche schon Text. */
    private static function reasonLabel(string $reason): string {
        $key = 'mailclient_filing.reason.' . $reason;

        return Lang::has($key) ? (string) __($key) : $reason;
    }
}
