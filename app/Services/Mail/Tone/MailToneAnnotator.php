<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailToneAnnotator.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Tone;

use App\Enums\Mail\{MailToneLevel, MailTrustLevel};
use App\Models\Mail\EmailConnection;
use App\Models\Platform\Organization;
use App\Services\Ai\Contracts\AiInvoker;
use App\Services\Ai\Dto\{AiExtractionResult, ExtractRequest};
use App\Services\Ai\Exceptions\AiException;
use App\Services\Mail\Contracts\MailIntakeAnnotator;
use App\Services\Mail\Dto\MailToneVerdict;
use App\Services\Mail\ParsedMessage;
use App\Settings\SettingsRegistry;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Ton-Ampel eingehender Mails (Feature 216, MVP-2065): ein KI-Aufruf je Mail
 * (der Eingang ordnet sonst ohne KI ein), bei Budget, Ausfall oder fehlender
 * Verbindung Rückfall auf {@see MailToneKeywords}. Das Urteil geht als
 * {@see MailToneVerdict} in den Snapshot; der Mailtext wird dafür nicht
 * gespeichert. Der Abruf läuft synchron: Fehler und langsame Antworten
 * pausieren die KI je Organisation, ein Zeitbudget je Fenster begrenzt sie.
 */
final class MailToneAnnotator implements MailIntakeAnnotator {
    public const string SETTING = 'mail.tone_check';

    public const string CAPABILITY = 'mail.tone_check';

    private const int TEXT_LIMIT = 3000;

    private const int REASON_LIMIT = 160;

    /** KI-Sekunden je Organisation im Fenster; danach Stichwörter. */
    private const int BUDGET_SECONDS = 60;

    private const int BUDGET_WINDOW = 600;

    private const int SLOW_SECONDS = 8;

    private const int PAUSE_SECONDS = 900;

    private const string PAUSE_KEY = 'mail-tone:pause:';

    private const string SPENT_KEY = 'mail-tone:spent:';

    /** Beginn eines zitierten Verlaufs: ab hier zählt der Text nicht mehr zur Mail. */
    private const string QUOTE_START = '/^\s*(?:-{2,}\s*(?:original|ursprüngliche)|(?:am|on|le|el|il)\s.+(?:schrieb|wrote|a écrit|escribió|ha scritto)\s*:?\s*$|(?:von|from|de|da)\s*:\s)/imu';

    public function __construct(
        private readonly AiInvoker $ai,
        private readonly MailToneKeywords $keywords,
        private readonly SettingsRegistry $settings,
    ) {}

    public function annotate(Organization $organization, EmailConnection $connection, ParsedMessage $message): array {
        // Automatische Antworten tragen keinen Ton; eine Mail mit roter Echtheit soll keinen Alarm an die Leitung auslösen.
        if (! (bool) $this->settings->effective(self::SETTING, $organization)->value
            || $message->isAutoSubmitted
            || $message->trust?->level === MailTrustLevel::Red) {
            return [];
        }
        // Die Ampel ist Beiwerk: Ein Fehler darf den Abruf des Postfachs nicht anhalten.
        try {
            $text = $this->ownText($message);
            if ($text === '') {
                return [];
            }
            $locale = is_string($organization->locale) && $organization->locale !== '' ? $organization->locale : (string) config('app.locale');

            return ($this->viaAi($organization, $text, $locale) ?? $this->viaKeywords($text, $locale))?->toSnapshot() ?? [];
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    private function viaAi(Organization $organization, string $text, string $locale): ?MailToneVerdict {
        $orgId = (int) $organization->id;
        if (Cache::get(self::PAUSE_KEY . $orgId) !== null || (int) Cache::get(self::SPENT_KEY . $orgId, 0) >= self::BUDGET_SECONDS) {
            return null;
        }

        $started = microtime(true);
        try {
            $result = $this->ai->invoke($organization, self::CAPABILITY, new ExtractRequest($text, self::schema($locale), $locale))->result;
        } catch (Throwable $e) {
            if (! $e instanceof AiException) {
                report($e);
            }
            Cache::put(self::PAUSE_KEY . $orgId, true, self::PAUSE_SECONDS);

            return null;
        } finally {
            $spent = (int) ceil(microtime(true) - $started);
            Cache::add(self::SPENT_KEY . $orgId, 0, self::BUDGET_WINDOW);
            Cache::increment(self::SPENT_KEY . $orgId, $spent);
            if ($spent >= self::SLOW_SECONDS) {
                Cache::put(self::PAUSE_KEY . $orgId, true, self::PAUSE_SECONDS);
            }
        }

        if (! $result instanceof AiExtractionResult) {
            return null;
        }
        $level = is_string($result->values['level'] ?? null) ? MailToneLevel::tryFrom(mb_strtolower(trim($result->values['level']))) : null;
        if ($level === null) {
            return null;
        }
        $reason = is_string($result->values['reason'] ?? null) ? self::sentence($result->values['reason']) : null;

        return new MailToneVerdict($level, $reason, MailToneVerdict::SOURCE_AI);
    }

    private function viaKeywords(string $text, string $locale): ?MailToneVerdict {
        $match = $this->keywords->match($text);

        return $match === null ? null : new MailToneVerdict(
            $match['level'],
            (string) __('mail_tone.reason.' . $match['category'], [], $locale),
            MailToneVerdict::SOURCE_KEYWORDS,
        );
    }

    /** Betreff und eigener Text ohne zitierten Verlauf. */
    private function ownText(ParsedMessage $message): string {
        $body = trim($message->body) !== '' ? $message->body : StringHelper::htmlToText($message->htmlBody);
        $cut = preg_split(self::QUOTE_START, $body, 2);
        $own = array_filter(
            preg_split('/\R/u', $cut !== false ? $cut[0] : $body) ?: [],
            static fn (string $line): bool => ! str_starts_with(ltrim($line), '>'),
        );

        return trim(StringHelper::truncate(trim($message->subject . "\n" . implode("\n", $own)), self::TEXT_LIMIT));
    }

    /** @return array<string, string> */
    private static function schema(string $locale): array {
        return [
            'level' => 'Ton der Mail, genau einer der Werte: green (Routine, sachlich), yellow (Nachfrage, Ungeduld, Erinnerung, Dringlichkeit), red (Ärger, Beschwerde, Kündigung, Anwalt, Gericht, Frist oder Vollstreckung einer Behörde)',
            'reason' => 'Ein Satz Begründung in der Sprache „' . $locale . '“, ohne Zitat, ohne Namen, ohne Beträge und Nummern',
        ];
    }

    /** Nur der erste Satz, gekürzt: Die Begründung soll keinen Mailtext tragen. */
    private static function sentence(string $reason): ?string {
        $first = preg_split('/(?<=[.!?])\s/u', trim($reason), 2);

        return StringHelper::trimToNull(StringHelper::truncate(is_array($first) ? $first[0] : trim($reason), self::REASON_LIMIT));
    }
}
