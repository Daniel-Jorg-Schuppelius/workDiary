<?php
/*
 * Created on   : Wed Apr 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : app.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

use APIToolkit\Exceptions\ApiException;
use App\Http\Middleware\{ApplyPortalPreview, AssignRequestId, AuthenticateScim, EnforceMaintenanceMode, EnforcePortalPreview, EnforceSupportImpersonation, EnforceTenantStatus, EnsureNewSystemAccess, EnsureValidLicense, ForcePasswordChange, HandleDatabaseUnavailable, PrepareInstaller, RedirectIfNotInstalled, RememberListUrl, RequireTwoFactorSetup, RequiresFeature, SecurityHeaders, SetLocale, SetOrganizationContext};
use App\Legacy\Http\Middleware\{EnsureLegacyAccess, EnsureLegacyCallcenterAuthenticated, EnsureLegacySupportCustomer, EnsureLegacyWriteAllowed};
use App\Support\DatabaseHealth;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\{Exceptions, Middleware};
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        channels: __DIR__.'/../routes/channels.php',
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function (): void {
            // CVD-Meldekanal (RFC 9116): ohne jeden Gruppen-Stack, damit er
            // auch bei DB-Ausfall, fehlender Installation oder Lockdown
            // erreichbar bleibt — Begründung in routes/well-known.php.
            Route::group([], __DIR__ . '/../routes/well-known.php');
            // SCORM-Inhalts-Host: nur registriert, wenn einer konfiguriert ist.
            \App\Support\Learning\ScormContentRoutes::register();
            // cmi5-LRS (Feature 149): sitzungslos mit eigener CORS-Regel — die AUs
            // laufen auf dem Inhalts-Host oder ganz extern und melden sich per Token.
            Route::middleware('cmi5-lrs')
                ->prefix(\App\Services\Learning\LearningCmi5Runtime::ENDPOINT_PATH)
                ->name('learning.cmi5.lrs.')
                ->group(__DIR__ . '/../routes/cmi5-lrs.php');
            // LTI 1.3 (Feature 149): öffentliche Schlüsselmenge ohne Sitzung.
            Route::middleware('lti')->prefix('lti')->name('learning.lti.')->group(__DIR__ . '/../routes/lti.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/install.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/customer.php');
            Route::middleware('web')->group(__DIR__ . '/../routes/legacy.php');
            // Oeffentliches Hinweisgeber-Meldeportal: eigener schlanker Stack
            // (kein Auth/Org-Context/Locale/2FA), siehe Middleware-Gruppe unten.
            Route::middleware('whistleblowing')->group(__DIR__ . '/../routes/whistleblowing.php');
            // Oeffentlicher Karrierebereich (Feature 068, MVP-437): eigener
            // schlanker Public-Stack (kein Auth/Org-Context/Locale/2FA).
            Route::middleware('careers')->group(__DIR__ . '/../routes/careers.php');
            // Oeffentliches Betroffenen-Selbstmeldeportal (Feature 043,
            // MVP-728): schlanker Public-Stack, Org nur ueber den Portal-Slug.
            Route::middleware('dsar')->group(__DIR__ . '/../routes/dsar.php');
            // SCIM-2.0-Provisioning (Feature 057): sessionlos, Bearer-Token-Auth
            // je Organisation über AuthenticateScim (kein web/api-Gruppen-Stack).
            // Schlanke Sicherheits-Header auch hier (S-62): der SCIM-Stack
            // läuft ohne SecurityHeaders und hatte weder HSTS noch nosniff
            // noch eine Cache-Vorgabe — über die Schnittstelle gehen
            // Verzeichnisdaten.
            Route::middleware(['throttle:scim', \App\Http\Middleware\ScimSecurityHeaders::class, AuthenticateScim::class])
                ->prefix('scim/v2')
                ->group(__DIR__ . '/../routes/scim.php');
            // Oeffentlicher OCI-Punchout-Katalog (Feature 099, MVP-457):
            // sessionloser Public-Stack ohne Cookies/CSRF (Token-basiert).
            Route::middleware('b2b-catalog')->group(__DIR__ . '/../routes/b2b-catalog.php');
            // Shop-Rücksprünge des Einkaufs (MVP-096, MVP-1071): sitzungslos,
            // Begründung in routes/punchout.php.
            Route::middleware('punchout-return')->group(__DIR__ . '/../routes/punchout.php');
            // Online-Zahlung (MVP-1067): Zahlungslink und Webhook ohne Sitzung,
            // Begründung in routes/payments.php.
            Route::middleware('online-payment')->group(__DIR__ . '/../routes/payments.php');
            // Phase 206: Website-Anfragen (Feature 219) — Anfrageformular ohne Sitzung (einbettbar),
            // Aufnahmebogen über den befristeten Link mit eigener anonymer Sitzung.
            Route::middleware('web-inquiry')->group(__DIR__ . '/../routes/web-inquiry.php');
            Route::middleware('lead-intake-form')->group(__DIR__ . '/../routes/lead-intake-form.php');
        },
    )
    // Legacy-Commands liegen ausserhalb des Auto-Discovery-Pfads
    // (app/Console/Commands) und muessen explizit registriert werden —
    // die Admin-Migrations-UI (legacy:import/-plan, legacy:archive) haengt daran.
    ->withCommands([
        __DIR__ . '/../app/Legacy/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // Reverse-Proxy-Betrieb (Feature 096, MVP-443): ohne TrustedProxies
        // wäre Request::ip() die Proxy-IP — Rate-Limits, Security-Log/fail2ban,
        // Geo und Sessions liefen auf einer einzigen Adresse zusammen.
        // TRUSTED_PROXIES: Komma-Liste von IPs/CIDRs oder '*' (LB davor).
        $trustedProxies = (string) env('TRUSTED_PROXIES', '');
        if ($trustedProxies !== '') {
            $middleware->trustProxies(at: $trustedProxies === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $trustedProxies)))));
        }

        // Correlation-ID für alle Requests (041-P0, MVP-053): vor allem
        // anderen, damit auch Fehler in frühen Middlewares eine ID tragen.
        $middleware->prepend(\App\Http\Middleware\MeasureRequest::class);
        $middleware->prepend(AssignRequestId::class);

        // Muss zuerst laufen, damit DB-Ausfälle in StartSession (SESSION_DRIVER=database)
        // und nachgelagerten Middlewares sauber als 503 zurückgegeben werden, ohne dass
        // beim Response-Unwind erneut DB-Schreibversuche stattfinden.
        // PrepareInstaller läuft noch davor: auf einem frischen Clone (ohne APP_KEY)
        // stellt es Schlüssel sowie datei-basierte Session/Cache bereit, bevor
        // EncryptCookies/StartSession greifen.
        $middleware->web(prepend: [
            // Am SCORM-Inhalts-Host antwortet die Anwendung nicht — vor der Sitzung,
            // damit dort nie ein Cookie entsteht (Sicherheitsaudit files-1).
            \App\Http\Middleware\Learning\RejectScormContentHost::class,
            PrepareInstaller::class,
            HandleDatabaseUnavailable::class,
        ]);
        $middleware->api(prepend: [
            \App\Http\Middleware\Learning\RejectScormContentHost::class,
        ]);
        $middleware->web(append: [
            // Treiberunabhängiger Sitzungsschutz (Sicherheitsaudit 2026-09-17,
            // session-1): ein Passwortwechsel entwertet fremde Sitzungen auch
            // dann, wenn der Sitzungsspeicher nicht die Datenbank ist — das
            // Löschen der `sessions`-Zeilen greift dort nicht.
            \Illuminate\Session\Middleware\AuthenticateSession::class,
            // Temporäre IP-Sperre (MVP-450): nur ohne Anmeldung, Standard aus.
            \App\Http\Middleware\BlockBannedIp::class,
            RedirectIfNotInstalled::class,
            EnsureValidLicense::class,
            SecurityHeaders::class,
            // SetOrganizationContext vor SetLocale: damit Locales::current() die
            // Organisations-Sprache (currentOrganization) auflösen kann.
            SetOrganizationContext::class,
            SetLocale::class,
            // Anmelderichtlinie der Organisation (Feature 205): Zeitfenster,
            // Netze/Geräte, Notaus und Passkey-Pflicht je Anfrage — nach der
            // Organisation (Richtlinie) und der Sprache (Meldung).
            \App\Http\Middleware\EnforceLoginPolicy::class,
            ForcePasswordChange::class,
            RequireTwoFactorSetup::class,
            // Standardfilter einer Liste (gespeicherte Filter, „Standard für diesen Bereich“).
            \App\Http\Middleware\ApplyDefaultFilterPreset::class,
            // Sperrt schreibende Aktionen bei gesperrtem/abgelaufenem Mandanten
            // (Feature 021). Läuft nach der Org-Auflösung; Auth-/Lizenz-/Logout-
            // Routen bleiben erreichbar (Aufhebung der Sperre).
            EnforceTenantStatus::class,
            // Wartungsmodus pro Mandant (Rang 65): Nicht-Admins → 503,
            // Admins arbeiten weiter (Banner im Layout).
            EnforceMaintenanceMode::class,
            // Support-Impersonation (Rang 64): Sperrliste + Scope-Grenzen,
            // Ablauf/Widerruf der Freigabe beendet die Sitzung sofort.
            EnforceSupportImpersonation::class,
            // Vorschau als Kunde (Phase 153): Teil 1 setzt das Portalkonto per
            // Prioritätsliste vor auth:customer, Teil 2 erzwingt nach dem
            // Org-Kontext Recht, Organisation, Nur-Lesen und Sperrliste.
            ApplyPortalPreview::class,
            EnforcePortalPreview::class,
            // Optionale IP-Allowlist für Plattform-Admins in admin.*-Routen
            // (Feature 096, MVP-446); leer = aus.
            \App\Http\Middleware\EnforcePlatformAdminIpAllowlist::class,
            // Listen-URL samt Filtern für redirect()->toList() merken.
            RememberListUrl::class,
            // Hilfethema der ausgelieferten Seite für den Abruf freigeben.
            \App\Http\Middleware\RememberPageHelp::class,
            // Dialog-fetch: Redirect → {redirect}/422, damit der Flash nicht verpufft.
            \App\Http\Middleware\DialogRedirectAsJson::class,
            // Direkt aufgerufenes Dialog-Fragment (neuer Tab) als Seite statt nacktem HTML.
            \App\Http\Middleware\RenderDialogFragmentAsPage::class,
        ]);

        // Auch der API-Stack (Sanctum-Tokens) MUSS die Organisation an den
        // Container binden, sonst läuft OrganizationScope als No-Op und die
        // API leakt Mandantengrenzen (siehe tests/Feature/Tenant/ApiTenantTest).
        // Der Sanctum-Stack hatte keinen Limiter (Sicherheitsscan 2026-08-23,
        // S-58): ein gültiger Token konnte die API beliebig schnell abfragen.
        // `throttleApi()` hängt den benannten Limiter `api` davor
        // ({@see AppServiceProvider::configureRateLimiters()}).
        $middleware->throttleApi();

        $middleware->api(append: [
            \App\Http\Middleware\BlockBannedIp::class,
            SecurityHeaders::class,
            SetOrganizationContext::class,
            // Wartungsmodus gilt auch für die Sanctum-API (JSON-503); die
            // tokenbasierten Ingest-Routen (Terminal/CTI/Standort) laufen ohne
            // Auth-User und bleiben hier unberührt — sie prüfen block_ingest
            // selbst nach der Token-Auflösung.
            EnforceMaintenanceMode::class,
            // Lizenz und Mandantenstatus galten bisher nur im Web-Stack
            // (Sicherheitsscan 2026-08-23, S-12). Ein gesperrter Mandant, dem
            // die Oberfläche jede schreibende Aktion mit 423 verweigert,
            // schrieb über einen bestehenden API-Token unverändert weiter.
            // Beide Middlewares antworten bei JSON-Aufrufern mit JSON und
            // lassen tokenbasierte Ingest-Routen ohne Auth-User durch.
            EnsureValidLicense::class,
            EnforceTenantStatus::class,
            // Persönliche API-Tokens folgen der Anmelderichtlinie (Feature 205);
            // Ingest-Wege mit Gerätetoken tragen keinen Nutzer und bleiben frei.
            \App\Http\Middleware\EnforceLoginPolicy::class,
            // Sicherheitsaudit 2026-09-13: Beide Pflichten galten nur im
            // Web-Stack. Wer zum Passwortwechsel oder zur 2FA-Einrichtung
            // gezwungen war, arbeitete ueber einen bestehenden Token
            // unveraendert weiter — die Pflicht war eine Oberflaechen-Huerde.
            ForcePasswordChange::class,
            RequireTwoFactorSetup::class,
        ]);

        // Schlanker Stack fuer das oeffentliche Hinweisgeber-Meldeportal:
        // Session/CSRF (fuer das Formular) + strikte Header, aber bewusst KEIN
        // Auth, Org-Context, Locale, 2FA, Tracking oder Reverb (Abschnitt 6.2).
        $middleware->group('whistleblowing', [
            HandleDatabaseUnavailable::class,
            // Eigenes Sitzungs-Cookie: die Portal-Sitzung darf nicht dieselbe
            // Zeile sein wie die Anmeldung des Mitarbeiters (privacy-wb-1).
            \App\Http\Middleware\UseAnonymousPortalSession::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\Whistleblowing\WhistleblowingSecurityHeaders::class,
        ]);

        // Schlanker Stack fuer den oeffentlichen Karrierebereich (MVP-437):
        // wie das Meldeportal, aber mit dynamischer frame-ancestors-CSP fuer die
        // einbettbare Ansicht. Der Bewerbungs-POST ist von CSRF ausgenommen
        // (sessionlos/Embed) und schuetzt sich ueber signierten Formularzustand.
        $middleware->group('careers', [
            HandleDatabaseUnavailable::class,
            // Eigenes Sitzungs-Cookie: die Portal-Sitzung darf nicht dieselbe
            // Zeile sein wie die Anmeldung des Mitarbeiters (privacy-wb-1).
            \App\Http\Middleware\UseAnonymousPortalSession::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\Careers\CareerPortalSecurityHeaders::class,
        ]);

        // Schlanker Stack fuer das oeffentliche Betroffenenportal (MVP-728):
        // wie das Meldeportal (Session/CSRF fuer das Formular, strikte Header),
        // aber mit eigenen Headern — das Layout ist self-contained und braucht
        // Inline-Styles, dafuer laeuft die Seite ganz ohne JavaScript.
        $middleware->group('dsar', [
            HandleDatabaseUnavailable::class,
            // Eigenes Sitzungs-Cookie: die Portal-Sitzung darf nicht dieselbe
            // Zeile sein wie die Anmeldung des Mitarbeiters (privacy-wb-1).
            \App\Http\Middleware\UseAnonymousPortalSession::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\Privacy\DsarPortalSecurityHeaders::class,
        ]);

        // Sessionloser Stack fuer den oeffentlichen OCI-Punchout-Katalog
        // (Feature 099, MVP-457): KEINE Cookies/Session/CSRF — der Einstieg ist
        // ein Cross-Site-POST des Einkaufssystems, den Browse-Zustand traegt
        // ein verschluesseltes, zeitbegrenztes Token durch den Flow.
        // Sitzungsloser Stack des SCORM-Inhalts-Hosts: keine Cookies, keine Sitzung,
        // kein CSRF. Autorisiert wird allein über den signierten Pfad-Token.
        $middleware->group('scorm-content', [
            HandleDatabaseUnavailable::class,
            \App\Http\Middleware\Learning\ScormContentSecurityHeaders::class,
        ]);

        // Sitzungsloser Stack des cmi5-LRS: kein Cookie, kein CSRF; die Header
        // umschließen auch Drossel- und Anmeldefehler, damit die AU sie lesen kann.
        $middleware->group('cmi5-lrs', [
            HandleDatabaseUnavailable::class,
            \App\Http\Middleware\Learning\Cmi5LrsHeaders::class,
            'throttle:cmi5-lrs',
        ]);

        $middleware->group('lti', [
            HandleDatabaseUnavailable::class,
        ]);

        $middleware->group('b2b-catalog', [
            HandleDatabaseUnavailable::class,
            \App\Http\Middleware\B2bCatalog\B2bCatalogSecurityHeaders::class,
        ]);

        $middleware->group('punchout-return', [
            HandleDatabaseUnavailable::class,
            SecurityHeaders::class,
        ]);

        $middleware->group('online-payment', [
            HandleDatabaseUnavailable::class,
            SecurityHeaders::class,
        ]);

        // Phase 206: Website-Anfragen (Feature 219, MVP-2074/2075). Die eigenen Header laufen
        // außen um SecurityHeaders und verschärfen nur (Einbettung je Formular, kein Referrer).
        $middleware->group('web-inquiry', [
            HandleDatabaseUnavailable::class,
            \App\Http\Middleware\Sales\PublicLeadSurfaceHeaders::class,
            SecurityHeaders::class,
        ]);
        $middleware->group('lead-intake-form', [
            HandleDatabaseUnavailable::class,
            \App\Http\Middleware\Sales\PublicLeadSurfaceHeaders::class,
            // Eigenes Sitzungs-Cookie wie die anderen anonymen Portale (privacy-wb-1).
            \App\Http\Middleware\UseAnonymousPortalSession::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            SecurityHeaders::class,
        ]);

        // SetOrganizationContext MUSS vor SubstituteBindings laufen, damit
        // der OrganizationScope beim Route-Model-Binding bereits greift —
        // sonst lädt Laravel {attachment} & Co. aus fremden Organisationen,
        // bevor unsere Tenant-Trennung überhaupt aktiv wird. StartSession
        // läuft per Priority-Liste vor SubstituteBindings, der Auth-Status
        // ist also bereits verfügbar, wenn wir die Org auflösen.
        $middleware->prependToPriorityList(SubstituteBindings::class, SetOrganizationContext::class);
        // Die Vorschau als Kunde muss das Portalkonto gesetzt haben, bevor
        // auth:customer prüft — vor jeder Authenticate-Middleware.
        $middleware->prependToPriorityList(\Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, ApplyPortalPreview::class);
        $middleware->alias([
            'legacy.callcenter.auth' => EnsureLegacyCallcenterAuthenticated::class,
            'legacy.portal.auth' => EnsureLegacySupportCustomer::class,
            'legacy.write' => EnsureLegacyWriteAllowed::class,
            'access.legacy' => EnsureLegacyAccess::class,
            'access.new' => EnsureNewSystemAccess::class,
            // Folge zu MVP-047: Feature-Gate per Route.
            'requires-feature' => RequiresFeature::class,
            // 2FA-Einrichtungspflicht (guard-parametrierbar, z. B. two-factor.setup:customer).
            'two-factor.setup' => RequireTwoFactorSetup::class,
            // API-Token-Fähigkeiten (Feature 008 → Rang 60): Sanctum-Scopes je Route.
            // `ability:` = mindestens EINE der Abilities; `abilities:` = ALLE.
            'ability' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            // Kundenportal-Bereichsfreigaben (MVP-511): portal.capability:diary.
            'portal.capability' => \App\Http\Middleware\EnsurePortalCapability::class,
            // Frische Anmeldung für Anmeldemittel-Änderungen (Audit 2026-09-17, authflow-1):
            // `reauth` intern, `reauth:customer` im Portal.
            'reauth' => \App\Http\Middleware\RequireRecentAuthentication::class,
            // `throttle:max,decay` zählt je Route statt auf einem Zähler je Person (MVP-2092).
            'throttle' => \App\Http\Middleware\ThrottleRequestsPerRoute::class,
        ]);

        // Der Backup-Heartbeat muss auch im Wartungsmodus durchkommen: das
        // Pre-Backup von deploy.sh läuft zwangsläufig, während die Anwendung
        // wegen der Migration abgeriegelt ist. Sonst quittiert der Endpunkt mit
        // 503, ausgerechnet die Sicherung vor riskanten Änderungen meldet ihren
        // Erfolg nie, und `BackupStatusService` hält das Backup nach
        // `heartbeat_freshness_hours` (26) für überfällig. Der Zugang bleibt
        // Bearer-Token-geschützt und rate-limited.
        $middleware->preventRequestsDuringMaintenance(except: [
            'admin/backup/heartbeat',
        ]);

        // Token-Endpunkte ohne Session/CSRF: Backup-Heartbeat (MVP-046 §5).
        $middleware->validateCsrfTokens(except: [
            'admin/backup/heartbeat',
            // LTI 1.3 (Feature 149): Das Tool sendet die Authentifizierungsanfrage
            // ohne CSRF-Token; die Hinweise darin sind signiert und personengebunden.
            'lti/plattform/auth',
            // LTI 1.3 als Tool: Die Plattform sendet das ID-Token als fremden POST;
            // geschützt durch den serverseitigen state, die Signatur und die Nonce.
            'lti/tool/launch',
            // SAML-ACS (Feature 057, MVP-121): der IdP POSTet die Response
            // cross-site ohne CSRF-Token. Schutz kommt aus der SAML-Signatur,
            // dem InResponseTo-Abgleich (Session) und dem Replay-Cache.
            'sso/*/saml/acs',
            // Öffentlicher Karrierebereich (MVP-437): der Bewerbungs-POST ist
            // sessionlos/einbettbar; Schutz über signierten Formularzustand,
            // Honeypot, Idempotenz und Rate-Limit statt Session-CSRF.
            'karriere/*/stellen/*/bewerben',
        ]);

        // Pro-Guard-Redirect fuer nicht authentifizierte Anfragen. Ohne
        // diesen Hook schickt Laravel auch Customer-Portal-Aufrufe an die
        // interne Login-Seite, was die Trennung der Bereiche aufweicht.
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->routeIs('customer.*') || $request->is('customer-portal/*') || $request->is('customer-portal')) {
                return route('customer.login');
            }

            return route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Lizenzschlüssel (MVP-1024) nie als Old-Input in die Session schreiben.
        $exceptions->dontFlash(['license_keys']);

        // Die ApiException der SDKs nimmt über ihr Protokoll-Trait jeden Methodennamen an (__call).
        // Laravel hält sie deshalb für selbstmeldend und bräche in report() mit einer
        // ReflectionException ab — ein Nachtlauf endete so beim ersten Fehler einer Organisation.
        $exceptions->map(ApiException::class, static fn (ApiException $e): RuntimeException => new RuntimeException(class_basename($e) . ': ' . $e->getMessage(), (int) $e->getCode(), $e));

        // Ungültige/fehlende API-Tokens (Feature 096, MVP-443): fail2ban-Signal
        // nur für die Token-Oberflächen — Web-Session-Redirects bleiben still.
        // return null ⇒ Standard-Rendering (401/redirect) bleibt unverändert.
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                app(\App\Services\Security\SecurityEventLogger::class)->log(
                    \App\Enums\Security\SecurityEventType::ApiTokenInvalid,
                    ['surface' => 'api', 'has_token' => $request->bearerToken() !== null ? '1' : '0'],
                );
            }

            return null;
        });

        // Werte, die die Validierung passieren, aber nicht in die Spalte passen
        // (zu lang, Zahlenüberlauf, Datum außerhalb TIMESTAMP 1970–2038):
        // Meldung am Feld statt 500 (UI-Fuzz 2026-09-21). Gemeldet wird weiter —
        // der Befund zeigt eine fehlende Validierungsgrenze.
        $exceptions->render(function (QueryException $e, Request $request) {
            $state = (string) ($e->errorInfo[0] ?? '');
            if (! in_array($state, ['22001', '22003', '22007', '22008'], true)) {
                return null;
            }
            $column = preg_match('/for column [`\']?(?:\w+[`\']?\.[`\']?)*(\w+)[`\']?/', $e->getMessage(), $m) === 1 ? $m[1] : 'value';
            $message = match ($state) {
                '22001' => (string) __('Der Text ist zu lang für dieses Feld.'),
                '22003' => (string) __('Der Wert liegt außerhalb des zulässigen Bereichs.'),
                default => (string) __('Das Datum liegt außerhalb des zulässigen Bereichs.'),
            };

            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'errors' => [$column => [$message]]], 422);
            }

            return back()->withInput()->withErrors([$column => $message])->with('error', $message);
        });

        // Verklemmung zweier Vorgänge, die auch die Wiederholung nicht löste (MVP-1926): nichts ist gespeichert, ein
        // neuer Versuch hilft — Meldung statt 500. Gemeldet wird weiter.
        $exceptions->render(function (PDOException $e, Request $request) {
            if ($request->isMethodSafe() || ! (new \Illuminate\Database\ConcurrencyErrorDetector())->causedByConcurrencyError($e)) {
                return null;
            }
            $message = (string) __('errors.busy');

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503, ['Retry-After' => '1'])
                : back()->withInput()->with('error', $message);
        });

        // Datenbank nicht erreichbar (Connection refused / timeout / Auth-Fehler):
        // Zeige eine schlanke, layout-freie Fehlerseite, statt einen
        // generischen Whoops/500-Stack auszuwerfen. Wichtig: die Antwort
        // darf NICHT auf Session/DB zugreifen (kein layouts.app).
        $exceptions->render(function (Throwable $e, Request $request) {
            // QueryException erbt von PDOException, daher genügt diese Prüfung.
            if (! ($e instanceof PDOException || $e->getPrevious() instanceof PDOException)) {
                return null;
            }

            // Nur echte Verbindungsprobleme als "DB unavailable" behandeln —
            // die Regel steht in DatabaseHealth::isConnectionFailure(), weil
            // sie hier UND in HandleDatabaseUnavailable gebraucht wird und
            // zwei Fassungen auseinanderlaufen würden.
            if (! DatabaseHealth::isConnectionFailure($e)) {
                return null;
            }

            // Connection-Name aus der QueryException übernehmen, sonst Default.
            // Wir markieren die betroffene Verbindung kurzzeitig als unavailable,
            // damit Folge-Requests nicht erneut in den Connect-Timeout laufen.
            $failedConnection = $e instanceof QueryException && $e->connectionName !== ''
                ? $e->connectionName
                : DatabaseHealth::defaultConnection();
            DatabaseHealth::safeMarkUnavailable($failedConnection, DatabaseHealth::describe($e));

            // Diese Stelle schwieg — und war damit die eigentliche blinde
            // Stelle hinter den wandernden 503: Laravels Routing-Pipeline
            // rendert Ausnahmen INNERHALB der Pipeline, die äußere Middleware
            // HandleDatabaseUnavailable sieht also bereits eine fertige
            // Antwort. Ihr catch (das protokolliert) greift für
            // Controller-Ausnahmen nie; jeder DB-503 entstand hier.
            \Illuminate\Support\Facades\Log::error('database.unavailable.render', [
                'connection' => $failedConnection,
                'path' => $request->path(),
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Database temporarily unavailable.',
                ], 503);
            }

            return response()->view('errors.database-unavailable', [
                'exceptionMessage' => $e->getMessage(),
            ], 503);
        });
    })->create();
