<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountKind, MailAccountStatus, MailRight};
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\MailClient\SaveMailAccountRequest;
use App\Models\MailClient\MailAccount;
use App\Models\Platform\User;
use App\Services\Concerns\AssertsValidatedTransition;
use App\Services\Mail\Security\{MailHostGuard, MailHostRejectedException, MailServer};
use App\Services\MailClient\Contracts\{MailProviderAdapter, MailProviderAuthorization};
use App\Services\MailClient\Diagnostics\MailAccountDiagnostics;
use App\Services\MailClient\Dto\ConnectionTestResult;
use App\Services\MailClient\Exceptions\MailProviderException;
use App\Services\MailClient\Lifecycle\MailAccountLifecycle;
use App\Services\MailClient\{MailAccountAccess, MailErrorText, MailProviderRegistry};
use App\Services\MailClient\Send\MailDispatchService;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;

/**
 * Postfächer verbinden (Feature 209, MVP-2035): Liste der eigenen und
 * freigegebenen Konten, Dialoge für persönliche und gemeinsame Postfächer,
 * Verbindungstest, Anmeldung beim Anbieter, Pausieren, Fortsetzen, Trennen;
 * Trennen, Serverwechsel und Löschen über {@see MailAccountLifecycle} (MVP-2045).
 *
 * Verwaltet wird nur über die Mitgliedschaft (`MailRight::Manage`), ohne
 * Admin-Durchgriff; wer nicht Mitglied ist, bekommt 404. Statuswechsel laufen
 * unter Sperre entlang {@see MailAccountStatus::allowedTransitions()}.
 * Passwort und Tokens gehen nie zurück ins Formular, ins Journal oder in eine
 * Meldung.
 */
class MailAccountController extends Controller {
    use AssertsValidatedTransition;
    use ResolvesCurrentOrganization;

    /** Flash-Schlüssel: Konto, dessen Anmeldung beim Anbieter nach dem Anlegen ansteht. */
    public const string AUTHORIZE_FLASH = 'mailclient_authorize';

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailProviderRegistry $providers,
        private readonly MailHostGuard $hostGuard,
        private readonly MailAccountLifecycle $lifecycle,
        private readonly MailDispatchService $dispatches,
    ) {}

    public function index(): View {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        $available = $this->providers->available($this->currentOrganization());

        // Verwalter ohne Leserecht sehen ihr Konto hier trotzdem (Rechte getrennt, MVP-2034).
        $manageable = $this->access->accounts($user, MailRight::Manage);
        $accounts = MailAccount::query()->withoutGlobalScopes()
            ->where(static function (Builder $query) use ($user): void {
                $query->where(static fn (Builder $q): Builder => $q->accessibleTo($user, MailRight::Read))
                    ->orWhere(static fn (Builder $q): Builder => $q->accessibleTo($user, MailRight::Manage));
            })
            ->orderBy('kind')->orderBy('name')->orderBy('id')
            ->paginate(25)->withQueryString();

        // Anmeldeknöpfe für alle verwalteten Konten, damit der Hinweis nach dem Anlegen auch auf Folgeseiten greift.
        $authorize = [];
        foreach ($manageable as $account) {
            $adapter = $available[$account->provider] ?? null;
            if ($adapter instanceof MailProviderAuthorization
                && in_array($account->status, [MailAccountStatus::Pending, MailAccountStatus::AuthFailed], true)) {
                $authorize[$account->id] = $adapter->authorizationStartUrl($account);
            }
        }

        $errorTexts = [];
        foreach ($accounts as $account) {
            if ($account->last_sync_error !== null) {
                $errorTexts[$account->id] = MailErrorText::forSync($account->last_sync_error);
            }
        }

        $creatable = [];
        $labels = array_map(static fn (MailProviderAdapter $adapter): string => $adapter->label(), $available);
        if ($labels !== [] && Gate::allows('create', MailAccount::class)) {
            $creatable[MailAccountKind::Personal->value] = $labels;
        }
        if ($labels !== [] && Gate::allows('createShared', MailAccount::class)) {
            $creatable[MailAccountKind::Shared->value] = $labels;
        }

        $pendingSqid = session(self::AUTHORIZE_FLASH);
        $highlight = $manageable->first(static fn (MailAccount $account): bool => $account->sqid === $pendingSqid && isset($authorize[$account->id]));

        return view('mailclient.accounts.index', [
            'accounts' => $accounts,
            'providerLabels' => $labels,
            'manageable' => array_fill_keys($manageable->modelKeys(), true),
            'authorize' => $authorize,
            'errorTexts' => $errorTexts,
            'creatable' => $creatable,
            'noProviders' => $labels === [] && Gate::allows('create', MailAccount::class),
            'highlight' => $highlight,
            'diagnosticsOverview' => Gate::allows('viewDiagnostics', MailAccount::class),
        ]);
    }

    /** Dialog: `?kind=personal|shared&provider=<Schlüssel>`; der Anbieter steht fest, damit nur seine Felder erscheinen. */
    public function create(Request $request): View {
        $kind = MailAccountKind::tryFrom($request->string('kind')->toString()) ?? MailAccountKind::Personal;
        Gate::authorize($kind === MailAccountKind::Shared ? 'createShared' : 'create', MailAccount::class);

        $adapter = $this->providers->available($this->currentOrganization())[$request->string('provider')->toString()] ?? null;
        abort_if($adapter === null, 404);

        $account = new MailAccount([
            'kind' => $kind,
            'provider' => $adapter->key(),
            'initial_sync_days' => SaveMailAccountRequest::DEFAULT_SYNC_DAYS,
            'imap_port' => 993,
            'imap_encryption' => MailServer::SSL,
            'smtp_port' => 587,
            'smtp_encryption' => MailServer::TLS,
        ]);

        return $this->formDialog($account, $adapter);
    }

    public function store(SaveMailAccountRequest $request): RedirectResponse {
        $user = $this->authUser();
        $organization = $this->currentOrganization();
        // Die erste Mitgliedschaft verlangt, dass die Person dieser Organisation angehört.
        abort_unless((int) $user->organization_id === (int) $organization->id, 403);
        $adapter = $request->adapter();
        abort_if($adapter === null, 422);
        $kind = $request->kind();

        $account = new MailAccount();
        $account->forceFill([
            'organization_id' => $organization->id,
            'kind' => $kind,
            'provider' => $adapter->key(),
            'owner_user_id' => $kind === MailAccountKind::Personal ? $user->id : null,
            'status' => MailAccountStatus::Pending,
            // Persönliche Konten beim Anbieter erfahren ihre Adresse erst mit der Anmeldung.
            'email_address' => '',
            'is_private_network_allowed' => false,
            'created_by' => $user->id,
        ]);
        $account->forceFill($this->settings($request, $account, $user));
        DB::transaction(static fn (): bool => $account->save());

        if (! $adapter instanceof MailProviderAuthorization) {
            return redirect()->toList('mailclient.accounts.index')->with('success', __('mailclient_accounts.flash.created', ['name' => $account->name]));
        }

        return redirect()->toList('mailclient.accounts.index')
            ->with('success', __('mailclient_accounts.flash.created_authorize', ['name' => $account->name]))
            ->with(self::AUTHORIZE_FLASH, $account->sqid);
    }

    public function edit(MailAccount $account): View {
        Gate::authorize('update', $account);

        return $this->formDialog($account, $this->providers->forAccount($account));
    }

    public function update(SaveMailAccountRequest $request, MailAccount $account): RedirectResponse {
        if ($request->adapter() === null) {
            throw ValidationException::withMessages(['provider' => __('mailclient_accounts.error.provider')]);
        }
        $user = $this->authUser();
        $attributes = $this->settings($request, $account, $user);
        $authorizing = $request->adapter() instanceof MailProviderAuthorization;

        [$flash, $otherMailbox] = DB::transaction(function () use ($account, $attributes, $authorizing, $user): array {
            $locked = $this->lockedAccount($account);
            // Die Anmeldung gilt dem bestätigten Postfach; eine neue Adresse braucht eine neue Anmeldung.
            $mailboxChanged = $authorizing && isset($attributes['email_address']) && $attributes['email_address'] !== mb_strtolower((string) $locked->email_address);
            // Ein anderes Postfach darf den Abgleichstand des alten nicht weiterführen (MVP-2045).
            $serverChanged = MailAccountLifecycle::serverChanged($locked, $attributes);
            $locked->forceFill($attributes);
            if ($serverChanged) {
                $this->lifecycle->switchServerLocked($locked, $user);
            }
            if ($mailboxChanged) {
                $this->lifecycle->purgeCache($locked);
                $locked->forceFill(['graph_mailbox_address' => null, 'oauth_access_token' => null, 'oauth_refresh_token' => null, 'oauth_expires_at' => null]);
                if ($locked->status !== MailAccountStatus::AuthFailed && $locked->status->canTransitionTo(MailAccountStatus::AuthFailed)) {
                    $locked->forceFill(['status' => MailAccountStatus::AuthFailed]);
                    $locked->record(MailAccountEventKind::AuthFailed, ['error' => 'mailbox_changed'], $user);
                }
            }
            $reconnect = $locked->status === MailAccountStatus::Disconnected;
            if ($reconnect) {
                $this->assertValidatedTransition($locked->status, MailAccountStatus::Pending, 'mailclient_accounts.error.invalid_transition');
                $locked->forceFill(['status' => MailAccountStatus::Pending, 'disconnected_at' => null]);
            }
            $locked->save();

            return [match (true) {
                $serverChanged => 'mailclient_accounts.flash.server_changed',
                $reconnect => 'mailclient_accounts.flash.reconnected',
                default => 'mailclient_accounts.flash.saved',
            }, $serverChanged || $mailboxChanged];
        });
        if ($otherMailbox) {
            // Gesendet-Kopien des alten Postfachs dürfen nicht im neuen landen.
            $this->dispatches->closeForAccount($account, MailAccountLifecycle::CANCEL_DISCONNECTED);
        }

        return redirect()->toList('mailclient.accounts.index')->with('success', __($flash, ['name' => (string) $attributes['name']]));
    }

    /**
     * Verbindungstest: Erfolg macht ein neues oder abgewiesenes Konto aktiv,
     * eine abgelehnte Anmeldung setzt „Anmeldung nötig“. Andere Fehler ändern
     * den Status nicht; die Meldung nennt nur den übersetzten Code. Jeder
     * Fehlschlag steht im Journal, nur mit Code (MVP-2045).
     */
    public function test(MailAccount $account): RedirectResponse {
        Gate::authorize('update', $account);
        $user = $this->authUser();
        $name = ['name' => $account->name];
        $back = redirect()->toList('mailclient.accounts.index');

        $adapter = $this->providers->forAccount($account);
        if ($adapter === null) {
            $account->record(MailAccountEventKind::TestFailed, ['error' => 'provider_unavailable'], $user);

            return $back->with('error', __('mailclient_accounts.flash.test_failed', $name + ['reason' => __('mailclient_accounts.test_error.provider_unavailable')]));
        }
        if ($account->status === MailAccountStatus::Disconnected) {
            return $back->with('warning', __('mailclient_accounts.flash.test_disconnected', $name));
        }
        if ($adapter instanceof MailProviderAuthorization && $account->status === MailAccountStatus::Pending) {
            return $back->with('info', __('mailclient_accounts.flash.test_needs_authorization', $name));
        }

        $result = self::probe($adapter, $account);
        if ($result->ok) {
            $activated = $this->recordTest($account, $user, MailAccountStatus::Active, [MailAccountStatus::Pending, MailAccountStatus::AuthFailed], MailAccountEventKind::Connected, ['provider' => (string) $account->provider]);

            return $back->with('success', __($activated ? 'mailclient_accounts.flash.test_ok_activated' : 'mailclient_accounts.flash.test_ok', $name));
        }

        $code = $result->errorCode ?? 'unknown';
        $recorded = $code === 'auth'
            && $this->recordTest($account, $user, MailAccountStatus::AuthFailed, [MailAccountStatus::Pending, MailAccountStatus::Active], MailAccountEventKind::AuthFailed, ['error' => 'auth']);
        if (! $recorded) {
            // Ein Adapter kann Servertext im Code tragen; ins Journal nur die bekannte Form.
            $account->record(MailAccountEventKind::TestFailed, ['error' => MailAccountDiagnostics::safeCode($code)], $user);
        }

        return $back->with('error', __('mailclient_accounts.flash.test_failed', $name + ['reason' => MailErrorText::forTest($code)]));
    }

    public function pause(MailAccount $account): RedirectResponse {
        Gate::authorize('update', $account);
        $this->changeStatus($account, MailAccountStatus::Paused, [MailAccountStatus::Active, MailAccountStatus::AuthFailed], ['paused_at' => now()], MailAccountEventKind::Paused);

        return redirect()->toList('mailclient.accounts.index')->with('success', __('mailclient_accounts.flash.paused', ['name' => $account->name]));
    }

    /** Nur ein pausiertes Konto; „Anmeldung nötig“ wird erst durch Test oder Anmeldung wieder aktiv. */
    public function resume(MailAccount $account): RedirectResponse {
        Gate::authorize('update', $account);
        $this->changeStatus($account, MailAccountStatus::Active, [MailAccountStatus::Paused], ['paused_at' => null], MailAccountEventKind::Resumed);

        return redirect()->toList('mailclient.accounts.index')->with('success', __('mailclient_accounts.flash.resumed', ['name' => $account->name]));
    }

    /** Trennen stoppt Abgleich und Versand und löscht Passwort und Tokens; Ordner und Nachrichten bleiben bis zur Aufbewahrungsgrenze. */
    public function disconnect(MailAccount $account): RedirectResponse {
        Gate::authorize('update', $account);
        if (! $this->lifecycle->disconnect($account, $this->authUser())) {
            throw ValidationException::withMessages(['status' => __('mailclient_accounts.error.invalid_transition', ['from' => $account->status->label(), 'to' => MailAccountStatus::Disconnected->label()])]);
        }

        return redirect()->toList('mailclient.accounts.index')->with('success', __('mailclient_accounts.flash.disconnected', ['name' => $account->name]));
    }

    /** Endgültig löschen: nur getrennte Konten; in die Fachakte übernommene Mails bleiben dort. */
    public function destroy(MailAccount $account): RedirectResponse {
        Gate::authorize('update', $account);
        $this->lifecycle->delete($account);

        return redirect()->toList('mailclient.accounts.index')->with('success', __('mailclient_accounts.flash.deleted', ['name' => $account->name]));
    }

    private function formDialog(MailAccount $account, ?MailProviderAdapter $adapter): View {
        $server = SaveMailAccountRequest::usesServerFields($adapter);

        return view('mailclient.accounts._form_dialog', [
            'account' => $account,
            'providerLabel' => $adapter?->label(),
            'available' => $adapter !== null,
            'server' => $server,
            'passwordRequired' => $server && (! $account->exists || $account->status === MailAccountStatus::Disconnected || $account->password === null),
            'canAllowPrivateNetwork' => $server && $this->mayAllowPrivateNetwork($this->authUser()),
            'encryptions' => SaveMailAccountRequest::ENCRYPTIONS,
            'syncDays' => SaveMailAccountRequest::SYNC_DAYS,
        ]);
    }

    /**
     * Formularwerte als Attribute. Beide Server prüft der Netzschutz ohne DNS,
     * bevor etwas gespeichert wird; ein leeres Passwort fehlt im Ergebnis.
     *
     * @return array<string, mixed>
     */
    private function settings(SaveMailAccountRequest $request, MailAccount $account, User $user): array {
        $data = $request->validated();
        $attributes = [
            'name' => trim((string) $data['name']),
            'initial_sync_days' => (int) $data['initial_sync_days'],
            'updated_by' => $user->id,
        ];
        if (isset($data['email_address'])) {
            $attributes['email_address'] = mb_strtolower(trim((string) $data['email_address']));
        }
        if (! $request->needsServer()) {
            return $attributes;
        }

        $attributes += [
            'display_name' => StringHelper::trimToNull($data['display_name'] ?? null),
            'username' => trim((string) $data['username']),
            'imap_host' => trim((string) $data['imap_host']),
            'imap_port' => (int) $data['imap_port'],
            'imap_encryption' => (string) $data['imap_encryption'],
            'smtp_host' => trim((string) $data['smtp_host']),
            'smtp_port' => (int) $data['smtp_port'],
            'smtp_encryption' => (string) $data['smtp_encryption'],
            // Nur Org-Admins und nur mit Betreiberfreigabe; sonst bleibt der Bestand, ein mitgesendeter Wert wirkt nicht.
            'is_private_network_allowed' => $this->mayAllowPrivateNetwork($user) && $request->has('is_private_network_allowed')
                ? $request->boolean('is_private_network_allowed')
                : (bool) $account->is_private_network_allowed,
        ];
        $password = $data['password'] ?? null;
        if (is_string($password) && trim($password) !== '') {
            $attributes['password'] = $password;
        }

        $this->assertServersStorable((clone $account)->forceFill($attributes), $user);
        // Das gespeicherte Passwort geht nie ungefragt an einen anderen Server: sonst könnte es ein Mitverwalter umleiten.
        if ($account->exists && ! isset($attributes['password']) && MailAccountLifecycle::hostChanged($account, $attributes)) {
            throw ValidationException::withMessages(['password' => __('mailclient_accounts.error.password_for_new_server')]);
        }

        return $attributes;
    }

    /** @throws ValidationException am Feld `imap_*` bzw. `smtp_*`, das der Netzschutz nennt */
    private function assertServersStorable(MailAccount $candidate, User $user): void {
        $servers = [
            'imap' => new MailServer((string) $candidate->imap_host, (int) $candidate->imap_port, (string) $candidate->imap_encryption, $candidate->allowsPrivateNetwork()),
            'smtp' => new MailServer((string) $candidate->smtp_host, (int) $candidate->smtp_port, (string) $candidate->smtp_encryption, $candidate->allowsPrivateNetwork()),
        ];
        foreach ($servers as $prefix => $server) {
            try {
                $this->hostGuard->assertStorable($server);
            } catch (MailHostRejectedException $e) {
                $message = $e->getMessage();
                // Der Hinweis auf die Freigabe hilft nur, wer sie setzen darf.
                if (! $this->mayAllowPrivateNetwork($user) && str_contains($message, (string) __('mail.field.private_network'))) {
                    $message .= ' ' . __('mailclient_accounts.error.private_network_admin_only');
                }

                throw ValidationException::withMessages([$prefix . '_' . $e->field => $message]);
            }
        }
    }

    /** Dieselbe Schranke wie die Verwaltung ({@see \App\Http\Controllers\Concerns\AuthorizesOrganizationManagement::admin()}), dazu die Betreiberfreigabe. */
    private function mayAllowPrivateNetwork(User $user): bool {
        return (bool) config('plugins.allow_private_network_opt_in', true) && $user->isAdmin() && $user->organization_id !== null;
    }

    /**
     * Statuswechsel unter Sperre mit Journal.
     *
     * @param  list<MailAccountStatus>|null  $from  erlaubte Ausgangszustände; null = alle, die der Statusvertrag zulässt
     * @param  array<string, mixed>  $attributes
     */
    private function changeStatus(MailAccount $account, MailAccountStatus $to, ?array $from, array $attributes, MailAccountEventKind $event): void {
        $user = $this->authUser();
        DB::transaction(function () use ($account, $to, $from, $attributes, $event, $user): void {
            $locked = $this->lockedAccount($account);
            if ($from !== null && ! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['status' => __('mailclient_accounts.error.invalid_transition', ['from' => $locked->status->label(), 'to' => $to->label()])]);
            }
            $this->assertValidatedTransition($locked->status, $to, 'mailclient_accounts.error.invalid_transition');
            $locked->forceFill([...$attributes, 'status' => $to, 'updated_by' => $user->id])->save();
            $locked->record($event, [], $user);
        });
    }

    /**
     * Folge eines Verbindungstests: Wechsel nur aus den genannten Zuständen und
     * nur, wenn er unter der Sperre noch erlaubt ist (der Abgleich kann
     * gleichzeitig „Anmeldung nötig“ setzen).
     *
     * @param  list<MailAccountStatus>  $from
     * @param  array<string, mixed>  $payload
     */
    private function recordTest(MailAccount $account, User $user, MailAccountStatus $to, array $from, MailAccountEventKind $event, array $payload): bool {
        return DB::transaction(function () use ($account, $user, $to, $from, $event, $payload): bool {
            $locked = $this->lockedAccount($account);
            if (! in_array($locked->status, $from, true) || ! $locked->status->canTransitionTo($to)) {
                return false;
            }
            $locked->forceFill(['status' => $to, 'updated_by' => $user->id]);
            if ($to === MailAccountStatus::Active) {
                $locked->forceFill(['consecutive_failures' => 0, 'last_sync_error' => null]);
            }
            $locked->save();
            $locked->record($event, $payload, $user);

            return true;
        });
    }

    private function lockedAccount(MailAccount $account): MailAccount {
        return MailAccount::query()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
    }

    /** Erwartbare Fehler kommen im Ergebnis; Ausnahmen des Adapters werden zu ihrem Code. */
    private static function probe(MailProviderAdapter $adapter, MailAccount $account): ConnectionTestResult {
        try {
            return $adapter->testConnection($account);
        } catch (MailHostRejectedException) {
            return new ConnectionTestResult(false, 'host_rejected');
        } catch (MailProviderException $e) {
            return new ConnectionTestResult(false, $e->errorCode());
        }
    }
}
