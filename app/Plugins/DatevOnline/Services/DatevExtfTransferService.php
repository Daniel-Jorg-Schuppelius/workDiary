<?php
/*
 * Created on   : Fri Oct 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DatevExtfTransferService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\DatevOnline\Services;

use APIToolkit\Exceptions\NotFoundException;
use App\Enums\Finance\DatevBatchStatus;
use App\Models\Finance\DatevBookingBatch;
use App\Plugins\DatevOnline\Api\DatevOnlineClientFactory;
use App\Plugins\DatevOnline\Enums\{DatevTransferKind, DatevTransferStatus};
use App\Plugins\DatevOnline\Exceptions\DatevOnlineException;
use App\Plugins\DatevOnline\Models\{DatevOnlineConnection, DatevOnlineTransfer};
use App\Services\Finance\DatevBookingService;
use Datev\API\Online\Endpoints\AccountingExtfFiles\ExtfFilesEndpoint;
use Datev\API\Online\OnlineService;
use Datev\Entities\Online\AccountingExtfFiles\Jobs\ExtfJob;
use Datev\Enums\Online\ExtfJobResult;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Buchungsstapel per EXTF-Import (accounting:extf-files) statt Download
 * (MVP-122). Übertragen wird die beim Abschluss gespeicherte Datei
 * unverändert; DATEV verarbeitet sie als Job, dessen Ergebnis der nächtliche
 * Lauf oder ein Klick abfragt.
 *
 * Fehlgeschlagen heißt ein Import nur, wenn DATEV das sagt: Der Status gibt den
 * Stapel zur erneuten Übertragung frei, und ein doppelt importierter Stapel
 * wäre doppelt gebucht. Lässt sich das Ergebnis nicht lesen, gilt der Stapel
 * als übertragen, mit dem Hinweis, in DATEV nachzusehen.
 */
class DatevExtfTransferService {
    /** So lange wird ein Import ohne lesbares Ergebnis weiter abgefragt. */
    private const int UNREADABLE_RESULT_DAYS = 7;

    public function __construct(private readonly DatevOnlineClientFactory $clients) {}

    public function transfer(DatevOnlineConnection $connection, DatevBookingBatch $batch): DatevOnlineTransfer {
        if (! $connection->isReady()) {
            throw new DatevOnlineException('not_ready');
        }
        if ($batch->status !== DatevBatchStatus::Exported || $batch->file_path === null) {
            throw new DatevOnlineException('batch_not_exported');
        }
        // Der Stapelkopf nennt Berater und Mandant — er darf nur in genau diesen Mandanten.
        $clientId = $batch->advisor_number . '-' . $batch->client_number;
        if ($clientId !== $connection->datev_client_number) {
            throw new DatevOnlineException('client_mismatch');
        }

        $transfer = DatevOnlineTransfer::query()->firstOrNew([
            'organization_id' => $connection->organization_id,
            'kind' => DatevTransferKind::Extf,
            'source_type' => $batch->getMorphClass(),
            'source_id' => $batch->id,
        ]);
        if ($transfer->exists && $transfer->status !== DatevTransferStatus::Failed) {
            return $transfer;
        }

        $content = Storage::disk(DatevBookingService::DISK)->get($batch->file_path);
        if (! is_string($content) || $content === '') {
            throw new DatevOnlineException('file_missing');
        }

        $transfer->fill(['datev_client_number' => $clientId, 'attempts' => $transfer->attempts + 1]);
        try {
            $location = (new ExtfFilesEndpoint($this->clients->for($connection, OnlineService::AccountingExtfFiles), $clientId))
                ->import($content, basename($batch->file_path), 'wd-batch-' . $batch->id . '-' . substr((string) $batch->file_hash, 0, 12));
        } catch (Throwable $e) {
            $transfer->fill(['status' => DatevTransferStatus::Failed, 'error' => mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 300)])->save();

            throw new DatevOnlineException('transfer_failed');
        }

        $transfer->fill([
            'status' => DatevTransferStatus::Pending,
            'datev_reference' => $location?->getJobId(),
            'error' => null,
            'transferred_at' => now(),
        ]);
        if ($transfer->datev_reference === null) {
            $this->closeWithoutResult($transfer, 'job_missing');
        }
        $transfer->save();

        return $transfer;
    }

    /**
     * Ergebnis offener Importjobs abfragen; liefert die Zahl der abgeschlossenen.
     * Scheitert die Abfrage eines Jobs, laufen die übrigen weiter; der letzte
     * Fehler folgt am Ende, damit der Aufrufer ihn an der Verbindung vermerkt.
     */
    public function refresh(DatevOnlineConnection $connection): int {
        $pending = DatevOnlineTransfer::query()
            ->where('organization_id', $connection->organization_id)
            ->where('kind', DatevTransferKind::Extf->value)
            ->where('status', DatevTransferStatus::Pending->value)
            ->get();
        if ($pending->isEmpty() || ! $connection->isActive()) {
            return 0;
        }

        $client = $this->clients->for($connection, OnlineService::AccountingExtfFiles);
        $done = 0;
        $failure = null;
        foreach ($pending as $transfer) {
            try {
                $this->applyResult($transfer, new ExtfFilesEndpoint($client, $transfer->datev_client_number));
            } catch (Throwable $e) {
                $failure = $e;

                continue;
            }
            $transfer->checked_at = now();
            $transfer->save();
            $done += $transfer->status === DatevTransferStatus::Pending ? 0 : 1;
        }
        if ($failure !== null) {
            throw $failure;
        }

        return $done;
    }

    private function applyResult(DatevOnlineTransfer $transfer, ExtfFilesEndpoint $endpoint): void {
        if ($transfer->datev_reference === null) {
            $this->closeWithoutResult($transfer, 'job_missing');

            return;
        }
        try {
            $job = $endpoint->get($transfer->datev_reference);
        } catch (NotFoundException) {
            $this->closeWithoutResult($transfer, 'job_missing');

            return;
        }

        $result = $job?->getResult();
        if ($result === ExtfJobResult::Succeeded) {
            $transfer->fill(['status' => DatevTransferStatus::Succeeded, 'error' => null]);
        } elseif ($result === ExtfJobResult::Failed) {
            $transfer->fill(['status' => DatevTransferStatus::Failed, 'error' => $this->failureText($job)]);
        } elseif ($result === null && ! $transfer->transferred_at?->isAfter(now()->subDays(self::UNREADABLE_RESULT_DAYS))) {
            // Kein oder ein hier unbekanntes Ergebnis: eine Weile weiter fragen, dann abschließen.
            $this->closeWithoutResult($transfer, 'result_unreadable');
        }
    }

    private function closeWithoutResult(DatevOnlineTransfer $transfer, string $reason): void {
        $transfer->fill(['status' => DatevTransferStatus::Transferred, 'error' => (string) __('datev-online::datev.error.' . $reason)]);
    }

    private function failureText(?ExtfJob $job): string {
        $details = $job?->getValidationDetails();

        return mb_substr(trim(($details?->getTitle() ?? '') . ' ' . ($details?->getDetail() ?? '')) ?: 'failed', 0, 300);
    }
}
