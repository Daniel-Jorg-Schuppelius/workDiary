<?php
/*
 * Created on   : Mon Jul 06 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentStore.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail;

use App\Models\Integration\IntegrationInboxItem;
use App\Models\Platform\Organization;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\Trust\MailFileVerdicts;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Persistiert E-Mail-Anhänge beim Intake temporär (Feature 056, MVP-117 →
 * Rang 7) und setzt dabei die Größen-/MIME-Policy aus `config/mail_intake.php`
 * durch. Gespeichert wird auf der Disk `local` unter `mail-intake/{org}/…`; die
 * Metadaten (auch abgelehnter Anhänge, mit Grund) wandern in den
 * `remote_snapshot` des Inbox-Eintrags.
 *
 * **Nie Auto-Import:** Persistiert wird nur für die spätere menschliche
 * Auflösung — die eigentliche Übernahme (an die Kommunikationsnotiz oder ins
 * * DMS) erfolgt erst dort (MailToCommunicationNote, MailToServiceTicket, MailAttachmentsToDms).
 */
class MailAttachmentStore {
    public const string DISK = 'local';

    /** Freigegebene gesperrte Anhänge im Urteil des Snapshots (Feature 214). */
    public const string RELEASED_KEY = 'released_attachments';

    public function __construct(private readonly MailFileVerdicts $verdicts) {}

    /**
     * @return list<array<string, mixed>>  Metadaten je Anhang (`stored` = true|false)
     */
    public function persistFromMessage(Organization $organization, ParsedMessage $message): array {
        $out = [];
        foreach ($message->attachments as $index => $attachment) {
            $out[] = $this->persistOne($organization, $index, $attachment);
        }
        // Phase 209: A — Urteil je Datei (MVP-2100), auch für abgelehnte Anhänge — sie lassen sich von Hand hochladen.
        if ($message->trust !== null) {
            $this->verdicts->recordAll((int) $organization->id, $message->attachments, $message->trust, now());
        }

        return $out;
    }

    /**
     * null = akzeptiert; sonst Ablehnungsgrund (`size` | `mime`).
     */
    public function rejectionReason(MailAttachment $attachment): ?string {
        $maxBytes = (int) config('mail_intake.attachments.max_bytes', 25 * 1024 * 1024);
        if ($attachment->size() > $maxBytes) {
            return 'size';
        }

        /** @var list<string> $allowed */
        $allowed = (array) config('mail_intake.attachments.allowed_mimes', []);
        $allowed = array_map('strtolower', $allowed);
        if (! in_array(strtolower(trim($attachment->mime)), $allowed, true)) {
            return 'mime';
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function persistOne(Organization $organization, int $index, MailAttachment $attachment): array {
        $meta = [
            'index' => $index,
            'original_name' => $attachment->filename,
            'mime' => $attachment->mime,
            'size' => $attachment->size(),
        ];

        $reason = $this->rejectionReason($attachment);
        if ($reason !== null) {
            return $meta + ['stored' => false, 'rejected_reason' => $reason];
        }

        $ext = strtolower(pathinfo($attachment->filename, PATHINFO_EXTENSION));
        $path = 'mail-intake/' . $organization->id . '/' . Str::uuid()->toString() . ($ext !== '' ? '.' . $ext : '');
        Storage::disk(self::DISK)->put($path, $attachment->content);

        return $meta + ['stored' => true, 'disk' => self::DISK, 'stored_path' => $path];
    }

    /**
     * Beim Intake abgelegte Anhänge eines Inbox-Eintrags (Snapshot-Metadaten
     * mit `stored = true`). Gesperrte und nicht freigegebene fehlen, außer
     * eine Anzeige will sie ausdrücklich als gesperrt zeigen (Feature 214).
     *
     * @return list<array<string, mixed>>
     */
    public function storedAttachments(IntegrationInboxItem $item, bool $withBlocked = false): array {
        $snapshot = (array) ($item->remote_snapshot ?? []);
        $blocked = $withBlocked ? [] : self::blockedKeys($snapshot);

        return array_values(array_filter(
            (array) ($snapshot['attachments'] ?? []),
            static fn ($a): bool => is_array($a) && ($a['stored'] ?? false) === true && ! in_array((string) ($a['index'] ?? ''), $blocked, true),
        ));
    }

    /**
     * Phase 206: Echtheitsprüfung (Feature 214, MVP-2059) — vom Urteil gesperrte
     * Anhänge (Index im Snapshot), solange niemand sie freigegeben hat.
     *
     * @param  array<string, mixed>  $snapshot
     * @return list<string>
     */
    public static function blockedKeys(array $snapshot): array {
        $verdict = MailTrustVerdict::fromSnapshot($snapshot);
        if ($verdict === null || $verdict->blockedAttachments === []) {
            return [];
        }
        $trust = (array) $snapshot[MailTrustVerdict::SNAPSHOT_KEY];
        $released = array_values(array_filter((array) ($trust[self::RELEASED_KEY] ?? []), 'is_string'));

        return array_values(array_diff($verdict->blockedAttachments, $released));
    }
}
