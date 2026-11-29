<?php
/*
 * Created on   : Fri Sep 04 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ResalePeriodsWidget.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Dashboard\Widgets;

use App\Dashboard\Widget;
use App\Enums\Dashboard\WidgetGroup;
use App\Enums\User\Permission;
use App\Models\Platform\User;
use App\Services\Reselling\Register\ResaleOverview;
use Illuminate\Contracts\View\View;

/** Reselling-Register (Feature 152, MVP-765): offene Abrechnungsperioden, unbestätigte Vorschläge, Abos ohne Halter. */
class ResalePeriodsWidget extends Widget {
    public function key(): string {
        return 'resale-periods';
    }

    public function label(): string {
        return (string) __('resale.widget.title');
    }

    public function icon(): string {
        return 'subscriptions';
    }

    public function defaultOrder(): int {
        return 136;
    }

    public function defaultHidden(): bool {
        return true;
    }

    public function group(): WidgetGroup {
        return WidgetGroup::Finance;
    }

    public function description(): ?string {
        return (string) __('resale.widget.description');
    }

    public function requiredModule(): ?string {
        return 'module.reselling';
    }

    public function requiredAbility(): ?string {
        return Permission::ResellingView->value;
    }

    public function render(User $user): View|string {
        // Dieselben Zähler wie Überblick, Kennzahl und Arbeitsvorrat (Karenz, geplante Perioden, nur Vorschläge).
        $summary = $user->organization !== null ? app(ResaleOverview::class)->build($user->organization)['summary'] : null;

        return view('dashboard.widgets.resale-periods', [
            'open' => $summary['open'] ?? 0,
            'openAmount' => $summary['open_amount'] ?? '',
            'proposed' => $summary['proposed'] ?? 0,
            'unassigned' => $summary['unassigned'] ?? 0,
            // Feature 185 (MVP-1412): Befunde Bestand ↔ Serienvorlagen — aus dem 60-s-Zähler (perfc-05), nicht je Dashboard neu gerechnet.
            'planIssues' => $user->organization !== null ? (int) array_sum(app(\App\Services\Reselling\Plan\PlanAudit::class)->countByKind($user->organization)) : 0,
        ]);
    }
}
