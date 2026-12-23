<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WebInquiryMailer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Sales\WebInquiry;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Mail\CommunicationNoteReplyMail;
use App\Models\Invoicing\TextBlock;
use App\Models\Platform\Organization;
use App\Models\Sales\{Lead, WebInquiryForm};
use App\Services\DocumentDesign\IssuerIdentity;
use App\Services\Invoicing\TextBlocks\{DocumentTexts, TextBlockCatalog, TextPlaceholders};
use App\Support\DocumentLocale;
use CommonToolkit\Helper\Data\{CryptoHelper, EmailHelper, WebLinkHelper};
use Illuminate\Support\Facades\{Mail, RateLimiter};
use Illuminate\Support\Str;

/**
 * Mails der Website-Anfrage (Feature 219, MVP-2074): Eingangsbestätigung und
 * Absage, beide aus Textbausteinen. Die Bestätigung geht ohne menschliche
 * Prüfung an eine beliebige eingetragene Adresse — sie nennt deshalb nichts,
 * was der Absender eingegeben hat (kein Spam-Relais), und geht je Adresse nur
 * begrenzt oft hinaus.
 */
final class WebInquiryMailer {
    /** Bestätigungen je Postfach und Tag. */
    public const int CONFIRMATIONS_PER_DAY = 2;

    /** Bestätigungen je Formular und Tag: Fremde Adressen sollen nicht in Mengen Post von uns bekommen. */
    public const int CONFIRMATIONS_PER_FORM_DAY = 100;

    public function __construct(
        private readonly TextBlockCatalog $catalog,
        private readonly DocumentTexts $texts,
    ) {}

    /** Eingangsbestätigung; false, wenn keine hinausging (Adresse ungültig oder Grenze erreicht). */
    public function confirm(WebInquiryForm $form, Lead $lead): bool {
        $email = mb_strtolower(trim((string) $lead->email));
        if (! EmailHelper::isEmail($email)) {
            return false;
        }
        // Je Postfach: `name+1@`, `name+2@` (und Punkte bei Gmail) landen im selben.
        $key = 'web-inquiry-confirm:' . CryptoHelper::hash(EmailHelper::normalize($email, EmailHelper::isGmailAddress($email), removeSubaddress: true));
        $formKey = 'web-inquiry-confirm:form:' . $form->id;
        if (RateLimiter::tooManyAttempts($key, self::CONFIRMATIONS_PER_DAY) || RateLimiter::tooManyAttempts($formKey, self::CONFIRMATIONS_PER_FORM_DAY)) {
            return false;
        }
        RateLimiter::hit($key, 86400);
        RateLimiter::hit($formKey, 86400);

        $organization = Organization::query()->withoutGlobalScopes()->find($form->organization_id);
        $locale = DocumentLocale::for(null, $organization);
        [$subject, $body] = DocumentLocale::run($locale, function () use ($form, $organization, $locale): array {
            $values = ['company_name' => IssuerIdentity::for($organization)['name'], 'form_name' => $form->name];
            $text = $this->chosenText($form->confirmation_text_block_id, $form, TextBlockDocument::WebInquiryConfirmation, $locale, $organization)
                ?? (string) __('web_inquiry.mail.confirmation_body');

            return [
                (string) __('web_inquiry.mail.confirmation_subject', ['company' => $values['company_name']]),
                TextPlaceholders::fill($text, $values),
            ];
        });
        Mail::to($email)->queue(new CommunicationNoteReplyMail($subject, $body, self::messageId(), null));

        return true;
    }

    /**
     * Vorbelegung des Absage-Dialogs: Betreff, Text aus dem Baustein des
     * Formulars (sonst dem Standardbaustein, sonst der eingebauten Vorlage)
     * und die übrigen Bausteine zur Auswahl.
     *
     * @return array{to: string, subject: string, body: string, options: list<array{key: string, name: string, text: string}>}
     */
    public function declineDraft(Lead $lead): array {
        $organization = Organization::query()->withoutGlobalScopes()->find($lead->organization_id);
        $form = $lead->web_inquiry_form_id !== null
            ? WebInquiryForm::query()->withoutGlobalScopes()->where('organization_id', $lead->organization_id)->find($lead->web_inquiry_form_id)
            : null;
        $locale = DocumentLocale::for(null, $organization);

        return DocumentLocale::run($locale, function () use ($lead, $form, $organization, $locale): array {
            $company = IssuerIdentity::for($organization)['name'];
            $values = [
                'salutation' => TextPlaceholders::salutation(null, [
                    'salutation' => $lead->contact_salutation?->value,
                    'title' => $lead->contact_title,
                    'last_name' => $lead->contact_last_name,
                    'name' => $lead->contact_name,
                ]),
                'contact_name' => (string) $lead->contact_name,
                'company_name' => $company,
                'form_name' => (string) $form?->name,
            ];
            $mail = $this->texts->mailFrom((int) $lead->organization_id, TextBlockDocument::WebInquiryDecline, TextBlockSlot::Mail, $locale, $organization?->locale, static fn (): array => $values);
            $chosen = $form !== null ? $this->chosenText($form->decline_text_block_id, $form, TextBlockDocument::WebInquiryDecline, $locale, $organization, fallbackToDefault: false) : null;
            $text = $chosen ?? ($mail['default'] !== '' ? $mail['default'] : (string) __('web_inquiry.mail.decline_body'));

            return [
                'to' => (string) $lead->email,
                'subject' => (string) __('web_inquiry.mail.decline_subject', ['company' => $company]),
                'body' => TextPlaceholders::fill($text, $values, keepOpen: true),
                'options' => $mail['options'],
            ];
        });
    }

    /** Absage senden (Text aus dem Dialog, von einer Person geprüft). */
    public function sendDecline(string $to, string $subject, string $body): string {
        $messageId = self::messageId();
        Mail::to($to)->send(new CommunicationNoteReplyMail($subject, $body, $messageId, null));

        return $messageId;
    }

    /**
     * Text des am Formular gewählten Bausteins (nur aktiv, gemeinsam, der
     * Organisation und der Belegart), sonst der Standard der Belegart.
     */
    private function chosenText(?int $blockId, WebInquiryForm $form, TextBlockDocument $kind, string $locale, ?Organization $organization, bool $fallbackToDefault = true): ?string {
        $block = $blockId !== null
            ? TextBlock::query()->withoutGlobalScopes()
                ->where('organization_id', $form->organization_id)
                ->whereNull('owner_user_id')
                ->where('is_active', true)
                ->find($blockId)
            : null;
        if ($block instanceof TextBlock && $block->appliesTo($kind)) {
            $text = $block->textFor($locale, $organization?->locale);
            if ($text !== null) {
                return $text;
            }
        }
        if (! $fallbackToDefault) {
            return null;
        }

        return $this->catalog->defaultText($this->catalog->for((int) $form->organization_id, $kind, TextBlockSlot::Mail), TextBlockSlot::Mail, $locale, $organization?->locale);
    }

    private static function messageId(): string {
        return Str::uuid()->toString() . '@' . (WebLinkHelper::getHost((string) config('app.url')) ?? 'workdiary.local');
    }
}
