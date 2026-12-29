<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpReportImportService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Services;

use App\Enums\Integration\DataDomain;
use App\Enums\Task\{TaskPriority, TaskStatus};
use App\Models\Integration\{ExternalReference, IntegrationInboxItem};
use App\Models\Platform\Organization;
use App\Models\Project\Task;
use App\Plugins\SendHelp\Api\SendHelpClientFactory;
use App\Plugins\SendHelp\{SendHelpConfig, SendHelpPlugin};
use App\Services\Integration\Attributes\WritesDataDomain;
use App\Services\Integration\Contracts\OwnershipConflictReplay;
use App\Services\Integration\DataOwnershipGuard;
use App\Services\Integration\Dto\OwnershipClaim;
use App\Support\{ErrorText, Tz};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Offene Meldungen aus SendHelp als Aufgaben (Zammad-Muster): SendHelp bleibt
 * führend, hier entsteht nur, woran man die Arbeit sieht und planen kann.
 * Von einer Meldung kommt nur der Verweis — Kunde, Eingang, Dringlichkeit,
 * Stand und Adresse. Ihr Text bleibt in SendHelp, denn dort verschwindet er
 * nach einer Frist, hier nicht.
 *
 * - offene Meldung → Aufgabe im Projekt des Kunden, sonst eine allgemeine;
 * - in SendHelp erledigt oder gelöscht → Aufgabe erledigt;
 * - „Problem besteht noch“ → Aufgabe wieder offen.
 *
 * Schon erledigte Meldungen holt der erste Abruf nicht nach. **Idempotent**
 * über {@see ExternalReference} (Typ `report`, Id der Meldung).
 */
#[WritesDataDomain(DataDomain::Tasks)]
class SendHelpReportImportService implements OwnershipConflictReplay {
    public const string EXT_TYPE_REPORT = 'report';

    /** Konfliktart: Aufgabe aus einer Meldung anlegen. */
    public const string OWNERSHIP_TASK = 'sendhelp.task';

    /** Konfliktart: Stand der Meldung an die Aufgabe übertragen. */
    public const string OWNERSHIP_TASK_STATE = 'sendhelp.task_state';

    /** Schutz vor einer Gegenstelle, die immer „weitere“ meldet. */
    private const int MAX_PAGES = 200;

    private const string DONE = 'erledigt';

    public function __construct(private readonly SendHelpImportService $import) {}

    /**
     * @return array{created: int, closed: int, reopened: int, error?: string}
     */
    public function run(Organization $organization): array {
        $counters = ['created' => 0, 'closed' => 0, 'reopened' => 0];
        $orgId = (int) $organization->id;
        $client = app(SendHelpClientFactory::class)->for($orgId);
        if (! SendHelpConfig::resolve($orgId)['import_reports'] || ! $client->isConfigured()) {
            return $counters;
        }

        $cursor = SendHelpConfig::cursor($orgId, SendHelpConfig::CURSOR_REPORTS);
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            try {
                $batch = $client->getReports($cursor);
            } catch (RuntimeException $e) {
                return $counters + ['error' => ErrorText::for($e)];
            }

            foreach ($batch['meldungen'] as $row) {
                match ($this->apply($organization, $row)) {
                    'created' => $counters['created']++,
                    'closed' => $counters['closed']++,
                    'reopened' => $counters['reopened']++,
                    default => null,
                };
            }

            $advanced = $batch['stand'] > $cursor;
            if ($advanced) {
                $cursor = $batch['stand'];
                SendHelpConfig::rememberCursor($orgId, SendHelpConfig::CURSOR_REPORTS, $cursor);
            }
            if (! $batch['weitere'] || ! $advanced) {
                break;
            }
        }

        return $counters;
    }

    /** @return list<string> */
    public function ownershipKinds(): array {
        return [self::OWNERSHIP_TASK, self::OWNERSHIP_TASK_STATE];
    }

    /** Übernehmen im Eingang: derselbe Schreibweg mit dem gespeicherten Stand der Meldung. */
    public function replayOwnershipConflict(Organization $organization, IntegrationInboxItem $item): ?Model {
        $payload = (array) (($item->remote_snapshot ?? [])['payload'] ?? []);
        $row = (array) ($payload['report'] ?? []);
        $id = self::text($row['id'] ?? null);
        if ($id === null) {
            return null;
        }
        $this->apply($organization, $row);

        return $this->reference($organization, $id)?->referenceable;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return 'created'|'closed'|'reopened'|'none'
     */
    private function apply(Organization $organization, array $row): string {
        $id = self::text($row['id'] ?? null);
        if ($id === null) {
            return 'none';
        }
        // Gelöscht heißt hier: Die Arbeit daran ist vorbei.
        $done = (bool) ($row['geloescht'] ?? false) || ($row['status'] ?? null) === self::DONE;
        $reference = $this->reference($organization, $id);
        $task = $reference?->referenceable;

        if (! $reference instanceof ExternalReference) {
            return ! $done && $this->create($organization, $id, $row) ? 'created' : 'none';
        }
        if (! $task instanceof Task || ($task->status === TaskStatus::Done) === $done) {
            return 'none';
        }

        if (! $this->permits($organization, self::OWNERSHIP_TASK_STATE, $id, (string) $task->title, $row, $task)) {
            return 'none';
        }
        $task->forceFill(['status' => ($done ? TaskStatus::Done : TaskStatus::Open)->value])->save();
        $reference->forceFill(['synced_at' => Carbon::now()])->save();

        return $done ? 'closed' : 'reopened';
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function create(Organization $organization, string $id, array $row): bool {
        $title = $this->title($organization, $row);
        if (! $this->permits($organization, self::OWNERSHIP_TASK, $id, $title, $row)) {
            return false;
        }

        $project = is_numeric($row['kundeId'] ?? null) ? $this->import->linkedProject($organization, (int) $row['kundeId']) : null;
        $url = self::text($row['adresse'] ?? null);
        $task = Task::query()->create([
            'organization_id' => $organization->id,
            'project_id' => $project?->getKey(),
            'is_global' => $project === null,
            'title' => $title,
            // Nur als Verweis brauchbar, wenn SendHelp seine eigene Adresse kennt.
            'description' => $url !== null && str_starts_with($url, 'http') ? (string) __('In SendHelp öffnen: :url', ['url' => $url]) : null,
            'status' => TaskStatus::Open->value,
            'priority' => match ($row['dringlichkeit'] ?? null) {
                'arbeitsunfaehig' => TaskPriority::Urgent->value,
                'stoert' => TaskPriority::High->value,
                default => TaskPriority::Medium->value,
            },
            'billable' => true,
        ]);

        ExternalReference::query()->create([
            'organization_id' => $organization->id,
            'plugin_id' => SendHelpPlugin::ID,
            'external_type' => self::EXT_TYPE_REPORT,
            'referenceable_type' => $task->getMorphClass(),
            'referenceable_id' => $task->getKey(),
            'external_id' => $id,
            'payload' => ['customer_id' => $row['kundeId'] ?? null, 'received_at' => $row['eingegangenUm'] ?? null, 'url' => $url],
            'synced_at' => Carbon::now(),
        ]);

        return true;
    }

    /**
     * Darf SendHelp Aufgaben schreiben? Sonst steht ein Führerschaftskonflikt
     * im Eingang, mit allem, was das Übernehmen braucht.
     *
     * @param  array<string, mixed>  $row
     */
    private function permits(Organization $organization, string $kind, string $id, string $title, array $row, ?Task $local = null): bool {
        return app(DataOwnershipGuard::class)->allows($organization, DataDomain::Tasks, SendHelpPlugin::ID, new OwnershipClaim(
            kind: $kind,
            key: $id,
            title: $title,
            target: Task::class,
            payload: ['report' => $row],
            externalId: $id,
            local: $local,
            subtitle: 'SendHelp',
        ));
    }

    private function reference(Organization $organization, string $id): ?ExternalReference {
        return ExternalReference::query()
            ->forPlugin($organization, SendHelpPlugin::ID, self::EXT_TYPE_REPORT)
            ->forExternalId($id)
            ->first();
    }

    /**
     * Ohne den Text der Meldung bleibt: wer, wann, wie dringend.
     *
     * @param  array<string, mixed>  $row
     */
    private function title(Organization $organization, array $row): string {
        $received = is_string($row['eingegangenUm'] ?? null) ? CarbonImmutable::parse($row['eingegangenUm'])->setTimezone(Tz::ofOrganization($organization))->format('d.m.Y H:i') : '';
        $urgency = match ($row['dringlichkeit'] ?? null) {
            'arbeitsunfaehig' => (string) __('kann nicht arbeiten'),
            'stoert' => (string) __('stört'),
            default => (string) __('Frage'),
        };

        return (string) __(':customer: Meldung vom :date (:urgency)', [
            'customer' => self::text($row['kunde'] ?? null) ?? 'SendHelp',
            'date' => $received,
            'urgency' => $urgency,
        ]);
    }

    private static function text(mixed $value): ?string {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }
}
