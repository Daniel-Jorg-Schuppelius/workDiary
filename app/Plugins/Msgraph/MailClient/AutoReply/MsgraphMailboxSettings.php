<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MsgraphMailboxSettings.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\Msgraph\MailClient\AutoReply;

use App\Enums\MailClient\{MailAccountKind, MailAutoReplyAudience, MailAutoReplyMode, MailMailboxSettingsState};
use App\Models\MailClient\MailAccount;
use App\Plugins\Msgraph\Api\{MsgraphMailboxOAuth, MsgraphMailboxSettingsClient};
use App\Plugins\Msgraph\{MsgraphConfig, MsgraphPlugin};
use App\Plugins\Support\{PluginSettingsResolver, PluginTenantGate};
use App\Services\MailClient\AutoReply\{MailAutoReplySetting, MailServerRule};
use App\Services\MailClient\Contracts\MailMailboxSettings;
use App\Services\MailClient\Exceptions\MailCapabilityMissingException;
use Carbon\CarbonImmutable;
use CommonToolkit\Entities\ICalendar\Event as ICalendarEvent;
use CommonToolkit\Helper\Data\StringHelper;
use Throwable;

/**
 * Postfacheinstellungen über Graph (Feature 209, MVP-2089): nur persönliche
 * Konten, nur mit erteiltem `MailboxSettings.ReadWrite`. Die Zustimmung stößt
 * die Anmeldung mit `extend=mailbox_settings` an; bestehende Konten bleiben
 * bis dahin bei ihren Scopes (Entscheidung des Inhabers).
 *
 * Die Urlaubsautomatik ({@see \App\Plugins\Msgraph\Services\MsgraphOutOfOfficeService},
 * App-Berechtigung) setzt dieselbe Einstellung; sie bleibt unverändert und
 * wird nur als konkurrierende Automatik gemeldet.
 */
final class MsgraphMailboxSettings implements MailMailboxSettings {
    /** Graph-Voreinstellungen `preset0` … `preset24` als Hex-Näherung der Outlook-Farben. */
    private const array PRESET_COLORS = [
        'preset0' => '#d13438', 'preset1' => '#f7630c', 'preset2' => '#8e562e', 'preset3' => '#fce100', 'preset4' => '#13a10e',
        'preset5' => '#00b7c3', 'preset6' => '#498205', 'preset7' => '#0078d4', 'preset8' => '#8764b8', 'preset9' => '#c50f1f',
        'preset10' => '#69797e', 'preset11' => '#394146', 'preset12' => '#7a7574', 'preset13' => '#525252', 'preset14' => '#000000',
        'preset15' => '#750b1c', 'preset16' => '#8a3707', 'preset17' => '#4d291c', 'preset18' => '#c19c00', 'preset19' => '#0b6a0b',
        'preset20' => '#006666', 'preset21' => '#294903', 'preset22' => '#003966', 'preset23' => '#401b6c', 'preset24' => '#6e0811',
    ];

    public function key(): string {
        return MsgraphPlugin::ID;
    }

    public function state(MailAccount $account): MailMailboxSettingsState {
        return match (true) {
            $account->kind !== MailAccountKind::Personal => MailMailboxSettingsState::Unsupported,
            MsgraphMailboxOAuth::grantsMailboxSettings($account) => MailMailboxSettingsState::Available,
            MsgraphConfig::isConfigured((int) $account->organization_id) => MailMailboxSettingsState::ConsentRequired,
            default => MailMailboxSettingsState::Unsupported,
        };
    }

    public function consentAction(MailAccount $account, string $return): ?string {
        return $this->state($account) === MailMailboxSettingsState::ConsentRequired
            ? route('mailclient.msgraph.oauth.start', ['account' => $account, 'extend' => 'mailbox_settings', 'return' => $return])
            : null;
    }

    public function hasCompetingAutomation(MailAccount $account): bool {
        $organizationId = (int) $account->organization_id;

        return ! PluginTenantGate::switchedOff(MsgraphPlugin::ID, $organizationId)
            && PluginSettingsResolver::for(MsgraphPlugin::ID, $organizationId)->bool('oof_enabled', false);
    }

    public function automaticReplies(MailAccount $account): MailAutoReplySetting {
        $data = $this->client($account)->automaticReplies();

        return new MailAutoReplySetting(
            mode: match ((string) ($data['status'] ?? '')) {
                'alwaysEnabled' => MailAutoReplyMode::Always,
                'scheduled' => MailAutoReplyMode::Scheduled,
                default => MailAutoReplyMode::Off,
            },
            audience: match ((string) ($data['externalAudience'] ?? '')) {
                'none' => MailAutoReplyAudience::None,
                'contactsOnly' => MailAutoReplyAudience::ContactsOnly,
                default => MailAutoReplyAudience::All,
            },
            internalText: trim(StringHelper::htmlToText(is_string($data['internalReplyMessage'] ?? null) ? $data['internalReplyMessage'] : '')),
            externalText: trim(StringHelper::htmlToText(is_string($data['externalReplyMessage'] ?? null) ? $data['externalReplyMessage'] : '')),
            startsAt: self::dateTime($data['scheduledStartDateTime'] ?? null),
            endsAt: self::dateTime($data['scheduledEndDateTime'] ?? null),
        );
    }

    public function setAutomaticReplies(MailAccount $account, MailAutoReplySetting $setting): void {
        $payload = [
            'status' => match ($setting->mode) {
                MailAutoReplyMode::Off => 'disabled',
                MailAutoReplyMode::Scheduled => 'scheduled',
                MailAutoReplyMode::Always => 'alwaysEnabled',
            },
            'externalAudience' => match ($setting->audience) {
                MailAutoReplyAudience::None => 'none',
                MailAutoReplyAudience::ContactsOnly => 'contactsOnly',
                MailAutoReplyAudience::All => 'all',
            },
            'internalReplyMessage' => self::html($setting->internalText),
            'externalReplyMessage' => self::html($setting->externalText),
        ];
        if ($setting->mode === MailAutoReplyMode::Scheduled && $setting->startsAt !== null && $setting->endsAt !== null) {
            $payload['scheduledStartDateTime'] = ['dateTime' => $setting->startsAt->utc()->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'];
            $payload['scheduledEndDateTime'] = ['dateTime' => $setting->endsAt->utc()->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'];
        }
        $this->client($account)->setAutomaticReplies($payload);
    }

    public function serverRules(MailAccount $account): array {
        $rules = [];
        foreach ($this->client($account)->inboxRules() as $rule) {
            $rules[] = new MailServerRule(
                name: is_string($rule['displayName'] ?? null) ? $rule['displayName'] : '',
                sequence: is_numeric($rule['sequence'] ?? null) ? (int) $rule['sequence'] : 0,
                isEnabled: (bool) ($rule['isEnabled'] ?? false),
                hasError: (bool) ($rule['hasError'] ?? false),
            );
        }
        usort($rules, static fn (MailServerRule $a, MailServerRule $b): int => $a->sequence <=> $b->sequence);

        return $rules;
    }

    public function masterCategories(MailAccount $account): array {
        $out = [];
        foreach ($this->client($account)->masterCategories() as $category) {
            $name = StringHelper::trimToNull(is_string($category['displayName'] ?? null) ? $category['displayName'] : null);
            if ($name !== null) {
                $out[$name] = self::PRESET_COLORS[mb_strtolower((string) ($category['color'] ?? ''))] ?? null;
            }
        }

        return $out;
    }

    private function client(MailAccount $account): MsgraphMailboxSettingsClient {
        if ($this->state($account) !== MailMailboxSettingsState::Available) {
            throw new MailCapabilityMissingException('mailbox_settings');
        }

        return new MsgraphMailboxSettingsClient($account);
    }

    /** Graph `dateTimeTimeZone`; die Zone kann ein Windows-Name sein („W. Europe Standard Time“). */
    private static function dateTime(mixed $value): ?CarbonImmutable {
        if (! is_array($value) || ! is_string($value['dateTime'] ?? null) || trim($value['dateTime']) === '') {
            return null;
        }
        $zone = ICalendarEvent::zoneOf(is_string($value['timeZone'] ?? null) ? $value['timeZone'] : 'UTC') ?? new \DateTimeZone('UTC');

        try {
            // Graph liefert sieben Nachkommastellen; Sekunden genügen.
            return CarbonImmutable::parse(mb_substr(trim($value['dateTime']), 0, 19), $zone)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private static function html(string $text): string {
        return nl2br(e(trim($text)), false);
    }
}
