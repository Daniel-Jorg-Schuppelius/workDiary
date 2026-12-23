<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SaveMailAccountRequest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Requests\MailClient;

use App\Enums\MailClient\{MailAccountKind, MailAccountStatus};
use App\Http\Requests\BaseFormRequest;
use App\Models\MailClient\MailAccount;
use App\Models\Platform\Organization;
use App\Services\Mail\Security\MailServer;
use App\Services\MailClient\Contracts\{MailProviderAdapter, MailProviderAuthorization};
use App\Services\MailClient\MailProviderRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Postfach anlegen oder bearbeiten (Feature 209, MVP-2035). Die Felder hängen
 * am Anbieter: Ein Adapter mit {@see MailProviderAuthorization} meldet sich
 * beim Anbieter an und kommt ohne Serverfelder aus; alle anderen (IMAP/SMTP)
 * brauchen Absender, Anmeldung und beide Server. Beim Bearbeiten stehen Art
 * und Anbieter fest; ein leeres Passwort lässt das gespeicherte stehen.
 */
final class SaveMailAccountRequest extends BaseFormRequest {
    /** @var list<int> Tage, die der erste Abruf zurückreicht. */
    public const array SYNC_DAYS = [7, 30, 90, 365];

    public const int DEFAULT_SYNC_DAYS = 30;

    /** @var list<string> Klartext (`none`) gibt es im Mailclient nicht. */
    public const array ENCRYPTIONS = [MailServer::SSL, MailServer::TLS];

    private ?MailProviderAdapter $adapter = null;

    private bool $adapterResolved = false;

    /** Server- und Anmeldefelder braucht jeder Anbieter ohne Anmeldung beim Anbieter. */
    public static function usesServerFields(?MailProviderAdapter $adapter): bool {
        return $adapter !== null && ! $adapter instanceof MailProviderAuthorization;
    }

    /** Wirft selbst, damit ein Konto ohne Mitgliedschaft 404 ergibt und nicht 403. */
    public function authorize(): bool {
        $account = $this->account();
        if ($account !== null) {
            Gate::authorize('update', $account);
        } else {
            Gate::authorize($this->kind() === MailAccountKind::Shared ? 'createShared' : 'create', MailAccount::class);
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array {
        $account = $this->account();
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'initial_sync_days' => ['required', 'integer', Rule::in(self::SYNC_DAYS)],
        ];
        if ($account === null) {
            $rules['kind'] = ['required', Rule::enum(MailAccountKind::class)];
            $rules['provider'] = ['required', 'string', Rule::in(array_keys(app(MailProviderRegistry::class)->available($this->organization())))];
        }

        if ($this->needsServer()) {
            // Ein getrenntes Konto hat kein Passwort mehr: Neu verbinden verlangt es wieder.
            $passwordRequired = $account === null || $account->status === MailAccountStatus::Disconnected || $account->password === null;

            return $rules + [
                'email_address' => ['required', 'email', 'max:320'],
                'display_name' => ['nullable', 'string', 'max:255'],
                'username' => ['required', 'string', 'max:255'],
                'password' => [$passwordRequired ? 'required' : 'nullable', 'string', 'max:1000'],
                'imap_host' => ['required', 'string', 'max:255'],
                'imap_port' => ['required', 'integer', 'min:1', 'max:65535'],
                'imap_encryption' => ['required', Rule::in(self::ENCRYPTIONS)],
                'smtp_host' => ['required', 'string', 'max:255'],
                'smtp_port' => ['required', 'integer', 'min:1', 'max:65535'],
                'smtp_encryption' => ['required', Rule::in(self::ENCRYPTIONS)],
                'is_private_network_allowed' => ['nullable', 'boolean'],
            ];
        }

        // Ein gemeinsames Postfach beim Anbieter nennt seine Adresse; die persönliche kommt mit der Anmeldung.
        if ($this->kind() === MailAccountKind::Shared && $this->adapter() !== null) {
            $rules['email_address'] = ['required', 'email', 'max:320'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array {
        return [
            'provider.required' => (string) __('mailclient_accounts.error.provider'),
            'provider.in' => (string) __('mailclient_accounts.error.provider'),
        ];
    }

    /** Konto aus der Route beim Bearbeiten, sonst null. */
    public function account(): ?MailAccount {
        $account = $this->route('account');

        return $account instanceof MailAccount ? $account : null;
    }

    public function kind(): MailAccountKind {
        $kind = $this->input('kind');

        return $this->account()->kind ?? (is_string($kind) ? MailAccountKind::tryFrom($kind) : null) ?? MailAccountKind::Personal;
    }

    /** Anbieter des Kontos bzw. der Auswahl; null = unbekannt oder für die Organisation abgeschaltet. */
    public function adapter(): ?MailProviderAdapter {
        if (! $this->adapterResolved) {
            $registry = app(MailProviderRegistry::class);
            $account = $this->account();
            $provider = $this->input('provider');
            $this->adapter = $account !== null
                ? $registry->forAccount($account)
                : (is_string($provider) ? ($registry->available($this->organization())[$provider] ?? null) : null);
            $this->adapterResolved = true;
        }

        return $this->adapter;
    }

    public function needsServer(): bool {
        return self::usesServerFields($this->adapter());
    }

    private function organization(): ?Organization {
        $organization = app()->bound('currentOrganization') ? app('currentOrganization') : null;

        return $organization instanceof Organization ? $organization : null;
    }
}
