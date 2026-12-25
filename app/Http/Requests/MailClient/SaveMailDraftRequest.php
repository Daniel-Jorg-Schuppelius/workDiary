<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SaveMailDraftRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\MailClient;

use App\Enums\MailClient\{MailDraftMode, MailPriority, MailRight};
use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\DecodesSqidInputs;
use App\Models\MailClient\{MailAccount, MailAttachment, MailDraft, MailMessage};
use App\Models\Platform\User;
use App\Rules\CleanableRichText;
use App\Services\MailClient\Compose\Exceptions\InvalidMailAddressException;
use App\Services\MailClient\Compose\{MailAddressList, MailDraftService};
use App\Services\MailClient\Dto\MailAddress;
use App\Services\MailClient\MailAccountAccess;
use CommonToolkit\Helper\Data\HTML\{HTMLSanitizer, HTMLSanitizerPolicy};
use CommonToolkit\Helper\Data\{NumberHelper, StringHelper};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\{Rule, Validator};

/**
 * Entwurf speichern (Feature 209, MVP-2040): neu, als Antwort bzw.
 * Weiterleitung oder als neuer Stand. Die Rechte prüft der Request vor der
 * Validierung, damit ein fremder Entwurf 404 ergibt und nicht 422. Adressen
 * kommen als Liste mit Komma oder Semikolon; Zeilenumbrüche in Betreff und
 * Namen werden abgewiesen (Header-Injection).
 *
 * Formatierter Text (MVP-2090) kommt als `body_html` aus dem Editor; der
 * Server bereinigt ihn und leitet `body_text` daraus ab.
 */
final class SaveMailDraftRequest extends BaseFormRequest {
    use DecodesSqidInputs;

    public const array ADDRESS_FIELDS = ['to_addresses', 'cc_addresses', 'bcc_addresses'];

    /** Adresslisten als Text; geprüft wird jede Adresse in {@see self::after()}. */
    private const array ADDRESS_RULES = ['nullable', 'string', 'max:20000'];

    /** @var array<string, class-string> */
    protected array $sqidFields = [
        'account' => MailAccount::class,
        'source_attachments' => MailAttachment::class,
    ];

    /** @var array<string, list<MailAddress>> */
    private array $parsed = [];

    private ?MailAccount $account = null;

    public function authorize(): bool {
        Gate::authorize('viewAny', MailAccount::class);
        $access = app(MailAccountAccess::class);
        $user = $this->authUser();

        $draft = $this->draft();
        if ($draft !== null) {
            abort_unless($access->allowsDraft($user, $draft), 404);

            return true;
        }

        $message = $this->sourceMessage();
        if ($message !== null) {
            abort_unless($access->allowsMessage($user, $message), 404);
            abort_unless($access->allowsMessage($user, $message, MailRight::Edit), 403);
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        $creating = $this->draft() === null;
        $rules = [
            'subject' => ['nullable', 'string', 'max:' . MailDraftService::MAX_SUBJECT_LENGTH, 'not_regex:/[\x00-\x1F\x7F]/'],
            'body_text' => ['nullable', 'string', 'max:' . MailDraftService::MAX_BODY_LENGTH],
            'body_html' => ['nullable', 'string', 'max:' . MailDraftService::MAX_HTML_LENGTH, new CleanableRichText],
            'priority' => ['nullable', Rule::enum(MailPriority::class)],
            'is_read_receipt_requested' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:' . MailDraftService::MAX_ATTACHMENTS],
            'attachments.*' => ['file', 'max:' . intdiv(MailDraftService::maxAttachmentBytes(), 1024)],
            'to_addresses' => self::ADDRESS_RULES,
            'cc_addresses' => self::ADDRESS_RULES,
            'bcc_addresses' => self::ADDRESS_RULES,
        ];
        if (! $creating) {
            $rules['version'] = ['required', 'integer', 'min:1'];
        }
        if ($this->sourceMessage() === null) {
            $rules['account'] = [$creating ? 'required' : 'nullable', 'integer'];
        } elseif ($this->mode() === MailDraftMode::Forward) {
            $rules['source_attachments'] = ['nullable', 'array', 'max:' . MailDraftService::MAX_ATTACHMENTS];
            $rules['source_attachments.*'] = ['nullable', 'integer'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array {
        return [
            'subject.not_regex' => (string) __('mailclient_compose.error.header_injection'),
            'attachments.*.max' => (string) __('mailclient_compose.error.attachment_too_large', ['size' => NumberHelper::formatBytes(MailDraftService::maxAttachmentBytes(), 0)]),
            'attachments.max' => (string) __('mailclient_compose.error.too_many_attachments', ['max' => MailDraftService::MAX_ATTACHMENTS]),
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array {
        return [function (Validator $validator): void {
            $total = 0;
            foreach (self::ADDRESS_FIELDS as $field) {
                if ($validator->errors()->has($field)) {
                    continue;
                }
                try {
                    $this->parsed[$field] = MailAddressList::parse($this->string($field)->toString());
                    $total += count($this->parsed[$field]);
                } catch (InvalidMailAddressException $e) {
                    $validator->errors()->add($field, $e->controlCharacters
                        ? (string) __('mailclient_compose.error.header_injection')
                        : (string) __('mailclient_compose.error.address_invalid', ['address' => (string) $e->token]));
                }
            }
            if ($total > MailDraftService::MAX_RECIPIENTS) {
                $validator->errors()->add('to_addresses', (string) __('mailclient_compose.error.too_many_recipients', ['max' => MailDraftService::MAX_RECIPIENTS]));
            }

            $this->resolveAccount($validator);
        }];
    }

    /** Entwurf aus der Route beim Speichern eines neuen Stands. */
    public function draft(): ?MailDraft {
        $draft = $this->route('draft');

        return $draft instanceof MailDraft ? $draft : null;
    }

    /** Ausgangsnachricht bei Antwort und Weiterleitung. */
    public function sourceMessage(): ?MailMessage {
        $message = $this->route('message');

        return $message instanceof MailMessage ? $message : null;
    }

    public function mode(): MailDraftMode {
        $mode = $this->route('mode');

        return is_string($mode) ? (MailDraftMode::tryFrom($mode) ?? MailDraftMode::New) : MailDraftMode::New;
    }

    /** Gewähltes Postfach mit Bearbeitungsrecht; null = keins gesendet. */
    public function selectedAccount(): ?MailAccount {
        return $this->account;
    }

    /**
     * Nur gesendete Felder, damit ein Teil-Speichern nichts leert.
     *
     * @return array<string, mixed>
     */
    public function draftAttributes(): array {
        $attributes = [];
        foreach (self::ADDRESS_FIELDS as $field) {
            if ($this->has($field)) {
                $attributes[$field] = MailAddressList::toStored($this->parsed[$field] ?? []);
            }
        }
        foreach (['subject', 'body_text'] as $field) {
            if ($this->has($field)) {
                $value = $this->validated($field);
                $attributes[$field] = is_string($value) && $value !== '' ? $value : null;
            }
        }
        if ($this->has('body_html')) {
            $html = (new HTMLSanitizer(HTMLSanitizerPolicy::richText()))->clean((string) $this->validated('body_html'));
            $attributes['body_html'] = $html !== '' ? $html : null;
            $text = StringHelper::htmlToText($html, linkTargets: true, blankLineBetweenParagraphs: true);
            $attributes['body_text'] = $text !== '' ? $text : null;
        }
        if ($this->has('priority')) {
            $attributes['priority'] = MailPriority::tryFrom((string) $this->validated('priority')) ?? MailPriority::Normal;
        }
        if ($this->has('is_read_receipt_requested')) {
            $attributes['is_read_receipt_requested'] = $this->boolean('is_read_receipt_requested');
        }

        return $attributes;
    }

    /** @return list<UploadedFile> */
    public function uploads(): array {
        // Die Regel `attachments.*` hat jedes Element schon als Datei geprüft.
        $files = $this->file('attachments');

        return array_values(is_array($files) ? $files : array_filter([$files]));
    }

    /** @return list<int> */
    public function sourceAttachmentIds(): array {
        $ids = $this->validated('source_attachments', []);

        return array_values(array_filter(array_map(static fn (mixed $id): int => (int) $id, is_array($ids) ? $ids : []), static fn (int $id): bool => $id > 0));
    }

    /**
     * Ein lesbares Konto ohne Bearbeitungsrecht ergibt 403, ein unbekanntes
     * einen Feldfehler. Bestehende Antworten behalten ihr Konto.
     */
    private function resolveAccount(Validator $validator): void {
        $id = $this->validationData()['account'] ?? null;
        if ($validator->errors()->has('account') || $id === null || $id === '' || ($this->draft()->mode ?? MailDraftMode::New) !== MailDraftMode::New) {
            return;
        }
        $account = MailAccount::query()->withoutGlobalScopes()->find((int) $id);
        $access = app(MailAccountAccess::class);
        if ($account === null || ! $access->allows($this->authUser(), $account, MailRight::Read)) {
            $validator->errors()->add('account', (string) __('mailclient_compose.error.account_invalid'));

            return;
        }
        abort_unless($access->allows($this->authUser(), $account, MailRight::Edit), 403);
        $this->account = $account;
    }

    private function authUser(): User {
        $user = $this->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
