<?php
/*
 * Created on   : Fri Oct 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkQueueManifest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Modules\Manifests;

use App\Enums\Modules\ModuleKind;
use App\Modules\Manifest;

/**
 * Zentraler Arbeitsvorrat (Feature 179): Erweiterungspunkt `WorkItemSource`,
 * Liste und Dashboard-Kachel. Die Quellen melden die Fachmodule an.
 * Liegezeit (MVP-1670): Kennzahl „ruhende Vorgänge“ der Leitungssicht.
 */
final class WorkQueueManifest extends Manifest {
    public function code(): string {
        return 'work-queue';
    }

    public function kind(): ModuleKind {
        return ModuleKind::Platform;
    }

    public function label(): string {
        return 'Arbeitsvorrat';
    }

    /** @return list<string> */
    public function folders(): array {
        return [
            'WorkQueue',
        ];
    }

    /** @return list<string> Nur zur Doku: Plattformrouten sind nicht lizenzgebunden. */
    public function routePatterns(): array {
        return [
            'work-queue.*',
            // Phase 206: Fragen und Übergabe
            'work-questions.*',
        ];
    }

    /** @return list<string> */
    public function tables(): array {
        return [
            // Phase 206: Fragen und Übergabe — Fragen an eine Person, ihr Verlauf, Versandbuch der Tageskurzfassung.
            'work_questions',
            'work_question_events',
            'work_digest_deliveries',
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function extensions(): array {
        return [
            // Ruhende Vorgänge des Betrachters in der Leitungssicht (Feature 179/184, MVP-1670).
            \App\Services\Reporting\Contracts\ManagementKpiSource::class => [
                \App\Services\WorkQueue\Management\DormantWorkKpiSource::class,
            ],
            // Phase 206: Fragen und Übergabe — „Fragen an mich“; Rückfragen landen bei der Vertretung.
            \App\Services\WorkQueue\Contracts\WorkItemSource::class => [
                \App\Services\WorkQueue\Questions\WorkQuestionWorkItemSource::class,
            ],
            \App\Services\Delegation\Contracts\DelegableWork::class => [
                \App\Services\WorkQueue\Questions\WorkQuestionWorkItemSource::class,
            ],
            // Phase 206: Fragen und Übergabe (MVP-2056) — offene Fragen auf dem Übergabezettel, Fragen in „Neu seit“.
            \App\Services\Delegation\Contracts\HandoverSection::class => [
                \App\Services\WorkQueue\Questions\OpenQuestionsHandoverSection::class,
            ],
            \App\Services\Timeline\Contracts\SinceVisitSource::class => [
                \App\Services\WorkQueue\Questions\WorkQuestionSinceVisitSource::class,
            ],
            // Phase 209: offene Fragen an die austretende Person gehen an die Nachfolge (MVP-2106).
            \App\Services\Org\Contracts\OffboardingHandover::class => [
                \App\Services\WorkQueue\Questions\OpenQuestionsOffboardingHandover::class,
            ],
        ];
    }
}
