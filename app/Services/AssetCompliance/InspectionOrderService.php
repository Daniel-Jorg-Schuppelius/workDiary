<?php
/*
 * Created on   : Sun Sep 27 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InspectionOrderService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\AssetCompliance;

use App\Enums\AssetCompliance\{AssetInspectionOrderStatus, AssetInspectionResult, AssetInspectionScheduleStatus};
use App\Mail\InspectionOrderMail;
use App\Models\AssetCompliance\{AssetComplianceAssignment, AssetInspectionOrder, AssetInspectionOrderItem, AssetInspectionSchedule};
use App\Models\Platform\{Organization, User};
use App\Models\Supplier\Supplier;
use App\Services\Attachments\FileAttacher;
use App\Services\Concerns\AssertsValidatedTransition;
use App\Support\Tz;
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Mail, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Prüfaufträge an Dienstleister (MVP-938): fällige Prüftermine gehen per
 * Link an einen Prüfdienstleister, der ein Angebot abgibt und nach der
 * Annahme je Prüfmittel Ergebnis, Datum, Gültigkeit und Zertifikat meldet.
 * Übernommen wird über {@see AssetComplianceService::recordInspection()}.
 */
final class InspectionOrderService {
    use AssertsValidatedTransition;

    public const int LINK_DAYS = 90;

    public function __construct(
        private readonly AssetComplianceService $compliance,
        private readonly FileAttacher $files,
    ) {}

    /** @param list<int> $scheduleIds */
    public function create(Organization $organization, Supplier $supplier, string $title, string $email, array $scheduleIds, User $actor): AssetInspectionOrder {
        $token = Str::lower(Str::random(40));

        return DB::transaction(function () use ($organization, $supplier, $title, $email, $scheduleIds, $actor, $token): AssetInspectionOrder {
            $schedules = AssetInspectionSchedule::query()
                ->whereIn('id', $scheduleIds)
                ->whereIn('status', AssetInspectionScheduleStatus::orderableValues())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if ($schedules->isEmpty()) {
                throw ValidationException::withMessages(['schedule_ids' => __('inspection_order.error.no_schedules')]);
            }
            $this->assertNotHeld($schedules);

            $order = AssetInspectionOrder::query()->create([
                'organization_id' => $organization->id,
                'supplier_id' => $supplier->id,
                'title' => $title,
                'status' => AssetInspectionOrderStatus::Requested,
                'token_hash' => CryptoHelper::hash($token),
                'recipient_email' => $email,
                'expires_at' => now()->addDays(self::LINK_DAYS),
                'created_by' => $actor->id,
            ]);
            foreach ($schedules as $schedule) {
                $order->items()->create([
                    'organization_id' => $organization->id,
                    'asset_inspection_schedule_id' => $schedule->id,
                    'asset_compliance_assignment_id' => $schedule->asset_compliance_assignment_id,
                    'asset_id' => $schedule->asset_id,
                ]);
                $schedule->forceFill(['status' => AssetInspectionScheduleStatus::Announced->value])->save();
            }
            Mail::to($email)->queue(new InspectionOrderMail((int) $order->id, $token));

            return $order;
        });
    }

    /**
     * Ein Termin gehört in höchstens einen vergebenen Auftrag (MVP-1935): Sonst kämen zwei Dienstleister zur selben Prüfung.
     *
     * @param Collection<int, AssetInspectionSchedule> $schedules gesperrt
     */
    private function assertNotHeld(Collection $schedules, ?AssetInspectionOrder $except = null): void {
        $held = AssetInspectionSchedule::heldBy(AssetInspectionOrderStatus::committedValues(), $except)
            ->whereIn('asset_inspection_schedule_id', $schedules->modelKeys())
            ->with(['order:id,title', 'asset:id,name'])
            ->orderBy('id')
            ->first();
        if ($held !== null) {
            throw ValidationException::withMessages(['schedule_ids' => __('inspection_order.error.held', [
                'asset' => (string) $held->asset?->name,
                'order' => (string) $held->order?->title,
            ])]);
        }
    }

    public function resolve(string $token): ?AssetInspectionOrder {
        $order = AssetInspectionOrder::findByAccessToken($token);

        return $order !== null && $order->expires_at->isFuture()
            && in_array($order->status, [AssetInspectionOrderStatus::Requested, AssetInspectionOrderStatus::Offered, AssetInspectionOrderStatus::Accepted, AssetInspectionOrderStatus::Reported], true) ? $order : null;
    }

    /** @param array{offer_amount: string, offer_planned_on: string, offer_note?: ?string} $data */
    public function offer(AssetInspectionOrder $order, array $data): AssetInspectionOrder {
        if ($order->status === AssetInspectionOrderStatus::Offered) {
            $order->status = AssetInspectionOrderStatus::Requested;
        }
        $this->assertValidatedTransition($order->status, AssetInspectionOrderStatus::Offered, 'inspection_order.error.transition');
        $order->forceFill([
            'status' => AssetInspectionOrderStatus::Offered,
            'offer_amount' => $data['offer_amount'],
            'currency' => 'EUR',
            'offer_planned_on' => $data['offer_planned_on'],
            'offer_note' => $data['offer_note'] ?? null,
            'offered_at' => now(),
        ])->save();

        return $order;
    }

    public function decide(AssetInspectionOrder $order, bool $accept, User $actor): AssetInspectionOrder {
        $target = $accept ? AssetInspectionOrderStatus::Accepted : AssetInspectionOrderStatus::Requested;
        $this->assertValidatedTransition($order->status, $target, 'inspection_order.error.transition');
        DB::transaction(function () use ($order, $target, $accept, $actor): void {
            if ($accept) {
                // Alle Termine des Auftrags sperren: zwei Annahmen desselben Termins warten aufeinander.
                $this->assertNotHeld($this->schedulesOf($order, AssetInspectionScheduleStatus::cases()), $order);
            }
            $order->forceFill(['status' => $target, 'accepted_at' => $accept ? now() : null, 'accepted_by' => $accept ? $actor->id : null])->save();
            if (! $accept) {
                return;
            }
            // Angenommener Auftrag: die Termine sind in Arbeit (MVP-1620) und liegen auf dem vereinbarten
            // Tag, auch wenn sie bis zur Annahme schon als versäumt galten.
            foreach ($this->schedulesOf($order, [AssetInspectionScheduleStatus::Announced, AssetInspectionScheduleStatus::Missed]) as $schedule) {
                $schedule->forceFill([
                    'status' => AssetInspectionScheduleStatus::InProgress->value,
                    'planned_on' => $order->offer_planned_on?->toDateString() ?? $schedule->planned_on?->toDateString(),
                ])->save();
            }
        });
        $order->audit($accept ? 'inspection_order.accepted' : 'inspection_order.offer_rejected', ['offer_amount' => $order->offer_amount]);

        return $order;
    }

    /**
     * Rückmeldung des Dienstleisters je Prüfmittel (Schlüssel = Sqid der Position).
     *
     * @param array<string, array{result?: ?string, performed_on?: ?string, valid_until?: ?string, certificate_no?: ?string, note?: ?string}> $items
     * @param array<string, UploadedFile> $certificates
     */
    public function report(AssetInspectionOrder $order, array $items, array $certificates): AssetInspectionOrder {
        $this->assertValidatedTransition($order->status, AssetInspectionOrderStatus::Reported, 'inspection_order.error.transition');

        return DB::transaction(function () use ($order, $items, $certificates): AssetInspectionOrder {
            $reported = 0;
            foreach ($order->items()->get() as $item) {
                $row = $items[$item->sqid] ?? null;
                if (! is_array($row)) {
                    continue;
                }
                $result = (string) ($row['result'] ?? '');
                if (AssetInspectionResult::tryFrom($result) === null) {
                    continue;
                }
                $item->forceFill([
                    'result' => $result,
                    'performed_on' => $row['performed_on'] ?? Tz::today($order->organization)->toDateString(),
                    'valid_until' => $row['valid_until'] ?? null,
                    'certificate_no' => $row['certificate_no'] ?? null,
                    'note' => $row['note'] ?? null,
                ])->save();
                if (isset($certificates[$item->sqid])) {
                    $this->files->store($item, $certificates[$item->sqid], null);
                }
                $reported++;
            }
            if ($reported === 0) {
                throw ValidationException::withMessages(['items' => __('inspection_order.error.nothing_reported')]);
            }
            $order->forceFill(['status' => AssetInspectionOrderStatus::Reported, 'reported_at' => now()])->save();

            return $order;
        });
    }

    /**
     * Übernahme der gemeldeten Ergebnisse als Prüfereignisse (Zertifikat samt Datei und Prüfsumme).
     *
     * @return array{events: int, released: int} übernommene Prüfungen und wieder planbare Termine ohne Ergebnis
     */
    public function takeOver(AssetInspectionOrder $order, User $actor): array {
        $supplierName = (string) $order->supplier?->name;

        return DB::transaction(function () use ($order, $actor, $supplierName): array {
            // Unter der Sperre prüfen: zwei gleichzeitige Übernahmen legten sonst jedes
            // Prüfereignis doppelt an (Konsolidierungs-Audit 2026-10, k3-4).
            AssetInspectionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->refresh();
            $this->assertValidatedTransition($order->status, AssetInspectionOrderStatus::Completed, 'inspection_order.error.transition');

            $count = 0;
            foreach ($order->items()->with(['assignment', 'attachments'])->whereNotNull('result')->whereNull('asset_inspection_event_id')->get() as $item) {
                $assignment = $item->assignment;
                if (! $assignment instanceof AssetComplianceAssignment) {
                    continue;
                }
                $file = $item->attachments->first();
                $content = $file !== null ? Storage::disk($file->disk)->get($file->path) : null;
                $event = $this->compliance->recordInspection($assignment, $actor, [
                    'result' => $item->result,
                    'performed_at' => $item->performed_on?->toDateString(),
                    'valid_until' => $item->valid_until?->toDateString(),
                    'schedule_id' => $item->asset_inspection_schedule_id,
                    'external_inspector_name' => $supplierName,
                    'note' => $item->note,
                    'certificate' => $item->certificate_no !== null ? [
                        'certificate_no' => $item->certificate_no,
                        'issuer' => $supplierName,
                        'issued_on' => $item->performed_on?->toDateString(),
                        'valid_until' => $item->valid_until?->toDateString(),
                        'sha256' => $content !== null ? CryptoHelper::hash($content) : null,
                    ] : null,
                ]);
                if ($file !== null && $content !== null) {
                    $this->files->storeContent($event, $content, $file->original_name, $file->mime, $actor->id);
                }
                $item->forceFill(['asset_inspection_event_id' => $event->id])->save();
                $count++;
            }
            $order->forceFill(['status' => AssetInspectionOrderStatus::Completed, 'completed_at' => now()])->save();
            // Termine ohne gemeldetes Ergebnis sind nicht geprüft und müssen neu vergeben werden können (MVP-1946).
            $released = $this->release($order, $this->schedulesOf(
                $order,
                [AssetInspectionScheduleStatus::Announced, AssetInspectionScheduleStatus::InProgress, AssetInspectionScheduleStatus::Missed],
                withoutEvent: true,
            ));
            $order->audit('inspection_order.completed', ['events' => $count, 'released' => $released]);

            return ['events' => $count, 'released' => $released];
        });
    }

    public function cancel(AssetInspectionOrder $order, User $actor): void {
        $this->assertValidatedTransition($order->status, AssetInspectionOrderStatus::Cancelled, 'inspection_order.error.transition');
        DB::transaction(function () use ($order): void {
            $order->forceFill(['status' => AssetInspectionOrderStatus::Cancelled])->save();
            $this->release($order, $this->schedulesOf($order, [AssetInspectionScheduleStatus::Announced, AssetInspectionScheduleStatus::InProgress, AssetInspectionScheduleStatus::Missed]));
        });
        $order->audit('inspection_order.cancelled', []);
    }

    /**
     * Termine geschlossener Aufträge, die ohne Prüfung „in Durchführung“ stehen blieben (Übernahmen vor MVP-1946); der
     * nächtliche Fristenlauf gibt sie frei.
     */
    public function releaseLeftovers(Organization $organization): int {
        $orders = AssetInspectionOrder::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereIn('status', [AssetInspectionOrderStatus::Completed->value, AssetInspectionOrderStatus::Cancelled->value])
            ->whereHas('items', static fn (Builder $items) => $items->withoutGlobalScopes()
                ->whereNull('asset_inspection_event_id')
                ->whereHas('schedule', static fn (Builder $schedules) => $schedules->withoutGlobalScopes()->where('status', AssetInspectionScheduleStatus::InProgress->value)))
            ->orderBy('id')
            ->get();

        return $orders->sum(fn (AssetInspectionOrder $order): int => DB::transaction(
            fn (): int => $this->release($order, $this->schedulesOf($order, [AssetInspectionScheduleStatus::InProgress])),
        ));
    }

    /**
     * Gibt Termine eines geschlossenen Auftrags frei: wieder „Geplant“, ohne den Tag, der mit diesem Dienstleister
     * vereinbart war. Ist der Termin bei einem zweiten Dienstleister angefragt (Altbestand: auch vergeben), gilt dessen Stand.
     *
     * @param  Collection<int, AssetInspectionSchedule>  $schedules  gesperrt
     */
    private function release(AssetInspectionOrder $order, Collection $schedules): int {
        $others = AssetInspectionSchedule::heldBy(AssetInspectionOrderStatus::openValues(), $order)
            ->whereIn('asset_inspection_schedule_id', $schedules->modelKeys())
            ->with('order')
            ->orderBy('id')
            ->get()
            ->groupBy('asset_inspection_schedule_id');
        $released = 0;
        foreach ($schedules as $schedule) {
            // Der vereinbarte Tag gilt mit dem geschlossenen Auftrag nicht mehr.
            $agreed = $order->accepted_at !== null && $order->offer_planned_on !== null
                && $schedule->planned_on?->toDateString() === $order->offer_planned_on->toDateString();
            $holders = $others->get($schedule->id);
            $stillCommitted = $holders?->first(static fn (AssetInspectionOrderItem $item): bool => $item->order?->accepted_at !== null);
            $stillAgreed = $stillCommitted?->order?->offer_planned_on;
            $schedule->forceFill([
                'status' => match (true) {
                    $holders === null => AssetInspectionScheduleStatus::Planned->value,
                    // Nur noch angefragt: der vergebene Auftrag war dieser.
                    $stillCommitted === null && $schedule->status === AssetInspectionScheduleStatus::InProgress => AssetInspectionScheduleStatus::Announced->value,
                    default => $schedule->status->value,
                },
                'planned_on' => ($agreed ? $stillAgreed : $schedule->planned_on)?->toDateString(),
            ])->save();
            $released += $schedule->wasChanged('status') ? 1 : 0;
        }

        return $released;
    }

    /**
     * Prüftermine des Auftrags in den genannten Zuständen, gesperrt; `$withoutEvent` nur die ohne übernommene Prüfung.
     *
     * @param  list<AssetInspectionScheduleStatus>  $statuses
     * @return Collection<int, AssetInspectionSchedule>
     */
    private function schedulesOf(AssetInspectionOrder $order, array $statuses, bool $withoutEvent = false): Collection {
        return AssetInspectionSchedule::query()
            ->whereIn('id', $order->items()
                ->whereNotNull('asset_inspection_schedule_id')
                ->when($withoutEvent, static fn (Builder $items) => $items->whereNull('asset_inspection_event_id'))
                ->pluck('asset_inspection_schedule_id'))
            ->whereIn('status', array_map(static fn (AssetInspectionScheduleStatus $status): string => $status->value, $statuses))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }
}
