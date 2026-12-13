<?php
/*
 * Created on   : Fri May 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DateRangeController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\UI;

use App\Http\Controllers\Controller;
use App\Services\UI\DateRangeContext;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class DateRangeController extends Controller {
    public function update(Request $request, DateRangeContext $context): RedirectResponse {
        $data = $request->validate([
            'preset' => ['required', 'string', Rule::in(DateRangeContext::PRESETS)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $context->set(
            (string) $data['preset'],
            isset($data['from']) ? (string) $data['from'] : null,
            isset($data['to']) ? (string) $data['to'] : null,
        );

        return $this->backToPage();
    }

    public function shift(Request $request, DateRangeContext $context): RedirectResponse {
        $data = $request->validate([
            'direction' => ['required', Rule::in(['prev', 'next'])],
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        // Geblättert wird ab dem angezeigten Zeitraum, auch wenn er aus der Adresse stammt.
        if (isset($data['from'], $data['to'])) {
            $context->set(DateRangeContext::PRESET_CUSTOM, (string) $data['from'], (string) $data['to']);
        }
        $context->shift($data['direction'] === 'next' ? 1 : -1);

        return $this->backToPage();
    }

    /** Reiter und Seitenzahl des bisherigen Zeitraums: Nach einer neuen Wahl beginnt die Seite von vorn. */
    private const array TAB_PARAMETERS = ['page', 'period', 'day', 'date'];

    /** Die neue Wahl löst einen Zeitraum in der Adresse ab, ebenso Reiter und Seitenzahl. */
    private function backToPage(): RedirectResponse {
        $page = Request::create(url()->previous());
        // Ein signierter Ausschnitt gilt nur mit unveränderter Adresse.
        if ($page->query->count() === 0 || $page->query->has('signature')) {
            return redirect()->back();
        }
        $replaced = array_keys(DateRangeContext::addressParameters($page));
        $kept = Arr::query(Arr::except($page->query->all(), [...$replaced, ...self::TAB_PARAMETERS]));

        return redirect()->to($page->url() . ($kept === '' ? '' : '?' . $kept));
    }
}
