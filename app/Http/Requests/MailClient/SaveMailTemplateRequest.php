<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SaveMailTemplateRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\MailClient;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Http\Requests\BaseFormRequest;
use App\Models\MailClient\MailAccount;
use App\Models\Platform\User;
use App\Rules\{CleanableRichText, KnownTextPlaceholders};
use App\Services\MailClient\Compose\MailDraftService;
use App\Services\MailClient\Compose\Templates\MailTemplates;
use CommonToolkit\Helper\Data\HTML\{HTMLSanitizer, HTMLSanitizerPolicy};
use CommonToolkit\Helper\Data\NumberHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Mailvorlage speichern (MVP-2090). Der Text kommt als HTML aus dem Editor
 * und wird vor dem Speichern bereinigt; leer nach der Bereinigung gilt als
 * fehlend. Gemeinsam speichern darf nur, wer Textbausteine pflegt.
 */
final class SaveMailTemplateRequest extends BaseFormRequest {
    public function authorize(): bool {
        Gate::authorize('viewAny', MailAccount::class);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'name' => ['required', 'string', 'max:' . MailTemplates::MAX_NAME_LENGTH, 'not_regex:/[\x00-\x1F\x7F]/'],
            'body_html' => ['required', 'string', 'max:' . MailTemplates::MAX_HTML_LENGTH, new CleanableRichText, new KnownTextPlaceholders([TextBlockDocument::Email], TextBlockSlot::Mail)],
            'is_shared' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:' . MailTemplates::MAX_ATTACHMENTS],
            'attachments.*' => ['file', 'max:' . intdiv(MailDraftService::maxAttachmentBytes(), 1024)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array {
        return [
            'attachments.*.max' => (string) __('mailclient_compose.error.attachment_too_large', ['size' => NumberHelper::formatBytes(MailDraftService::maxAttachmentBytes(), 0)]),
            'attachments.max' => (string) __('mailclient_compose.error.too_many_attachments', ['max' => MailTemplates::MAX_ATTACHMENTS]),
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('body_html') && $this->cleanHtml() === '') {
                $validator->errors()->add('body_html', (string) __('mailclient_templates.error.empty'));
            }
            if ($this->shared() && ! $this->authUser()->canManageBilling()) {
                $validator->errors()->add('is_shared', (string) __('mailclient_templates.error.shared_forbidden'));
            }
        }];
    }

    public function cleanHtml(): string {
        return (new HTMLSanitizer(HTMLSanitizerPolicy::richText()))->clean((string) $this->input('body_html'));
    }

    public function shared(): bool {
        return $this->boolean('is_shared');
    }

    /** @return list<UploadedFile> */
    public function uploads(): array {
        $files = $this->file('attachments');

        return array_values(is_array($files) ? $files : array_filter([$files]));
    }

    private function authUser(): User {
        $user = $this->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
