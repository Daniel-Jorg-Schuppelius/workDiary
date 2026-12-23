<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StoreMailFilingRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\MailClient;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\DecodesSqidInputs;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\MailClient\{MailAccount, MailAttachment, MailMessage};
use App\Models\Platform\User;
use App\Models\Project\Project;
use App\Services\MailClient\Filing\MailFilingService;
use App\Services\MailClient\MailAccountAccess;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\{Rule, Validator};

/**
 * Übernahme in die Fachakte (MVP-2044). Ohne Leserecht am Postfach antwortet
 * die Route wie bei einer unbekannten Nachricht, noch vor der Prüfung der
 * Eingaben. Ob das Ziel zur Organisation gehört, entscheidet der Controller
 * (fremd ⇒ 404), nicht eine Existenzregel.
 */
final class StoreMailFilingRequest extends BaseFormRequest {
    use DecodesSqidInputs;

    /** Eingabefeld je Zielart, in der Reihenfolge von {@see MailFilingService::TARGETS}. */
    public const array TARGET_FIELDS = [
        'order' => 'order_id',
        'project' => 'project_id',
        'customer' => 'customer_id',
    ];

    public const string STORAGE_NOTE = 'note';

    public const string STORAGE_DOCUMENTS = 'documents';

    /** @var array<string, class-string> */
    protected array $sqidFields = [
        'customer_id' => Customer::class,
        'project_id' => Project::class,
        'order_id' => DiaryEntry::class,
        'attachments' => MailAttachment::class,
    ];

    public function authorize(): bool {
        Gate::authorize('viewAny', MailAccount::class);
        $message = $this->route('message');
        abort_unless(
            $message instanceof MailMessage && $message->remote_deleted_at === null && app(MailAccountAccess::class)->allowsMessage($this->authUser(), $message),
            404,
        );

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'project_id' => ['nullable', 'integer', 'min:1'],
            'order_id' => ['nullable', 'integer', 'min:1'],
            'attachments' => ['nullable', 'array', 'max:' . MailFilingService::MAX_ATTACHMENTS],
            'attachments.*' => ['integer', 'min:1', 'distinct'],
            'storage_target' => ['nullable', Rule::in([self::STORAGE_NOTE, self::STORAGE_DOCUMENTS])],
            'confidential' => ['nullable', 'boolean'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array {
        return [
            static function (Validator $validator): void {
                $data = $validator->getData();
                foreach (self::TARGET_FIELDS as $field) {
                    if (filled($data[$field] ?? null)) {
                        return;
                    }
                }
                $validator->errors()->add('customer_id', (string) __('mailclient_filing.error.target_required'));
            },
        ];
    }

    /**
     * Das genaueste gewählte Ziel: Auftrag vor Projekt vor Kunde.
     *
     * @return array{0: string, 1: int} Zielart und ID
     */
    public function targetChoice(): array {
        $data = $this->validated();
        foreach (self::TARGET_FIELDS as $kind => $field) {
            if (filled($data[$field] ?? null)) {
                return [$kind, (int) $data[$field]];
            }
        }

        return ['customer', 0];
    }

    public function toDocuments(): bool {
        return $this->validated('storage_target') === self::STORAGE_DOCUMENTS;
    }

    private function authUser(): User {
        $user = $this->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
