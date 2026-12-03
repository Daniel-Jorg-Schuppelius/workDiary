<?php
/*
 * Created on   : Mon Jul 06 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TerminalIngestController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Platform\{Organization, User};
use App\Models\Time\{AttendanceTerminal, FlexBalance};
use App\Services\Absence\VacationBalanceService;
use App\Services\Attendance\TerminalStampService;
use App\Support\Tz;
use Illuminate\Http\{JsonResponse, Request};
use OpenApi\Attributes as OA;

/**
 * Ingest-Endpunkt für Hardware-Stempelterminals (Feature 061, MVP-130).
 * Sessionlos, ohne CSRF; Auth über Gerätetoken im Pfad (nur SHA-256-Hash
 * gespeichert). Badge-Scan → Anwesenheitsstempel via {@see TerminalStampService};
 * fremdes Token und unbekannter Badge werden abgewiesen und auditiert (DoD).
 */
class TerminalIngestController extends Controller {
    #[OA\Post(
        path: '/terminal/ingest/{token}',
        summary: 'Terminal-Ingest (Badge-Scan)',
        description: 'Auth über Gerätetoken im Pfad.',
        tags: ['Ingest'],
        parameters: [new OA\Parameter(name: 'token', in: 'path', required: true, description: 'Gerätetoken des Terminals', schema: new OA\Schema(type: 'string'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'badge_uid', type: 'string', description: 'Badge-Kennung (Alias: badge, credential)'),
            new OA\Property(property: 'personnel_number', type: 'string', nullable: true, description: 'Personalnummer — mit pin statt badge_uid (MVP-803)'),
            new OA\Property(property: 'pin', type: 'string', nullable: true, description: 'Terminal-PIN (4–8 Ziffern); nach 5 Fehlversuchen 15 Minuten gesperrt'),
            new OA\Property(property: 'event', type: 'string', default: 'toggle'),
            new OA\Property(property: 'event_type', type: 'string', enum: ['work', 'break', 'homeoffice', 'errand'], default: 'work'),
            new OA\Property(property: 'occurred_at', type: 'string', format: 'date-time', nullable: true),
            new OA\Property(property: 'event_id', type: 'string', nullable: true, description: 'Idempotenz-Schlüssel'),
            new OA\Property(property: 'queued', type: 'integer', nullable: true, description: 'Offline-Pufferstand des Terminals'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'OK (status-Feld, z. B. clocked_in/unknown_badge)'),
            new OA\Response(response: 401, description: 'Ungültiger Gerätetoken'),
            new OA\Response(response: 422, description: 'Badge-Kennung fehlt'),
            new OA\Response(response: 503, description: 'Wartungsmodus (Retry-After)'),
        ],
    )]
    public function __invoke(Request $request, string $token, TerminalStampService $service): JsonResponse {
        $terminal = AttendanceTerminal::query()->withoutGlobalScopes()
            ->where('token_hash', AttendanceTerminal::hashToken($token))
            ->where('active', true)
            ->first();
        if (! $terminal instanceof AttendanceTerminal) {
            return response()->json(['status' => 'invalid_token'], 401);
        }

        // Org-Kontext für nachgelagerte (scoped) Operationen binden.
        $organization = Organization::query()->whereKey($terminal->organization_id)->first();
        if ($organization instanceof Organization) {
            app()->instance('currentOrganization', $organization);

            // Wartungsmodus (Rang 65): Ingest pausiert nur bei explizitem block_ingest.
            if ($organization->maintenanceBlocksIngest()) {
                return response()->json(['status' => 'maintenance'], 503, ['Retry-After' => '3600']);
            }

            // Mandantensperre (Sicherheitsscan 2026-08-23, S-42):
            // `EnforceTenantStatus` greift nur bei angemeldeten Zugriffen —
            // ein Terminal hat keine Sitzung. Ohne diese Prüfung stempelte ein
            // suspendierter Mandant unbegrenzt weiter.
            if (! $organization->publicSurfacesAvailable()) {
                return response()->json(['status' => 'tenant_blocked'], 423, ['Retry-After' => '3600']);
            }
        }

        // MVP-516: `credential` als Alias (herstellerneutrale Terminals senden
        // die Kennung teils unter diesem Namen, vgl. Feature 103).
        $badgeUid = trim((string) ($request->input('badge_uid') ?? $request->input('badge') ?? $request->input('credential') ?? ''));
        // MVP-803: Personalnummer + PIN als Ersatz für einen vergessenen Ausweis.
        $personnelNumber = trim((string) $request->input('personnel_number', ''));
        $pin = (string) $request->input('pin', '');
        $usesPin = $badgeUid === '' && $personnelNumber !== '' && $pin !== '';
        if ($badgeUid === '' && ! $usesPin) {
            return response()->json(['status' => 'missing_badge'], 422);
        }

        // Ereignistyp work (Default), break oder homeoffice/errand (MVP-532);
        // unbekannt → work (alte Terminals senden das Feld nicht).
        $eventType = strtolower(trim((string) ($request->input('event_type') ?? 'work')));
        if (! in_array($eventType, ['break', 'homeoffice', 'errand'], true)) {
            $eventType = 'work';
        }

        // Optionaler Offline-Pufferstand des Terminals (MVP-516, Diagnose).
        $queued = $request->has('queued') && is_numeric($request->input('queued'))
            ? (int) $request->input('queued')
            : null;

        $arguments = [
            (string) ($request->input('event') ?? 'toggle'),
            $request->has('occurred_at') ? (string) $request->input('occurred_at') : null,
            $request->has('event_id') ? (string) $request->input('event_id') : null,
            $eventType,
            $queued,
        ];
        $result = $usesPin
            ? $service->stampWithPin($terminal, $personnelNumber, $pin, ...$arguments)
            : $service->stamp($terminal, $badgeUid, ...$arguments);
        $status = $result['status'];

        // Manipulationsversuch nachvollziehbar machen (ohne Klartext-Kennung).
        if ($status === 'unknown_badge') {
            $terminal->audit('terminal.unknown_badge', ['terminal_id' => (int) $terminal->id]);
        }

        $payload = ['status' => $status];
        // Bei PIN-Stempelungen bleibt die Anzeige leer: ein erratener Treffer
        // verriete sonst Name, Gleitzeit- und Urlaubssaldo
        // (Sicherheitsaudit 2026-09-17, kiosk-1).
        if (! $usesPin && $terminal->show_status && $result['user'] !== null && in_array($status, ['clocked_in', 'clocked_out', 'break_started', 'break_ended', 'homeoffice_started', 'homeoffice_ended', 'errand_started', 'errand_ended'], true)) {
            $payload += $this->statusInfo($result['user']);
        }

        return response()->json($payload);
    }

    /**
     * MVP-516: Statusinformationen fürs Terminal-Display — nur je Terminal
     * opt-in (`show_status`, Standard AUS: die Anzeige am Gerät ist für
     * Umstehende sichtbar) und nur nach erfolgreichem Badge-Match.
     *
     * @return array<string, mixed>
     */
    private function statusInfo(User $user): array {
        $info = ['employee' => (string) $user->name];

        if ($user->isFlexEligible()) {
            // Jüngste FlexBalance-Zeile trägt den kumulierten Saldo
            // (gleiche Lesart wie die Urlaub-&-Flex-Auswertung).
            $latest = FlexBalance::query()
                ->where('user_id', $user->id)
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->first(['balance_minutes']);
            if ($latest !== null) {
                $info['flex_balance_minutes'] = (int) $latest->balance_minutes;
            }
        }

        $balance = app(VacationBalanceService::class)->balanceFor((int) $user->id, Tz::today()->year);
        if ($balance->hasEntitlement) {
            $info['vacation_days_remaining'] = $balance->remainingDays();
        }

        // MVP-526: Zusatz-Zeitkonten mit Terminal-Freigabe (jüngster Stand).
        $accounts = \App\Models\Time\TimeAccount::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $user->organization_id)
            ->where('is_active', true)
            ->where('show_on_terminal', true)
            ->get();
        foreach ($accounts as $account) {
            $latest = \App\Models\Time\TimeAccountBalance::query()
                ->withoutGlobalScopes()
                ->where('time_account_id', $account->getKey())
                ->where('user_id', $user->getKey())
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->first();
            $info['time_accounts'][] = [
                'code' => $account->code,
                'name' => $account->name,
                'balance' => $latest !== null ? (float) $latest->balance : 0.0,
                'formatted' => $account->unit->format($latest !== null ? (float) $latest->balance : 0.0),
            ];
        }

        return $info;
    }
}
