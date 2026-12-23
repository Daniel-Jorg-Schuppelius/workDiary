<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : StoreMailDispatchRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\MailClient;

use App\Http\Requests\BaseFormRequest;
use App\Models\MailClient\MailAccount;
use App\Services\MailClient\Send\MailDispatchService;
use App\Services\MailClient\Team\Dto\{MailHandlingSnapshot, MailSendCheck};
use App\Support\Tz;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Senden aus dem Verfassen-Dialog (Feature 209, MVP-2041). Den Entwurf
 * prüft der Controller: Ein Doppelklick nach erfolgreichem Versand findet den
 * Auftrag über den Schlüssel, auch wenn der Entwurf schon weg ist.
 *
 * Später senden (MVP-2090): `scheduled_at` in Ortszeit, in der Zukunft und
 * höchstens ein Jahr voraus. `undo` hält den Auftrag die Rückgängig-Frist
 * lang vor der Übergabe zurück.
 */
final class StoreMailDispatchRequest extends BaseFormRequest {
    public function authorize(): bool {
        Gate::authorize('viewAny', MailAccount::class);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        return [
            'version' => ['required', 'integer', 'min:1'],
            // Ein Schlüssel je geöffnetem Dialog (UUID); er macht einen zweiten Klick wirkungslos.
            'idempotency_key' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]{16,64}$/'],
            MailHandlingSnapshot::FIELD => ['nullable', 'string', 'max:512'],
            MailSendCheck::ACK_FIELD => ['nullable', 'string', 'max:128'],
            'scheduled_at' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s,Y-m-d H:i,Y-m-d H:i:s'],
            'undo' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void {
        $validator->after(function (Validator $validator): void {
            $at = $validator->errors()->has('scheduled_at') ? null : $this->scheduledAtFrom($this->input('scheduled_at'));
            if ($at === null) {
                return;
            }
            if (! $at->isFuture()) {
                $validator->errors()->add('scheduled_at', (string) __('mailclient_send.error.scheduled_past'));
            } elseif ($at->greaterThan(CarbonImmutable::now()->addYear())) {
                $validator->errors()->add('scheduled_at', (string) __('mailclient_send.error.scheduled_far'));
            }
        });
    }

    /** Termin der Übergabe: geplant, sonst die Rückgängig-Frist, sonst sofort (null). */
    public function scheduledAt(): ?CarbonImmutable {
        return $this->scheduledAtFrom($this->validated('scheduled_at'))
            ?? ($this->boolean('undo') ? CarbonImmutable::now()->addSeconds(MailDispatchService::UNDO_SECONDS) : null);
    }

    private function scheduledAtFrom(mixed $value): ?CarbonImmutable {
        $utc = is_string($value) ? Tz::toUtcString($value) : null;

        return $utc !== null ? CarbonImmutable::parse($utc, 'UTC') : null;
    }

    public function clientKey(): string {
        return (string) $this->validated('idempotency_key');
    }

    public function snapshotToken(): ?string {
        $value = $this->validated(MailHandlingSnapshot::FIELD);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function acknowledged(): ?string {
        $value = $this->validated(MailSendCheck::ACK_FIELD);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
