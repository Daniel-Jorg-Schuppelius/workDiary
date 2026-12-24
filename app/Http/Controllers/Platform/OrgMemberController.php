<?php
/*
 * Created on   : Tue May 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrgMemberController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Platform;

use App\Enums\User\{Permission, UserRole};
use App\Http\Controllers\Concerns\{AuditsAccessChanges, ManagesUserContactDetails};
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Platform\User;
use App\Services\Auth\UserSessionInvalidator;
use App\Services\Licensing\LimitGuard;
use App\Services\Org\OrganizationRoles;
use App\Support\SortableQuery;
use CommonToolkit\Helper\Data\EmailHelper;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, DB, Hash};
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Verwaltet Mitglieder der eigenen Organisation.
 * Zugriff über die Benutzerrechte (user.viewAny/create/update/delete/reset-password);
 * Personal-/Lohndaten über user.payroll.manage.
 */
class OrgMemberController extends Controller {
    use AuditsAccessChanges;
    use ManagesUserContactDetails;
    use ResolvesCurrentOrganization;
    public function index(Request $request): View {
        /** @var User $auth */
        $auth = Auth::user();
        $this->authorizeMemberDirectoryAccess($auth);

        // TENANT-BYPASS: User-Model nutzt keinen BelongsToOrganization-Trait
        // (Authenticatable-Sonderfall, siehe ../WorkDiary-Architecture/security/tenant-modell-inventar.md).
        // Mandantengrenze daher hier explizit über organization_id.
        $query = User::withoutGlobalScopes()
            ->where('organization_id', $auth->organization_id)
            ->with('roles');

        [$sort, $dir] = SortableQuery::apply($query, $request, [
            'name'             => 'name',
            'personnel_number' => 'personnel_number',
            'email'            => 'email',
            'created_at'       => 'created_at',
        ], 'name', 'asc');

        $members = $query->paginate(25)->withQueryString();

        $roles = $this->assignableRoles($auth);
        $canCreateMembers = $this->mayMember($auth, Permission::UserCreate);
        $canManagePayroll = $this->canManagePayroll($auth);
        $canEditMembers = $this->mayMember($auth, Permission::UserUpdate) || $canManagePayroll;
        $canDeleteMembers = $this->mayMember($auth, Permission::UserDelete);
        // Legal Hold (MVP-801): sichtbar machen, warum Löschen gesperrt ist.
        $heldUserIds = app(\App\Services\Retention\LegalHoldService::class)->heldUserIds();

        return view('org.members.index', compact('members', 'roles', 'sort', 'dir', 'canCreateMembers', 'canManagePayroll', 'canEditMembers', 'canDeleteMembers', 'heldUserIds'));
    }

    public function create(): View {
        /** @var User $auth */
        $auth = Auth::user();
        abort_unless($this->mayMember($auth, Permission::UserCreate), 403);
        $roles = $this->assignableRoles($auth);
        $canManageMembers = true;
        $canManagePayroll = $this->canManagePayroll($auth);

        return view('org.members._form_dialog', compact('roles', 'canManageMembers', 'canManagePayroll') + ['member' => null, 'isEdit' => false]);
    }

    public function store(Request $request, LimitGuard $limits): RedirectResponse {
        /** @var User $auth */
        $auth = Auth::user();
        abort_unless($this->mayMember($auth, Permission::UserCreate), 403);

        // Lizenz-Nutzerlimit der Organisation durchsetzen (Feature 021).
        // Wirft LimitExceededException (HTTP 423 / Flash-Error) bei Erreichen.
        if ($auth->organization !== null) {
            $limits->ensureCanCreateUser($auth->organization, $auth);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'personnel_number' => [
                'nullable',
                'string',
                'max:64',
                Rule::unique('users', 'personnel_number')
                    ->where('organization_id', $auth->organization_id),
            ],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in($this->assignableRoles($auth))],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ] + $this->payrollDetailRules($auth) + $this->contactDetailRules());

        // Eine Transaktion: Automationsregeln (MVP-1273) sehen nach dem Commit Rolle und Stammdaten.
        DB::transaction(function () use ($data, $auth): void {
            $user = User::create([
                'organization_id' => $this->currentOrganization()->id,
                'name' => $data['name'],
                'personnel_number' => $this->blankToNull($data['personnel_number'] ?? null),
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'must_change_password' => true,
                'is_new_system' => true,
            ]);
            $this->fillUserPayrollFields($user, $data, $auth);
            $this->fillUserContactFields($user, $data);
            $user->save();

            $this->syncUserAddress($user, (array) ($data['address'] ?? []));
            $this->syncUserBankAccount($user, (array) ($data['bank'] ?? []));

            $role = OrganizationRoles::named($data['role'], $this->currentOrganization()->id);
            $user->assignRole($role);
            // Bauturbo A17 (MVP-335): Rollen-Vergabe revisionssicher auditieren
            // (supportzugriff-grundsaetze.md §4.1). Neuer User → immer echte Vergabe.
            $this->auditAssignedRole($user, $role);
        });

        return redirect()->toList('org.members.index')
            ->with('success', __('Mitglied wurde angelegt.'));
    }

    /** MVP-537 (Q1 S. 110): Import-Dialog (CSV-Upload) der Benutzerverwaltung. */
    public function importForm(): View {
        abort_unless($this->mayMember($this->authUser(), Permission::UserCreate), 403);

        return view('org.members._import_dialog');
    }

    /** MVP-537: CSV-Vorlage mit den erwarteten Spalten. */
    public function importTemplate(): \Symfony\Component\HttpFoundation\Response {
        abort_unless($this->mayMember($this->authUser(), Permission::UserCreate), 403);

        return response("name;email;personnel_number;role\nMax Mustermann;max@example.com;1001;user\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="personal-import-vorlage.csv"',
        ]);
    }

    /**
     * MVP-537: Personalstamm-CSV-Import — legt fehlende Benutzer mit den
     * Vorlagen-Defaults an (Zufallspasswort, Passwortwechsel erzwungen,
     * `is_new_system`); vorhandene E-Mails und ungültige Zeilen werden mit
     * Grund übersprungen. Nutzerlimit der Lizenz wird je Zeile durchgesetzt.
     */
    public function import(Request $request, LimitGuard $limits): RedirectResponse {
        /** @var User $auth */
        $auth = Auth::user();
        abort_unless($this->mayMember($auth, Permission::UserCreate), 403);
        $request->validate([
            'csv' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        // Toolkit-CSV statt Handparser (Vollscan 2026-08-23, C5): Delimiter-
        // Erkennung, Quoting und mehrzeilige Felder übers common-toolkit.
        $path = (string) $request->file('csv')->getRealPath();
        try {
            $delimiter = \CommonToolkit\Parsers\CSVDocumentParser::detectDelimiter($path);
            $header = array_map(
                static fn (string $h): string => strtolower(trim($h)),
                array_values(\CommonToolkit\Parsers\CSVDocumentParser::readHeader($path, $delimiter)->getColumnNames()),
            );
        } catch (\Throwable) {
            return back()->withErrors(['csv' => __('Die Datei ist leer.')]);
        }
        if (! in_array('name', $header, true) || ! in_array('email', $header, true)) {
            return back()->withErrors(['csv' => __('Kopfzeile muss mindestens die Spalten name und email enthalten.')]);
        }
        $allowedRoles = $this->assignableRoles($auth);

        $created = 0;
        $skipped = [];
        foreach (\App\Support\Toolkit\CsvFacade::streamAssoc($path, $delimiter) as $lineNo => $row) {
            $data = [];
            foreach ($row as $column => $value) {
                $data[strtolower(trim($column))] = $value;
            }
            if (trim(implode('', $data)) === '') {
                continue;
            }
            $name = trim((string) ($data['name'] ?? ''));
            $email = EmailHelper::normalize((string) ($data['email'] ?? ''));
            $personnelNumber = trim((string) ($data['personnel_number'] ?? ''));
            $role = strtolower(trim((string) ($data['role'] ?? '')));
            $role = $role === '' ? UserRole::User->value : $role;

            if ($name === '' || ! EmailHelper::isEmail($email)) {
                $skipped[] = __('Zeile :line: Name oder E-Mail ungültig.', ['line' => $lineNo]);

                continue;
            }
            if (! in_array($role, $allowedRoles, true)) {
                $skipped[] = __('Zeile :line: unbekannte Rolle „:role".', ['line' => $lineNo, 'role' => $role]);

                continue;
            }
            if (User::withoutGlobalScopes()->where('email', $email)->exists()) {
                $skipped[] = __('Zeile :line: E-Mail :email existiert bereits.', ['line' => $lineNo, 'email' => $email]);

                continue;
            }
            if ($personnelNumber !== '' && User::withoutGlobalScopes()
                ->where('organization_id', $auth->organization_id)
                ->where('personnel_number', $personnelNumber)->exists()) {
                $skipped[] = __('Zeile :line: Personalnummer :pn ist bereits vergeben.', ['line' => $lineNo, 'pn' => $personnelNumber]);

                continue;
            }

            try {
                if ($auth->organization !== null) {
                    $limits->ensureCanCreateUser($auth->organization, $auth);
                }
            } catch (\Throwable) {
                $skipped[] = __('Zeile :line und folgende: Nutzerlimit der Lizenz erreicht.', ['line' => $lineNo]);

                break;
            }

            DB::transaction(function () use ($name, $personnelNumber, $email, $role): void {
                $user = User::create([
                    'organization_id' => $this->currentOrganization()->id,
                    'name' => $name,
                    'personnel_number' => $personnelNumber !== '' ? $personnelNumber : null,
                    'email' => $email,
                    'password' => Hash::make(\Illuminate\Support\Str::password(40)),
                    'must_change_password' => true,
                    'is_new_system' => true,
                ]);
                $roleModel = OrganizationRoles::named($role, $this->currentOrganization()->id);
                $user->assignRole($roleModel);
                $this->auditAssignedRole($user, $roleModel);
            });
            $created++;
        }

        $summary = __(':created Benutzer angelegt, :skipped übersprungen.', ['created' => $created, 'skipped' => count($skipped)]);
        if ($skipped !== []) {
            $summary .= ' ' . implode(' ', array_slice($skipped, 0, 10));
            if (count($skipped) > 10) {
                $summary .= ' ' . __('(+:n weitere)', ['n' => count($skipped) - 10]);
            }
        }

        return redirect()->toList('org.members.index')->with($created > 0 ? 'success' : 'error', $summary);
    }

    public function edit(User $member): View {
        /** @var User $auth */
        $auth = Auth::user();
        $this->ensureSameOrg($member);
        $this->ensureMayManagePlatformAdmin($member);
        $canManageMembers = $this->mayMember($auth, Permission::UserUpdate, $member);
        $canManagePayroll = $this->canManagePayroll($auth);
        abort_unless($canManageMembers || $canManagePayroll, 403);
        $member->loadMissing(['addresses', 'bankAccounts']);

        $roles = $this->assignableRoles($auth);
        $canResetPassword = $this->mayMember($auth, Permission::UserResetPassword, $member);
        // Stellvertreter-Auswahl (MVP-523): Mitglieder derselben Organisation.
        $deputyOptions = User::withoutGlobalScopes()
            ->where('organization_id', $auth->organization_id)
            ->whereKeyNot($member->getKey())
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('org.members._form_dialog', compact('member', 'roles', 'canManageMembers', 'canManagePayroll', 'canResetPassword', 'deputyOptions') + ['isEdit' => true]);
    }

    public function update(Request $request, User $member): RedirectResponse {
        $this->ensureSameOrg($member);
        $this->ensureMayManagePlatformAdmin($member);

        /** @var User $auth */
        $auth = Auth::user();

        // Ohne user.update (Personalverwaltung/Geschäftsführung): ausschließlich
        // der Personal-/Payroll-Block — keine Identität, Rolle, Passwort.
        if (! $this->mayMember($auth, Permission::UserUpdate, $member)) {
            abort_unless($this->canManagePayroll($auth), 403);

            $data = $request->validate($this->payrollDetailRules($auth));
            $this->fillUserPayrollFields($member, $data, $auth);
            $member->save();

            return redirect()->toList('org.members.index')
                ->with('success', __('Personaldaten wurden aktualisiert.'));
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'personnel_number' => [
                'nullable',
                'string',
                'max:64',
                Rule::unique('users', 'personnel_number')
                    ->where('organization_id', $auth->organization_id)
                    ->ignore($member->id),
            ],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,' . $member->id],
            'role' => ['required', Rule::in($this->assignableRoles($auth))],
            // Optional ein neues Passwort (Mitarbeiter ändert es beim nächsten Login), nur mit user.reset-password.
            'new_password' => $this->mayMember($auth, Permission::UserResetPassword, $member)
                ? ['nullable', 'confirmed', Password::defaults()]
                : ['prohibited'],
            // Stellvertretung (MVP-523): Sqid eines Org-Mitglieds oder leer.
            'deputy_user_id' => ['nullable', 'string'],
        ] + $this->payrollDetailRules($auth) + $this->contactDetailRules());

        // Stellvertreter auflösen: Org-Grenze + nicht sich selbst.
        $deputyId = null;
        if (filled($data['deputy_user_id'] ?? null)) {
            $deputyId = \App\Support\Sqid::decodeOrNumeric(User::class, (string) $data['deputy_user_id']);
            $deputyValid = $deputyId !== $member->getKey() && User::withoutGlobalScopes()
                ->where('organization_id', $auth->organization_id)
                ->whereKey($deputyId)
                ->exists();
            $deputyId = $deputyValid ? (int) $deputyId : null;
        }

        $member->fill([
            'name' => $data['name'],
            'personnel_number' => $this->blankToNull($data['personnel_number'] ?? null),
            'email' => $data['email'],
            'deputy_user_id' => $deputyId,
        ]);
        $this->fillUserPayrollFields($member, $data, $auth);
        $this->fillUserContactFields($member, $data);
        $passwordChanged = filled($data['new_password'] ?? null);
        if ($passwordChanged) {
            // Neues Passwort gilt im Neu-System (bcrypt). is_new_system aktivieren,
            // damit der Login users.password prüft statt der Legacy-DB.
            $member->forceFill([
                'password' => Hash::make($data['new_password']),
                'is_new_system' => true,
                'must_change_password' => true,
            ]);
        }
        $member->save();

        if ($passwordChanged) {
            // Ein vom Admin gesetztes Passwort ist der Notfall-Fall (Konto
            // übernommen, Gerät verloren). Ohne Widerruf blieben Sitzungen,
            // Remember-Cookies und API-Token bestehen und das neue Passwort
            // änderte nichts (Sicherheitsaudit 2026-09-13).
            app(UserSessionInvalidator::class)->invalidateAll($member);
        }

        $this->syncUserAddress($member, (array) ($data['address'] ?? []));
        $this->syncUserBankAccount($member, (array) ($data['bank'] ?? []));

        $role = OrganizationRoles::named($data['role'], $this->currentOrganization()->id);
        // Bauturbo A17 (MVP-335): Rollen-Wechsel als assigned/revoked-Diff
        // auditieren; unveränderte Rolle erzeugt kein Event.
        $this->syncRolesAudited($member, [$role]);

        return redirect()->toList('org.members.index')
            ->with('success', __('Mitglied wurde aktualisiert.'));
    }

    /**
     * Austritt (Feature 126, MVP-689 — H1/E4): der Regelweg für ausscheidende
     * Mitarbeiter. Deaktiviert zum Stichtag, Nachweise bleiben stehen, der
     * Lizenzsitz wird frei. Zutrittsmedien-Guard wie beim Entfernen.
     */
    /** Austritts-Dialog mit Stichtag und Übergabeliste (MVP-798, Befund P1-21). */
    public function offboardDialog(User $member): View {
        abort_unless($this->mayMember($this->authUser(), Permission::UserDelete, $member), 403);
        $this->ensureSameOrg($member);
        $this->ensureMayManagePlatformAdmin($member);

        return view('org.members._offboard_dialog', [
            'member' => $member,
            'checklist' => app(\App\Services\Org\UserOffboardingService::class)->handoverChecklist($member),
            'deputyCandidates' => User::inCurrentOrganization()->whereKeyNot($member->id)->whereNull('deactivated_at')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function offboard(\Illuminate\Http\Request $request, User $member): RedirectResponse {
        abort_unless($this->mayMember($this->authUser(), Permission::UserDelete, $member), 403);
        $this->ensureSameOrg($member);
        $this->ensureMayManagePlatformAdmin($member);

        /** @var User $auth */
        $auth = Auth::user();
        if ($member->id === $auth->id) {
            return back()->with('error', __('Sie können sich nicht selbst entfernen.'));
        }

        $data = $request->validate([
            'left_at' => ['required', 'date'],
            'deputy_replacements' => ['nullable', 'array'], 'deputy_replacements.*' => ['nullable', 'string', 'max:64'],
            'handovers' => ['nullable', 'array'], 'handovers.*' => ['nullable', 'string', 'max:64'],
        ]);

        $blockers = app(\App\Services\Org\UserOffboardingService::class)->blockers($member);
        if ($blockers !== []) {
            return back()->with('error', implode(' ', $blockers));
        }

        app(\App\Services\Org\UserOffboardingService::class)
            ->initiate($member, \Carbon\CarbonImmutable::parse($data['left_at']), $auth);
        // MVP-941: neue Vertretungen aus dem Dialog (Schlüssel und Werte als Sqid).
        $replacements = [];
        foreach ((array) ($data['deputy_replacements'] ?? []) as $userKey => $deputyKey) {
            $userId = \App\Support\Sqid::decode(User::class, (string) $userKey);
            if ($userId !== null) {
                $deputyId = filled($deputyKey) ? \App\Support\Sqid::decode(User::class, (string) $deputyKey) : null;
                $replacements[$userId] = $deputyId !== null && User::inCurrentOrganization()->whereKey($deputyId)->exists() ? $deputyId : null;
            }
        }
        if ($replacements !== []) {
            app(\App\Services\Org\UserOffboardingService::class)->replaceDeputies($member, $replacements, $auth);
        }
        // Übergaben der Fachmodule (z. B. Ideenkarten): Abschnittsschlüssel → Sqid der Nachfolge.
        $successors = [];
        foreach ((array) ($data['handovers'] ?? []) as $key => $successorKey) {
            $successorId = filled($successorKey) ? \App\Support\Sqid::decode(User::class, (string) $successorKey) : null;
            $successor = $successorId !== null ? User::inCurrentOrganization()->whereKey($successorId)->whereKeyNot($member->id)->first() : null;
            if ($successor instanceof User) {
                $successors[(string) $key] = $successor;
            }
        }
        $kept = [];
        if ($successors !== []) {
            $offboarding = app(\App\Services\Org\UserOffboardingService::class);
            $kept = $offboarding->keptLabels($offboarding->handOver($member, $successors, $auth));
        }

        $redirect = redirect()->toList('org.members.index')
            ->with('success', $member->fresh()?->isDeactivated()
                ? __(':name ist ausgeschieden — das Konto ist deaktiviert, der Lizenzsitz ist frei.', ['name' => $member->name])
                : __('Austritt von :name zum :date vorgemerkt.', ['name' => $member->name, 'date' => \Carbon\CarbonImmutable::parse($data['left_at'])->format('d.m.Y')]));

        // Was die Nachfolge nicht übernehmen konnte, bleibt bei der Person (MVP-2106).
        return $kept === [] ? $redirect : $redirect->with('warning', __('delegation.handover.kept', ['name' => $member->name, 'areas' => implode(', ', $kept)]));
    }

    public function destroy(User $member): RedirectResponse {
        abort_unless($this->mayMember($this->authUser(), Permission::UserDelete, $member), 403);
        $this->ensureSameOrg($member);
        $this->ensureMayManagePlatformAdmin($member);

        /** @var User $auth */
        $auth = Auth::user();

        if ($member->id === $auth->id) {
            return back()->with('error', __('Sie können sich nicht selbst entfernen.'));
        }

        // Legal Hold (MVP-801): gesperrte Personen werden nicht gelöscht.
        if (app(\App\Services\Retention\LegalHoldService::class)->activeHoldFor($member) !== null) {
            return back()->with('error', __(':name steht unter Legal Hold — Löschen ist bis zur Aufhebung ausgeschlossen.', ['name' => $member->name]));
        }

        // H1/E4: Konten mit aufbewahrungspflichtigen Nachweisen (ArbZG/MiLoG/
        // GoBD) werden nie gelöscht — der Austritt ist der Regelweg; die
        // RESTRICT-FKs (Migration 101000) sind das Netz darunter.
        if (app(\App\Services\Org\UserOffboardingService::class)->hasEvidence($member)) {
            return back()->with('error', __(':name hat aufbewahrungspflichtige Nachweise (Zeiten/Lohn) — bitte den Austritt nutzen statt zu löschen.', ['name' => $member->name]));
        }

        // Offboarding-Check (Feature 092): Wer geht, gibt erst ab — die
        // Schritte der Module (z. B. offene Zutrittsmedien) blockieren.
        $blockers = app(\App\Services\Org\UserOffboardingService::class)->blockers($member);
        if ($blockers !== []) {
            return back()->with('error', implode(' ', $blockers));
        }

        $member->delete();

        return redirect()->toList('org.members.index')
            ->with('success', __('Mitglied wurde entfernt.'));
    }

    /**
     * Ein Plattform-Betreiber ist kein gewöhnliches Mitglied.
     *
     * In einer On-Prem-Installation sitzt der Betreiber meist in derselben
     * (einzigen) Organisation. Ohne diese Schranke konnte ein org-lokaler
     * Admin ihm ein neues Passwort setzen, seine E-Mail ändern, ihm die Rolle
     * entziehen oder das Konto löschen — und damit Org-Admin gegen
     * Cross-Tenant-Betreiber tauschen bzw. den Betreiber aussperren
     * (Sicherheitsscan 2026-08-23, S-14). Nur ein Betreiber verwaltet einen
     * Betreiber.
     */
    private function ensureMayManagePlatformAdmin(User $member): void {
        if (! $member->isGlobalAdmin()) {
            return;
        }

        $auth = Auth::user();

        abort_unless($auth instanceof User && $auth->isGlobalAdmin(), 403);
    }

    private function ensureSameOrg(User $member): void {
        /** @var User $auth */
        $auth = Auth::user();

        abort_unless($member->organization_id === $auth->organization_id, 403);
    }

    private function authorizeMemberDirectoryAccess(User $user): void {
        abort_unless(
            $this->mayMember($user, Permission::UserViewAny) || $this->canManagePayroll($user) || $this->mayMember($user, Permission::UserCreate),
            403,
        );
    }

    /**
     * Mitgliedsaktion über das Benutzerrecht (lk-06). Wer nicht Admin ist,
     * handelt nie an einem Admin und vergibt keine Admin-Rolle
     * ({@see assignableRoles()}) — sonst übernähme ein delegiertes Recht
     * das Admin-Konto.
     */
    private function mayMember(User $user, Permission $permission, ?User $member = null): bool {
        if ($user->organization_id === null) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }

        return $user->can($permission->value) && ($member === null || ! $member->isAdmin());
    }

    /** @return list<string> */
    private function assignableRoles(User $user): array {
        return $user->isAdmin()
            ? [UserRole::Admin->value, UserRole::User->value, UserRole::Buchhaltung->value]
            : [UserRole::User->value, UserRole::Buchhaltung->value];
    }

    /**
     * Personal-/Lohndaten pflegen — Personalverwaltung + Geschäftsführung
     * (Admin via syncPermissions/Bypass). Steuert auch den Stundenlohn.
     */
    private function canManagePayroll(User $user): bool {
        return $user->organization_id !== null && $user->can(Permission::UserPayrollManage->value);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function payrollDetailRules(User $user): array {
        $rules = [
            'tax_identification_number' => ['nullable', 'string', 'max:32'],
            'social_security_number' => ['nullable', 'string', 'max:64'],
            'date_of_birth' => ['nullable', 'date'],
            'health_insurance' => ['nullable', 'string', 'max:128'],
            'tax_class' => ['nullable', 'string', 'max:16'],
            'child_allowances' => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'church_tax' => ['nullable', 'boolean'],
            'employment_start_date' => ['nullable', 'date'],
            'employment_end_date' => ['nullable', 'date', 'after_or_equal:employment_start_date'],
            'employment_type' => ['nullable', Rule::enum(\App\Enums\User\EmploymentType::class)],
        ];

        if ($this->canManagePayroll($user)) {
            $rules['payroll_hourly_wage'] = ['nullable', 'numeric', 'min:0', 'max:99999999.99'];
            // Verrechnungs- und Kostensatz der Person (MVP-1565): Grundgrößen der Satzermittlung
            // und Nachkalkulation, vertraulich wie der Lohn.
            $rules['hourly_rate'] = ['nullable', 'numeric', 'min:0', 'max:99999.99'];
            $rules['internal_rate'] = ['nullable', 'numeric', 'min:0', 'max:99999.99'];

            // Vergütungsmodell (auch extern): je nach Modell Pauschale (Betrag+Intervall) bzw. Stundensatz.
            $rules['compensation_model'] = ['nullable', Rule::enum(\App\Enums\User\CompensationModel::class)];
            $rules['flat_amount'] = ['nullable', 'required_if:compensation_model,pauschal', 'numeric', 'min:0', 'max:99999999.99'];
            $rules['flat_interval'] = ['nullable', 'required_if:compensation_model,pauschal', Rule::enum(\App\Enums\User\FlatInterval::class)];
            $rules['compensation_rate'] = ['nullable', 'required_if:compensation_model,nach_zeitaufwand', 'numeric', 'min:0', 'max:99999999.99'];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillUserPayrollFields(User $member, array $data, User $auth): void {
        $payload = [
            'tax_identification_number' => $this->blankToNull($data['tax_identification_number'] ?? null),
            'social_security_number' => $this->blankToNull($data['social_security_number'] ?? null),
            'date_of_birth' => $this->blankToNull($data['date_of_birth'] ?? null),
            'health_insurance' => $this->blankToNull($data['health_insurance'] ?? null),
            'tax_class' => $this->blankToNull($data['tax_class'] ?? null),
            'child_allowances' => $data['child_allowances'] ?? null,
            'church_tax' => (bool) ($data['church_tax'] ?? false),
            'employment_start_date' => $this->blankToNull($data['employment_start_date'] ?? null),
            'employment_end_date' => $this->blankToNull($data['employment_end_date'] ?? null),
            'employment_type' => $this->blankToNull($data['employment_type'] ?? null),
        ];

        if ($this->canManagePayroll($auth)) {
            $payload['payroll_hourly_wage'] = $data['payroll_hourly_wage'] ?? null;
            // Nur gesendete Sätze schreiben: ein Aufruf ohne die Felder löscht sie nicht.
            foreach (['hourly_rate', 'internal_rate'] as $rate) {
                if (array_key_exists($rate, $data)) {
                    $payload[$rate] = $data[$rate];
                }
            }

            $model = $this->blankToNull($data['compensation_model'] ?? null);
            $payload['compensation_model'] = $model;
            // Nur die zum Modell passenden Felder behalten, andere auf null setzen.
            $payload['flat_amount'] = $model === \App\Enums\User\CompensationModel::Pauschal->value ? ($data['flat_amount'] ?? null) : null;
            $payload['flat_interval'] = $model === \App\Enums\User\CompensationModel::Pauschal->value ? $this->blankToNull($data['flat_interval'] ?? null) : null;
            $payload['compensation_rate'] = $model === \App\Enums\User\CompensationModel::NachZeitaufwand->value ? ($data['compensation_rate'] ?? null) : null;
        }

        $member->fill($payload);
    }
}
