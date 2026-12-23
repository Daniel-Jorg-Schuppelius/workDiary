<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAutoReplies.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\AutoReply;

use App\Enums\MailClient\{MailAutoReplyMode, MailMailboxSettingsState, MailRight};
use App\Models\MailClient\MailAccount;
use App\Models\Platform\User;
use App\Services\Licensing\ModuleExtensions;
use App\Services\MailClient\AutoReply\Exceptions\{MailAutoReplyConflictException, MailAutoReplyRefusedException};
use App\Services\MailClient\Contracts\MailMailboxSettings;
use App\Services\MailClient\Exceptions\MailProviderException;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Organize\Exceptions\MailCategoryRefusedException;
use App\Services\MailClient\Organize\MailCategories;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;

/**
 * Abwesenheit, Serverregeln und Kategorienfarben eines Postfachs beim
 * Anbieter (Feature 209, MVP-2089).
 *
 * Angezeigt wird immer der Stand beim Anbieter, nie ein gemerkter. Gesetzt
 * wird nur mit Zeitraum; vor dem Schreiben liest der Dienst den Stand neu.
 * Hat ihn inzwischen jemand anderes geändert — die Urlaubsautomatik der
 * Organisation, Outlook —, wird nichts überschrieben, bis die Person den
 * neuen Stand gesehen und das Überschreiben bestätigt hat. Ohne Fähigkeit
 * des Anbieters gibt es nur „nicht verfügbar“.
 *
 * Lesen setzt Leserecht am Postfach voraus, Ändern das Verwaltungsrecht.
 */
final class MailAutoReplies {
    public const int MAX_TEXT = 4000;

    /** Längster Zeitraum, den workDiary setzt. */
    public const int MAX_DAYS = 366;

    public const string RETURN_AUTOREPLY = 'autoreply';

    public const string RETURN_CATEGORIES = 'categories';

    public function __construct(
        private readonly ModuleExtensions $extensions,
        private readonly Container $container,
        private readonly MailAccountAccess $access,
        private readonly MailCategories $categories,
    ) {}

    public function settingsFor(MailAccount $account): ?MailMailboxSettings {
        foreach ($this->extensions->activeFor(MailMailboxSettings::class, (int) $account->organization_id) as $class) {
            $settings = $this->container->make($class);
            if ($settings instanceof MailMailboxSettings && $settings->key() === (string) $account->provider) {
                return $settings;
            }
        }

        return null;
    }

    public function state(MailAccount $account): MailMailboxSettingsState {
        return $this->settingsFor($account)?->state($account) ?? MailMailboxSettingsState::Unsupported;
    }

    /** POST-Ziel der zusätzlichen Zustimmung; nur für Verwaltende und nur, wenn sie fehlt. */
    public function consentAction(User $actor, MailAccount $account, string $return): ?string {
        $settings = $this->settingsFor($account);
        if ($settings === null || $settings->state($account) !== MailMailboxSettingsState::ConsentRequired || ! $this->access->allows($actor, $account, MailRight::Manage)) {
            return null;
        }

        return $settings->consentAction($account, $return === self::RETURN_CATEGORIES ? self::RETURN_CATEGORIES : self::RETURN_AUTOREPLY);
    }

    public function hasCompetingAutomation(MailAccount $account): bool {
        return (bool) $this->settingsFor($account)?->hasCompetingAutomation($account);
    }

    /**
     * @throws MailAutoReplyRefusedException
     * @throws MailProviderException
     */
    public function current(User $viewer, MailAccount $account): MailAutoReplySetting {
        return $this->available($viewer, $account, MailRight::Read)->automaticReplies($account);
    }

    /**
     * Setzt die Abwesenheit. `$seenFingerprint` ist der Stand beim Öffnen.
     *
     * @throws MailAutoReplyRefusedException
     * @throws MailAutoReplyConflictException
     * @throws MailProviderException
     */
    public function save(User $actor, MailAccount $account, MailAutoReplySetting $wanted, string $seenFingerprint, bool $overwrite): MailAutoReplySetting {
        $settings = $this->available($actor, $account, MailRight::Manage);
        self::assertPeriod($wanted);

        $current = $settings->automaticReplies($account);
        if (! $overwrite && ! hash_equals($current->fingerprint(), $seenFingerprint)) {
            throw new MailAutoReplyConflictException($current);
        }
        $settings->setAutomaticReplies($account, $wanted);

        return $settings->automaticReplies($account);
    }

    /**
     * @return list<MailServerRule>
     *
     * @throws MailAutoReplyRefusedException
     * @throws MailProviderException
     */
    public function serverRules(User $viewer, MailAccount $account): array {
        return $this->available($viewer, $account, MailRight::Read)->serverRules($account);
    }

    /**
     * Übernimmt die Farben der Stammliste für die Anbieterkategorien des
     * Postfachs; fehlende werden angelegt, soweit die Grenze reicht.
     *
     * @return int übernommene Farben
     *
     * @throws MailAutoReplyRefusedException
     * @throws MailCategoryRefusedException
     * @throws MailProviderException
     */
    public function adoptOutlookColors(User $actor, MailAccount $account): int {
        $settings = $this->available($actor, $account, MailRight::Manage);
        if (! $this->access->allows($actor, $account, MailRight::Edit)) {
            throw new MailAutoReplyRefusedException('forbidden');
        }

        return $this->categories->adoptProviderColors($actor, $account, $settings->masterCategories($account));
    }

    /** @throws MailAutoReplyRefusedException */
    private function available(User $user, MailAccount $account, MailRight $right): MailMailboxSettings {
        if (! $this->access->allows($user, $account, $right)) {
            throw new MailAutoReplyRefusedException('forbidden');
        }
        $settings = $this->settingsFor($account);
        $state = $settings?->state($account) ?? MailMailboxSettingsState::Unsupported;
        if ($settings === null || $state !== MailMailboxSettingsState::Available) {
            throw new MailAutoReplyRefusedException($state->value);
        }

        return $settings;
    }

    /** @throws MailAutoReplyRefusedException */
    private static function assertPeriod(MailAutoReplySetting $wanted): void {
        if ($wanted->mode === MailAutoReplyMode::Always) {
            throw new MailAutoReplyRefusedException('period_required');
        }
        if ($wanted->mode !== MailAutoReplyMode::Scheduled) {
            return;
        }
        $now = CarbonImmutable::now();
        if ($wanted->startsAt === null || $wanted->endsAt === null) {
            throw new MailAutoReplyRefusedException('period_required', 'starts_at');
        }
        if ($wanted->endsAt->lessThanOrEqualTo($wanted->startsAt)) {
            throw new MailAutoReplyRefusedException('period_order', 'ends_at');
        }
        if ($wanted->endsAt->lessThanOrEqualTo($now)) {
            throw new MailAutoReplyRefusedException('period_past', 'ends_at');
        }
        if ($wanted->startsAt->diffInDays($wanted->endsAt) > self::MAX_DAYS) {
            throw new MailAutoReplyRefusedException('period_long', 'ends_at');
        }
        if (mb_strlen($wanted->internalText) > self::MAX_TEXT || mb_strlen($wanted->externalText) > self::MAX_TEXT) {
            throw new MailAutoReplyRefusedException('text_long', 'internal_text');
        }
    }
}
