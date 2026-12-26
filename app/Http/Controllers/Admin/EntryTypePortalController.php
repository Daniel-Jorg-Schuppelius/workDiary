<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : EntryTypePortalController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Diary\Status;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Classification\EntryType;
use App\Services\Diary\OrderService;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Eintragsart im Kundenportal (Feature 218, MVP-2072/2073): sichtbar ja/nein,
 * Stufen aus dem Status und der Status nach einer Kundenfreigabe. Nur
 * Eintragsarten der eigenen Organisation.
 */
class EntryTypePortalController extends Controller {
    use ResolvesCurrentOrganization;

    public const int MAX_STAGES = 8;

    public function edit(EntryType $entryType): View {
        $this->authorizeType($entryType);
        $stages = $entryType->hasOwnPortalStages() ? $entryType->portalStages() : [];

        return view('admin.entry-types._portal_dialog', [
            'entryType' => $entryType,
            'stages' => array_pad($stages, self::MAX_STAGES, ['label' => '', 'statuses' => []]),
            'defaults' => EntryType::defaultPortalStages(),
            'statuses' => array_map(static fn (Status $status): array => ['slug' => $status->slug(), 'label' => $status->label()], array_values(array_filter(Status::cases(), static fn (Status $status): bool => $status !== Status::Cancelled))),
            'targets' => OrderService::CUSTOMER_APPROVAL_TARGETS,
        ]);
    }

    public function update(Request $request, EntryType $entryType): RedirectResponse {
        $this->authorizeType($entryType);
        $slugs = array_map(static fn (Status $status): string => $status->slug(), Status::cases());
        $data = $request->validate([
            'is_portal_visible' => ['sometimes', 'boolean'],
            'stages' => ['nullable', 'array', 'max:' . self::MAX_STAGES],
            'stages.*.label' => ['nullable', 'string', 'max:60'],
            'stages.*.statuses' => ['nullable', 'array'],
            'stages.*.statuses.*' => ['string', Rule::in($slugs)],
            'approval_next_status' => ['nullable', 'integer', Rule::in(array_map(static fn (Status $status): int => $status->value, OrderService::CUSTOMER_APPROVAL_TARGETS))],
        ]);

        $stages = [];
        $taken = [];
        foreach ((array) ($data['stages'] ?? []) as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            // Ein Status gehört zu genau einer Stufe: die erste Nennung gilt.
            $statuses = array_values(array_diff(array_unique(array_map('strval', (array) ($row['statuses'] ?? []))), $taken));
            if ($label === '' || $statuses === []) {
                continue;
            }
            $taken = [...$taken, ...$statuses];
            $stages[] = ['label' => $label, 'statuses' => $statuses];
        }

        $entryType->forceFill([
            'is_portal_visible' => $request->boolean('is_portal_visible'),
            'portal_stages' => $stages !== [] ? $stages : null,
            'approval_next_status' => isset($data['approval_next_status']) ? (int) $data['approval_next_status'] : null,
        ])->save();

        return back()->with('success', __('portal_flow.entry_type.flash.saved'));
    }

    private function authorizeType(EntryType $entryType): void {
        Gate::authorize('update', $entryType);
        // Globale Eintragsarten gehören keiner Organisation; ihre Portalstufen wären für alle gleich.
        abort_unless($entryType->organization_id !== null, 404);
        $this->assertSameOrganization($entryType);
    }
}
