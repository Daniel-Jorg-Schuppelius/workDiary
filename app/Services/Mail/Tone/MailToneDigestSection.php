<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailToneDigestSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Tone;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\Mail\MailToneLevel;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Platform\{Organization, User};
use App\Services\Mail\Dto\MailToneVerdict;
use App\Services\Mail\MailIntakeService;
use App\Services\WorkQueue\Contracts\WorkDigestSection;
use App\Services\WorkQueue\Dto\WorkDigestBlock;
use App\Settings\SettingsRegistry;
use CommonToolkit\Helper\Data\StringHelper;

/**
 * Gelbe Ton-Ampeln der letzten 24 Stunden in der Tageskurzfassung (Feature
 * 216, MVP-2065): offene Mails im Eingang, nur für Personen, die den Eingang
 * öffnen dürfen. Je Mail Betreff und Grund, nie der Mailtext.
 */
final class MailToneDigestSection implements WorkDigestSection {
    private const int LINES = 5;

    /** Obergrenze der gelesenen Fälle; ein Tag Eingang liegt darunter. */
    private const int SCAN = 500;

    private const int SUBJECT_LIMIT = 80;

    public function __construct(private readonly SettingsRegistry $settings) {}

    public function section(User $recipient, Organization $organization): ?WorkDigestBlock {
        if (! $recipient->canManageBilling() || ! (bool) $this->settings->effective(MailToneAnnotator::SETTING, $organization)->value) {
            return null;
        }

        $yellow = IntegrationInboxItem::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('plugin_id', MailIntakeService::PLUGIN_ID)
            ->where('status', IntegrationInboxStatus::Open->value)
            ->where('created_at', '>=', now()->subDay())
            ->orderByDesc('id')
            ->limit(self::SCAN)
            ->get(['id', 'remote_snapshot', 'display_title'])
            ->filter(static fn (IntegrationInboxItem $item): bool => MailToneVerdict::fromSnapshot($item->remote_snapshot)?->level === MailToneLevel::Yellow)
            ->values();
        if ($yellow->isEmpty()) {
            return null;
        }

        $lines = $yellow->take(self::LINES)
            ->map(static function (IntegrationInboxItem $item): string {
                $reason = MailToneVerdict::fromSnapshot($item->remote_snapshot)?->reason;

                return StringHelper::truncate((string) $item->display_title, self::SUBJECT_LIMIT) . ($reason !== null ? ' — ' . $reason : '');
            })
            ->all();
        if ($yellow->count() > self::LINES) {
            $lines[] = (string) __('mail_tone.digest.more', ['count' => $yellow->count() - self::LINES]);
        }

        return new WorkDigestBlock(
            (string) __('mail_tone.digest.title'),
            array_values($lines),
            route('admin.integration.inbox', ['plugin' => MailIntakeService::PLUGIN_ID]),
        );
    }
}
