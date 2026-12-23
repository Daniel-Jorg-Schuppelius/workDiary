<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendMailDispatchJob.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Jobs\MailClient;

use App\Jobs\Contracts\ModuleJob;
use App\Services\MailClient\Send\MailDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\{ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Führt einen Versandauftrag aus (Feature 209, MVP-2041): Übergabe an den
 * Anbieter oder Ablage der Gesendet-Kopie. Je Auftrag läuft höchstens ein
 * Job. Wiederholt wird nur, solange nichts übergeben wurde (Drosselung vor
 * der Übergabe); bricht ein Worker während der Übergabe ab, findet der
 * nächste Versuch den Auftrag in „wird gesendet“ und macht ihn zum Klärfall.
 */
final class SendMailDispatchJob implements ModuleJob, ShouldBeUnique, ShouldQueue {
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Länger als ein Versuch läuft (SMTP mit großen Anhängen), unter `retry_after` der Queue. */
    private const int RUN_LOCK_SECONDS = 600;

    public int $tries = 5;

    public int $timeout = 300;

    public int $uniqueFor = 3600;

    public function __construct(
        public readonly int $dispatchId,
        public readonly int $organizationId,
    ) {}

    public function uniqueId(): string {
        return (string) $this->dispatchId;
    }

    /** @return list<object> */
    public function middleware(): array {
        return [(new WithoutOverlapping('mailclient-send:' . $this->dispatchId))->dontRelease()->expireAfter(self::RUN_LOCK_SECONDS)];
    }

    public function organizationId(): int {
        return $this->organizationId;
    }

    public function handle(MailDispatcher $dispatcher): void {
        $delay = $dispatcher->process($this->dispatchId, $this->attempts() >= $this->tries);
        if ($delay !== null) {
            $this->release($delay);
        }
    }

    /** Kein Inhalt ins Protokoll: nur Auftrag und Fehlerklasse. */
    public function failed(?Throwable $e): void {
        app(MailDispatcher::class)->abandon($this->dispatchId);
        Log::warning('Mailversand aufgegeben.', ['dispatch_id' => $this->dispatchId, 'exception' => $e !== null ? $e::class : null]);
    }
}
