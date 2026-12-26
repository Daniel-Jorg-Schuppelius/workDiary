<?php
/*
 * Created on   : Thu Sep 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerRetentionPolicies.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\Retention;

use App\Services\Retention\Contracts\RetentionPolicyProvider;
use App\Services\Retention\RetentionPolicy;

/** Löschbereiche des Moduls (Aufbewahrung, Feature 130) — gemeldet über das Manifest (MVP-863). */
final class CustomerRetentionPolicies implements RetentionPolicyProvider {
    public function policies(): array {
        return [
            // Kundenstammdaten ohne Geschäftsvorfälle (Feature 130, MVP-694 —
            // H21): nur Review-Ausweis — Kandidaten sind Kunden OHNE Belege/
            // Zeiten (keine Rechnungen, auch keine gespiegelten Belege des
            // Buchhaltungsprogramms, keine Diary-Einträge, keine Zeiten auf
            // Kundenprojekten) und ohne Kontakt seit Frist (updated_at als
            // Anker). Strukturdaten (echte Projekte/Standorte/Assets/Portal-
            // Konten) blocken als Ausnahme — das vom CustomerObserver
            // auto-angelegte Standardprojekt zählt NICHT als Struktur und wird
            // beim Purge (nur leer) mitentfernt, sonst bliebe eine verwaiste
            // Hülle (FK SET NULL). Gelöscht wird ausschließlich nach der
            // zweistufigen Bestätigung.
            new RetentionPolicy(
                area: 'customer_master',
                modelClass: \App\Models\Customer\Customer::class,
                overdueQuery: fn($organization, $cutoff) => \App\Models\Customer\Customer::query()
                    ->withoutGlobalScopes()
                    ->where('organization_id', $organization->id)
                    ->where('updated_at', '<', $cutoff)
                    ->whereNotExists(fn($query) => $query->select(\Illuminate\Support\Facades\DB::raw(1))
                        ->from('diary_entries')->whereColumn('diary_entries.customer_id', 'customers.id'))
                    ->whereNotExists(fn($query) => $query->select(\Illuminate\Support\Facades\DB::raw(1))
                        ->from('invoices')->whereColumn('invoices.customer_id', 'customers.id'))
                    // Belege im Buchhaltungsprogramm zählen wie Rechnungen (MVP-1114).
                    ->whereNotIn('id', app(\App\Services\Billing\Contracts\ExternalRevenue::class)->customerIdsWithDocuments((int) $organization->id))
                    ->whereNotExists(fn($query) => $query->select(\Illuminate\Support\Facades\DB::raw(1))
                        ->from('time_entries')
                        ->join('projects', 'projects.id', '=', 'time_entries.project_id')
                        ->whereColumn('projects.customer_id', 'customers.id')),
                exempt: function (\App\Models\Customer\Customer $subject): ?string {
                    $structures = [
                        'Projekte' => \Illuminate\Support\Facades\DB::table('projects')->where('customer_id', $subject->id)->where('is_default', false),
                        'Standorte' => \Illuminate\Support\Facades\DB::table('sites')->where('customer_id', $subject->id),
                        'Assets' => \Illuminate\Support\Facades\DB::table('assets')->where('customer_id', $subject->id),
                        'Portal-Konten' => \Illuminate\Support\Facades\DB::table('users')->where('customer_id', $subject->id),
                    ];
                    foreach ($structures as $label => $query) {
                        if ($query->exists()) {
                            return "Verknüpfte Strukturdaten vorhanden ({$label}) — zuerst bereinigen.";
                        }
                    }

                    return null;
                },
                purge: function (\App\Models\Customer\Customer $subject): void {
                    \Illuminate\Support\Facades\DB::table('projects')
                        ->where('customer_id', $subject->id)
                        ->where('is_default', true)
                        ->whereNotExists(fn($query) => $query->select(\Illuminate\Support\Facades\DB::raw(1))
                            ->from('time_entries')->whereColumn('time_entries.project_id', 'projects.id'))
                        ->delete();
                    $subject->delete();
                },
            ),
            // Kundeneingänge (Feature 162): nur abgelehnte oder zurückgenommene,
            // Anker ist der Abschluss. Löschen über Eloquent räumt die Dateien
            // (HasAttachments) ab, Nachrichten und Journal folgen per Fremdschlüssel.
            new RetentionPolicy(
                area: 'customer_intakes',
                modelClass: \App\Models\Customer\CustomerIntake::class,
                overdueQuery: fn($organization, $cutoff) => \App\Models\Customer\CustomerIntake::query()
                    ->withoutGlobalScopes()
                    ->where('organization_id', $organization->id)
                    ->whereIn('status', [\App\Enums\Customer\IntakeStatus::Rejected->value, \App\Enums\Customer\IntakeStatus::Withdrawn->value])
                    ->where('closed_at', '<', $cutoff),
            ),
            // Phase 209: A — abgeschlossene Änderungsmeldungen aus dem Portal (Feature 218, MVP-2101), ab Abschluss.
            // Die Genehmigungen hängen per Morph ohne Fremdschlüssel daran und gehen mit.
            new RetentionPolicy(
                area: 'portal_change_requests',
                modelClass: \App\Models\Customer\PortalChangeRequest::class,
                overdueQuery: fn($organization, $cutoff) => \App\Models\Customer\PortalChangeRequest::query()
                    ->withoutGlobalScopes()
                    ->where('organization_id', $organization->id)
                    ->whereNotIn('status', \App\Enums\Customer\PortalChangeRequestStatus::openValues())
                    ->whereNotNull('closed_at')
                    ->where('closed_at', '<', $cutoff),
                purge: function (\App\Models\Customer\PortalChangeRequest $subject): void {
                    \Illuminate\Support\Facades\DB::transaction(function () use ($subject): void {
                        \App\Models\Approval\Approval::query()->withoutGlobalScopes()
                            ->where('approvable_type', \App\Support\MorphMap::alias(\App\Models\Customer\PortalChangeRequest::class))
                            ->where('approvable_id', $subject->id)
                            ->delete();
                        $subject->delete();
                    });
                },
            ),
        ];
    }
}
