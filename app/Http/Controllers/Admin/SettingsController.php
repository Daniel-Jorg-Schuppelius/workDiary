<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SettingsController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\{RequiresPlatformOperator, ResolvesCurrentOrganization};
use App\Http\Controllers\Controller;
use App\Models\Audit\AuditLog;
use App\Models\Platform\{Organization, SystemSetting};
use App\Settings\{SettingDefinition, SettingScope, SettingType, SettingsRegistry};
use App\Support\{ErrorText, MorphMap, Tz};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Generische Einstellungs-Verwaltung aus der Settings-Registry
 * (Feature 067, MVP-174): System- und Organisations-Overrides mit
 * Suche, Gruppierung, Effektivwert + Herkunft und Rollback auf
 * Default. Schreiben ausschließlich über den validierten
 * Registry-Schreibweg; sensible Werte werden maskiert.
 */
class SettingsController extends Controller {
    use RequiresPlatformOperator;

    use ResolvesCurrentOrganization;

    public function __construct(private readonly SettingsRegistry $registry) {}

    public function index(Request $request): View {
        Gate::authorize(Permission::PlatformSettingsManage->value);

        // Dieselbe Auflösung wie beim Schreiben — die Seite hatte eine eigene
        // Kopie und zeigte einem Org-Admin damit die System-Einstellungen der
        // ganzen Installation (Sicherheitsscan 2026-08-23, S-02).
        $scope = $this->requestedScope($request);
        $organization = $this->currentOrganizationOrNull();
        $search = trim((string) $request->query('q', ''));

        $rows = [];
        foreach ($this->registry->forScope($scope) as $key => $definition) {
            // Dienstgeführte Schlüssel (etwa das Bewertungsverfahren) pflegt ihre Fachseite.
            if ($definition->serviceManaged || ($search !== '' && stripos($key, $search) === false)) {
                continue;
            }
            $effective = $this->registry->effective($key, $scope === SettingScope::Organization ? $organization : null);
            $rows[$definition->group()][] = [
                'definition' => $definition,
                'effective' => $effective,
            ];
        }
        ksort($rows);

        return view('admin.settings.index', [
            'groups' => $rows,
            'scope' => $scope,
            'search' => $search,
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse {
        Gate::authorize(Permission::PlatformSettingsManage->value);
        $definition = $this->definitionOr404($key);
        $scope = $this->requestedScope($request);

        $raw = $request->input('value');
        $value = $this->castValue($definition->type, $raw);

        try {
            $this->registry->set($key, $value, $scope, $this->organizationFor($scope), $request->user()?->id);
        } catch (ValidationException $e) {
            return $this->redirectBack($request)->with('error', implode(' ', $e->validator->errors()->all()));
        } catch (\InvalidArgumentException $e) {
            return $this->redirectBack($request)->with('error', ErrorText::for($e));
        }

        return $this->redirectBack($request)->with('status', __('settingsregistry.flash.saved', ['key' => $key]));
    }

    public function reset(Request $request, string $key): RedirectResponse {
        Gate::authorize(Permission::PlatformSettingsManage->value);
        abort_unless($this->registry->has($key), 404);
        $scope = $this->requestedScope($request);

        $this->registry->reset($key, $scope, $this->organizationFor($scope));

        return $this->redirectBack($request)->with('status', __('settingsregistry.flash.reset', ['key' => $key]));
    }

    /**
     * Konfigurationsstand-Export (Feature 067 P5; Vollaudit 2026-07, N20):
     * alle Registry-Keys des Scopes mit Effektivwert (sensible Werte über
     * {@see \App\Settings\EffectiveValue::exportValue()} maskiert) als
     * JSON-Download; der Abruf wird auditiert.
     */
    public function export(Request $request): \Symfony\Component\HttpFoundation\Response {
        Gate::authorize(Permission::PlatformSettingsManage->value);

        $scope = $this->requestedScope($request);
        $organization = $scope === SettingScope::Organization ? $this->currentOrganizationOrNull() : null;

        $entries = [];
        foreach ($this->registry->forScope($scope) as $key => $definition) {
            $effective = $this->registry->effective($key, $organization);
            $entries[$key] = [
                'group' => $definition->group(),
                'type' => $definition->type->value,
                'source' => $effective->source->value,
                'value' => $effective->exportValue(),
            ];
        }
        ksort($entries);

        $user = $request->user();
        AuditLog::query()->create([
            'organization_id' => $user?->organization_id,
            'user_id' => $user?->id,
            'event' => 'settings.exported',
            'auditable_type' => MorphMap::stableKey(SystemSetting::class),
            'auditable_id' => 0,
            'changes' => ['scope' => $scope->value, 'keys' => count($entries)],
        ]);

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'scope' => $scope->value,
            'organization_id' => $organization?->id,
            'app_version' => (string) config('app.version', 'dev'),
            'settings' => $entries,
        ];

        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename="settings-' . $scope->value . '-' . Tz::now()->format('Ymd_His') . '.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Änderungsverlauf eines System-Keys (Effektivwert-Erklärung, DoD). */
    public function history(string $key): View {
        Gate::authorize(Permission::PlatformSettingsManage->value);
        $definition = $this->definitionOr404($key);

        $settingIds = SystemSetting::query()->where('key', $key)->pluck('id');
        $logs = AuditLog::query()
            ->where('auditable_type', MorphMap::stableKey(SystemSetting::class))
            ->whereIn('auditable_id', $settingIds->isEmpty() ? [0] : $settingIds)
            ->latest('id')
            ->limit(20)
            ->get();

        return view('admin.settings._history_dialog', [
            'definition' => $definition,
            'logs' => $logs,
        ]);
    }

    /**
     * Registry-Definition oder 404: nicht registrierte Keys sind keine
     * erreichbare Ressource, daher NotFound statt ungefangener Registry-
     * Exception (die sonst als 500 durchschlägt).
     */
    private function definitionOr404(string $key): SettingDefinition {
        abort_unless($this->registry->has($key), 404);

        return $this->registry->definition($key);
    }

    /**
     * Gewünschter Geltungsbereich — mit Betreiber-Vorbehalt für „System".
     *
     * Der System-Scope schreibt in `system_settings` und gilt damit für die
     * **gesamte Installation** (u. a. `updates.feed_url` und die Webhook-Ziele
     * der Problemberichte, die serverseitig abgerufen werden). Das ist keine
     * Mandanten-Einstellung (Sicherheitsscan 2026-08-23, S-02). Zweite
     * Schranke neben dem entzogenen `platform.*`-Recht: hier hängt eine
     * Rechteänderung nicht an der Seeder-Ausführung.
     */
    private function requestedScope(Request $request): SettingScope {
        if ($request->input('scope') === SettingScope::Organization->value) {
            return SettingScope::Organization;
        }

        $isOperator = $this->isPlatformOperator();

        // Ohne Betreiber-Kennung bleibt der Blick auf der eigenen
        // Organisation. Wer den System-Scope ausdrücklich anfordert, bekommt
        // 403 — wer ihn nur als Vorgabe erbt, seine eigenen Einstellungen.
        if (! $isOperator) {
            abort_if($request->input('scope') === SettingScope::System->value, 403);

            return SettingScope::Organization;
        }

        return SettingScope::System;
    }

    private function organizationFor(SettingScope $scope): ?Organization {
        return $scope === SettingScope::Organization ? $this->currentOrganizationOrNull() : null;
    }

    private function castValue(SettingType $type, mixed $raw): mixed {
        return match ($type) {
            SettingType::Boolean => StringHelper::parseBool($raw) ?? false,
            SettingType::Integer, SettingType::Duration => $raw === null || $raw === '' ? null : (int) $raw,
            SettingType::Decimal => $raw === null || $raw === '' ? null : (float) $raw,
            SettingType::Json => is_string($raw) ? (json_decode($raw, true) ?? $raw) : $raw,
            default => $raw === '' ? null : $raw,
        };
    }

    private function redirectBack(Request $request): RedirectResponse {
        return redirect()->route('admin.settings.index', array_filter([
            'scope' => $request->input('scope'),
            'q' => $request->input('q'),
        ]));
    }
}
