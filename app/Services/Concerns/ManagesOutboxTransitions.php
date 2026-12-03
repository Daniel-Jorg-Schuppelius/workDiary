<?php
/*
 * Created on   : Thu Jul 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ManagesOutboxTransitions.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Gemeinsames Outbox-Skelett (C14): idempotentes Enqueue plus die vier
 * Statusübergänge, die Integration- und Inventory-Stack teilen. Enum-Klasse,
 * Entry-/Job-Klasse und Fehlertext-Normalisierung liefert der jeweilige
 * Service — Kompensationsziele bleiben je Stack fachlich getrennt.
 *
 * @template TEntry of Model
 */
trait ManagesOutboxTransitions {
    /**
     * Status-Enum des Stacks (Cases Pending/Processing/Confirmed/Failed/
     * CompensationRequired, string-backed).
     *
     * @return class-string<\BackedEnum>
     */
    abstract protected function outboxStatusEnum(): string;

    /** Fehlertext vor der Persistenz normalisieren (z. B. kürzen). */
    protected function normalizeOutboxError(string $error): string {
        return $error;
    }

    /**
     * Enqueue-Skelett: firstOrCreate über organization_id+idempotency_key;
     * der Delivery-Job läuft erst nach dem Commit (afterCommit), weil Enqueue
     * aus Business-Transaktionen aufgerufen wird — sonst sieht der Job den
     * Eintrag (Nicht-DB-Queue-Driver) noch nicht.
     *
     * @param class-string<TEntry> $entryClass
     * @param class-string $jobClass
     * @param array<string, mixed> $attributes
     * @return TEntry
     */
    protected function enqueueOutboxEntry(string $entryClass, string $jobClass, int $organizationId, string $idempotencyKey, array $attributes): Model {
        $status = $this->outboxStatusEnum();

        $entry = $entryClass::withoutGlobalScopes()->firstOrCreate(
            ['organization_id' => $organizationId, 'idempotency_key' => $idempotencyKey],
            $attributes + ['status' => $status::Pending->value, 'attempts' => 0],
        );

        if ($entry->wasRecentlyCreated) {
            $jobClass::dispatch($entry->id)->afterCommit();
        }

        return $entry;
    }

    /**
     * Bedingt statt über das geladene Modell (MVP-1907): hat der Aufräumlauf den Eintrag inzwischen als Fall gemeldet,
     * darf ein verspäteter Job nicht mehr senden.
     *
     * @param TEntry $entry
     */
    public function markProcessing(Model $entry): bool {
        $status = $this->outboxStatusEnum();

        $claimed = $entry->newQueryWithoutScopes()
            ->whereKey($entry->getKey())
            ->whereIn('status', [$status::Pending->value, $status::Processing->value, $status::Failed->value])
            ->increment('attempts', 1, ['status' => $status::Processing->value]);
        $entry->refresh();

        return $claimed === 1;
    }

    /**
     * Gibt einen hängenden Eintrag auf (Job verloren, MVP-1907). Bedingt auf Status und Alter: läuft doch noch eine
     * Zustellung, hat sie den Eintrag eben angefasst, und er bleibt; danach nimmt ihn kein Job mehr.
     *
     * @param TEntry $entry
     * @return bool false, wenn der Eintrag inzwischen weiterlief
     */
    public function giveUpStalled(Model $entry, CarbonInterface $untouchedSince, string $reason): bool {
        $status = $this->outboxStatusEnum();

        $given = $entry->newQueryWithoutScopes()
            ->whereKey($entry->getKey())
            ->where('status', $entry->getRawOriginal('status'))
            ->where('attempts', $entry->getRawOriginal('attempts'))
            ->where('updated_at', '<', $untouchedSince)
            ->update([
                'status' => $status::CompensationRequired->value,
                'last_error' => $this->normalizeOutboxError($reason),
            ]);
        $entry->refresh();

        return $given === 1;
    }

    /** @param TEntry $entry */
    public function markConfirmed(Model $entry): void {
        $status = $this->outboxStatusEnum();

        $entry->forceFill([
            'status' => $status::Confirmed,
            'last_error' => null,
            'confirmed_at' => Carbon::now(),
        ])->save();
    }

    /** @param TEntry $entry */
    public function markFailed(Model $entry, string $error): void {
        $status = $this->outboxStatusEnum();

        $entry->forceFill([
            'status' => $status::Failed,
            'last_error' => $this->normalizeOutboxError($error),
        ])->save();
    }

    /** @param TEntry $entry */
    public function markCompensationRequired(Model $entry, string $error): void {
        $status = $this->outboxStatusEnum();

        $entry->forceFill([
            'status' => $status::CompensationRequired,
            'last_error' => $this->normalizeOutboxError($error),
        ])->save();
    }
}
