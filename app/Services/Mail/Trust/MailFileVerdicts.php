<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFileVerdicts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Trust;

use App\Enums\Mail\{MailTrustLevel, MailTrustReason};
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Mail\MailFileVerdict;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\MailAttachment;
use Carbon\CarbonInterface;
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Support\Facades\DB;

/**
 * Urteil je Datei-Hash (Feature 214, MVP-2100): Wer eine Datei aus einer
 * geprüften Mail später ohne Mail hochlädt, umginge sonst die Zahlsperre.
 * Ein schlechteres Urteil ersetzt das gespeicherte; ein besseres lässt es stehen.
 */
final class MailFileVerdicts {
    /** @param list<MailAttachment> $attachments */
    public function recordAll(int $organizationId, array $attachments, MailTrustVerdict $verdict, CarbonInterface $checkedAt): void {
        foreach ($attachments as $attachment) {
            $this->record($organizationId, CryptoHelper::hash($attachment->content), $verdict, $checkedAt);
        }
    }

    public function record(int $organizationId, string $sha256, MailTrustVerdict $verdict, CarbonInterface $checkedAt, ?int $incomingId = null, ?int $itemId = null): void {
        $reasons = array_values(array_unique($verdict->reasons));
        $level = MailTrustLevel::worst($verdict->level, MailTrustReason::levelOf($reasons));
        $values = [
            'level' => $level,
            'reasons' => $reasons,
            'checked_at' => $checkedAt,
            'incoming_einvoice_id' => $incomingId,
            'integration_inbox_item_id' => $itemId,
        ];

        $row = MailFileVerdict::query()->withoutGlobalScopes()->createOrFirst(['organization_id' => $organizationId, 'sha256' => $sha256], $values);
        if ($row->wasRecentlyCreated) {
            return;
        }

        DB::transaction(static function () use ($row, $level, $values, $incomingId, $itemId): void {
            $locked = MailFileVerdict::query()->withoutGlobalScopes()->whereKey($row->getKey())->lockForUpdate()->first();
            if (! $locked instanceof MailFileVerdict) {
                return;
            }
            if ($level->severity() > $locked->level->severity()) {
                $locked->forceFill($values)->save();
            } elseif ($level === $locked->level) {
                $locked->forceFill([
                    'incoming_einvoice_id' => $locked->incoming_einvoice_id ?? $incomingId,
                    'integration_inbox_item_id' => $locked->integration_inbox_item_id ?? $itemId,
                ])->save();
            }
        });
    }

    /**
     * Der Fall entsteht nach dem Ablegen der Anhänge; erst dann ist seine ID bekannt.
     *
     * @param  list<MailAttachment>  $attachments
     */
    public function linkItem(IntegrationInboxItem $item, array $attachments): void {
        $hashes = array_values(array_unique(array_map(static fn (MailAttachment $attachment): string => CryptoHelper::hash($attachment->content), $attachments)));
        if ($hashes === []) {
            return;
        }
        MailFileVerdict::query()->withoutGlobalScopes()
            ->where('organization_id', $item->organization_id)
            ->whereIn('sha256', $hashes)
            ->whereNull('integration_inbox_item_id')
            ->update(['integration_inbox_item_id' => $item->getKey()]);
    }

    public function for(int $organizationId, string $sha256): ?MailFileVerdict {
        return MailFileVerdict::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('sha256', $sha256)
            ->first();
    }
}
