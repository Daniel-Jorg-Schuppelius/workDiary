<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrderParkingController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Diary;

use App\Enums\Diary\ParkReason;
use App\Exceptions\OrderFlowException;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Services\Diary\Parking\OrderParking;
use App\Support\{ErrorText, Sqid, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Parken mit Wiedervorlage und Parken beenden (Feature 210, MVP-2046). */
class OrderParkingController extends Controller {
    use ResolvesCurrentOrganization;

    public function store(Request $request, DiaryEntry $diary, OrderParking $parking): RedirectResponse {
        Gate::authorize('pause', $diary);
        $tomorrow = Tz::today($this->currentOrganization())->addDay()->toDateString();
        $data = $request->validate([
            'reason' => ['required', Rule::enum(ParkReason::class)],
            'note' => ['nullable', 'string', 'max:2000'],
            'end' => ['required', 'in:date,document'],
            'until' => ['nullable', 'required_if:end,date', 'date_format:Y-m-d', 'after_or_equal:' . $tomorrow],
            'position' => ['nullable', 'required_if:end,document', 'string', 'max:64'],
        ]);

        $trigger = null;
        if ($data['end'] === 'document') {
            $positionId = Sqid::decodeOrNumeric(OrderDocumentRequest::class, (string) $data['position'], 0);
            $trigger = OrderDocumentRequest::query()->where('diary_entry_id', $diary->id)->find($positionId);
            if ($trigger === null) {
                return back()->withErrors(['position' => __('order_flow.error.trigger_not_open')]);
            }
        }

        try {
            $parking->park(
                $diary,
                $this->authUser(),
                ParkReason::from((string) $data['reason']),
                $data['note'] ?? null,
                $data['end'] === 'date' ? CarbonImmutable::parse((string) $data['until'], 'UTC') : null,
                $trigger,
            );
        } catch (OrderFlowException $e) {
            return back()->withErrors(['park' => ErrorText::for($e)]);
        }

        return back()->with('success', __('order_flow.flash.parked'));
    }

    public function destroy(DiaryEntry $diary, OrderParking $parking): RedirectResponse {
        Gate::authorize('pause', $diary);
        try {
            $parking->resume($diary, $this->authUser());
        } catch (OrderFlowException $e) {
            return back()->withErrors(['park' => ErrorText::for($e)]);
        }

        return back()->with('success', __('order_flow.flash.resumed'));
    }
}
