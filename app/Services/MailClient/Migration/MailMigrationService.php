<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration;

use App\Enums\MailClient\{MailMigrationDirection, MailMigrationItemState, MailMigrationKind, MailMigrationStatus, MailRight};
use App\Jobs\MailClient\{RunMailMigrationJob, SyncMailAccountJob};
use App\Models\MailClient\{MailAccount, MailFolder, MailMigrationItem, MailMigrationRun};
use App\Models\Platform\{Organization, User};
use App\Services\MailClient\Exceptions\MailProviderException;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Migration\Contracts\MailMigrationHandler;
use App\Services\MailClient\Migration\Dto\{MailMigrationEntry, MailMigrationOutcome};
use App\Services\MailClient\Migration\Export\MailMigrationExport;
use App\Services\MailClient\Migration\Handlers\{MailMigrationCalendar, MailMigrationContacts, MailMigrationMails, MailMigrationNotes, MailMigrationTasks};
use App\Support\OrganizationContext;
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Log};
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Umstieg (Feature 209, MVP-2091): Lauf vorbereiten (Datei lesen, Vorschau,
 * Dubletten), Auswahl, Start, Anhalten, Fortsetzen, erneut Versuchen und den
 * Lauf im Hintergrund abarbeiten. Vor jedem Eintrag prüft der Lauf Status,
 * Mitgliedschaft und Postfach neu; ein Fehler des Anbieters hält ihn an, ein
 * Fehler am Eintrag macht ihn unvollständig. Kein Inhalt in Log oder Fehlertext.
 */
final class MailMigrationService {
    /** Einträge je Auftrag; danach reiht sich der Auftrag neu ein. */
    public const int BATCH = 20;

    /** Ohne Fortschritt so lange gilt ein laufender Lauf als abgebrochen und lässt sich fortsetzen. */
    public const int STALE_MINUTES = 15;

    /** Fehler des Anbieters, nach denen der Lauf anhält statt Einträge scheitern zu lassen. */
    private const array PAUSING_ERRORS = ['auth', 'rate_limited', 'unavailable', 'capability_missing'];

    public function __construct(
        private readonly Container $container,
        private readonly MailMigrationFiles $files,
        private readonly MailAccountAccess $access,
        private readonly MailMessageImporters $importers,
        private readonly MailMigrationExport $export,
        private readonly PermissionRegistrar $permissions,
    ) {}

    /**
     * @param  array{mark_read?: bool, private?: bool}  $options
     *
     * @throws ValidationException
     */
    public function prepareImport(User $owner, MailMigrationKind $kind, UploadedFile $file, array $options = [], ?MailAccount $account = null, ?MailFolder $folder = null): MailMigrationRun {
        $run = new MailMigrationRun([
            'organization_id' => (int) $owner->organization_id,
            'owner_user_id' => (int) $owner->getKey(),
            'kind' => $kind,
            'direction' => MailMigrationDirection::Import,
            'status' => MailMigrationStatus::Prepared,
            'source_format' => strtolower($file->getClientOriginalExtension()),
            'mail_account_id' => $account?->getKey(),
            'mail_folder_id' => $folder?->getKey(),
            'options' => $options,
        ]);
        if ($kind === MailMigrationKind::Mail) {
            $this->assertTarget($owner, $run);
        }

        return $this->store($run, $this->handler($kind)->read($owner, $run, $file));
    }

    /** @throws ValidationException */
    public function prepareExport(User $owner, MailAccount $account, MailFolder $folder, CarbonInterface $from, CarbonInterface $to): MailMigrationRun {
        $run = new MailMigrationRun([
            'organization_id' => (int) $owner->organization_id,
            'owner_user_id' => (int) $owner->getKey(),
            'kind' => MailMigrationKind::Mail,
            'direction' => MailMigrationDirection::Export,
            'status' => MailMigrationStatus::Prepared,
            'source_format' => 'eml',
            'mail_account_id' => $account->getKey(),
            'mail_folder_id' => $folder->getKey(),
            'options' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'bytes' => 0],
        ]);
        $this->assertTarget($owner, $run);

        return $this->store($run, $this->export->read($owner, $run, $from, $to));
    }

    /**
     * Auswahl vor dem Start; wählbar ist nur, was übernommen werden kann.
     * Geändert werden nur die angezeigten Positionen.
     *
     * @param  list<int>  $shown
     * @param  list<int>  $selected
     */
    public function select(MailMigrationRun $run, array $shown, array $selected): void {
        if ($run->status !== MailMigrationStatus::Prepared || $shown === []) {
            return;
        }
        $items = MailMigrationItem::query()->withoutGlobalScopes()
            ->where('mail_migration_run_id', $run->getKey())
            ->where('state', MailMigrationItemState::Pending->value)
            ->whereIn('position', $shown);
        (clone $items)->whereNotIn('position', $selected === [] ? [0] : $selected)->update(['is_selected' => false]);
        if ($selected !== []) {
            $items->whereIn('position', $selected)->update(['is_selected' => true]);
        }
    }

    /** @throws ValidationException */
    public function start(User $owner, MailMigrationRun $run): void {
        $this->assertTarget($owner, $run);
        DB::transaction(function () use ($run): void {
            if (! $this->transition($run, MailMigrationStatus::Prepared, MailMigrationStatus::Running, ['started_at' => CarbonImmutable::now()])) {
                return;
            }
            MailMigrationItem::query()->withoutGlobalScopes()
                ->where('mail_migration_run_id', $run->getKey())
                ->where('state', MailMigrationItemState::Pending->value)
                ->where('is_selected', false)
                ->update(['state' => MailMigrationItemState::Skipped->value]);
        });
        $this->dispatch($run);
    }

    public function pause(MailMigrationRun $run): bool {
        return $this->transition($run, MailMigrationStatus::Running, MailMigrationStatus::Paused);
    }

    /**
     * Fortsetzen ab dem ersten offenen Eintrag — auch einen Lauf, dessen
     * Auftrag abgebrochen ist (läuft, aber seit {@see STALE_MINUTES} ohne Fortschritt).
     *
     * @throws ValidationException
     */
    public function resume(User $owner, MailMigrationRun $run): bool {
        $this->assertTarget($owner, $run);
        if (! $this->transition($run, MailMigrationStatus::Paused, MailMigrationStatus::Running, ['error_code' => null]) && ! $this->isStale($run)) {
            return false;
        }
        $this->dispatch($run);

        return true;
    }

    public function isStale(MailMigrationRun $run): bool {
        return $run->status === MailMigrationStatus::Running
            && $run->updated_at !== null
            && $run->updated_at->lt(CarbonImmutable::now()->subMinutes(self::STALE_MINUTES));
    }

    /**
     * Gescheiterte Einträge erneut versuchen — nur solche, die schon einmal
     * liefen; was beim Lesen unlesbar war, bleibt es.
     *
     * @throws ValidationException
     */
    public function retry(User $owner, MailMigrationRun $run): int {
        $this->assertTarget($owner, $run);
        $count = 0;
        DB::transaction(function () use ($run, &$count): void {
            if (! $this->transition($run, MailMigrationStatus::Incomplete, MailMigrationStatus::Running, ['error_code' => null, 'finished_at' => null])) {
                return;
            }
            $count = MailMigrationItem::query()->withoutGlobalScopes()
                ->where('mail_migration_run_id', $run->getKey())
                ->where('state', MailMigrationItemState::Failed->value)
                ->whereNotNull('processed_at')
                ->update(['state' => MailMigrationItemState::Pending->value, 'error_code' => null, 'processed_at' => null]);
        });
        if ($run->status === MailMigrationStatus::Running && $count > 0) {
            $this->dispatch($run);
        } elseif ($run->status === MailMigrationStatus::Running) {
            $this->finish($run);
        }

        return $count;
    }

    /** Verwirft den Lauf samt Dateien; Übernommenes bleibt. */
    public function discard(MailMigrationRun $run): void {
        MailMigrationItem::query()->withoutGlobalScopes()
            ->where('mail_migration_run_id', $run->getKey())
            ->whereNotNull('file_path')
            ->pluck('file_path')
            ->each(fn (string $path) => $this->files->delete($path));
        $run->delete();
    }

    /**
     * Arbeitet bis zu {@see BATCH} Einträge ab.
     *
     * @return bool true, wenn noch Einträge offen sind und der Lauf weiterläuft
     */
    public function process(int $runId): bool {
        $run = MailMigrationRun::query()->withoutGlobalScopes()->find($runId);
        $organization = $run !== null ? Organization::query()->find($run->organization_id) : null;
        if (! $run instanceof MailMigrationRun || $run->status !== MailMigrationStatus::Running || ! $organization instanceof Organization) {
            return false;
        }

        $team = $this->permissions->getPermissionsTeamId();
        $this->permissions->setPermissionsTeamId((int) $organization->getKey());
        try {
            return OrganizationContext::run($organization, fn (): bool => $this->batch($run));
        } finally {
            $this->permissions->setPermissionsTeamId($team);
        }
    }

    public function handler(MailMigrationKind $kind): MailMigrationHandler {
        return $this->container->make(match ($kind) {
            MailMigrationKind::Mail => MailMigrationMails::class,
            MailMigrationKind::Contacts => MailMigrationContacts::class,
            MailMigrationKind::Calendar => MailMigrationCalendar::class,
            MailMigrationKind::Tasks => MailMigrationTasks::class,
            MailMigrationKind::Notes => MailMigrationNotes::class,
        });
    }

    /**
     * Was einen Mail-Lauf gerade verhindert (Code `mailclient_migration.error.*`):
     * Person, Mitgliedschaft (Import: Bearbeiten, Export: Lesen), Kontostand,
     * Ordner und beim Import die Fähigkeit des Anbieters.
     */
    public function blocker(User $owner, MailMigrationRun $run): ?string {
        if ($owner->isDeactivated() || (int) $owner->organization_id !== (int) $run->organization_id) {
            return 'forbidden';
        }
        if ($run->kind !== MailMigrationKind::Mail) {
            return null;
        }
        $account = $run->mail_account_id !== null ? MailAccount::query()->withoutGlobalScopes()->find($run->mail_account_id) : null;
        $import = $run->direction === MailMigrationDirection::Import;
        $folder = $run->mail_folder_id !== null ? MailFolder::query()->withoutGlobalScopes()->find($run->mail_folder_id) : null;

        return match (true) {
            ! $account instanceof MailAccount => 'account_missing',
            ! $this->access->allows($owner, $account, $import ? MailRight::Edit : MailRight::Read) => 'membership',
            ! $account->status->allowsSync() => 'account_inactive',
            ! $folder instanceof MailFolder || (int) $folder->mail_account_id !== (int) $account->getKey() || ! $folder->is_selectable => 'folder_missing',
            $import && ! $this->importers->supports($account) => 'import_unavailable',
            default => null,
        };
    }

    /** @throws ValidationException */
    private function assertTarget(User $owner, MailMigrationRun $run): void {
        $blocker = $this->blocker($owner, $run);
        if ($blocker !== null) {
            throw ValidationException::withMessages(['mail_folder_id' => (string) __('mailclient_migration.error.' . $blocker)]);
        }
    }

    /**
     * @param  list<MailMigrationEntry>  $entries
     *
     * @throws ValidationException
     */
    private function store(MailMigrationRun $run, array $entries): MailMigrationRun {
        if ($entries === []) {
            throw MailMigrationUpload::reject('empty');
        }
        if (count($entries) > MailMigrationUpload::MAX_ENTRIES) {
            foreach ($entries as $entry) {
                $this->files->delete($entry->filePath);
            }

            throw MailMigrationUpload::reject('too_many', ['max' => MailMigrationUpload::MAX_ENTRIES]);
        }

        return DB::transaction(function () use ($run, $entries): MailMigrationRun {
            $run->save();
            foreach ($entries as $index => $entry) {
                $item = new MailMigrationItem([
                    'organization_id' => (int) $run->organization_id,
                    'mail_migration_run_id' => (int) $run->getKey(),
                    'position' => $index + 1,
                    'identity_key' => $entry->identity,
                    'state' => $entry->state,
                    'is_selected' => $entry->selected(),
                    'payload' => $entry->preview,
                    'file_path' => $entry->filePath,
                    'error_code' => $entry->errorCode,
                ]);
                $item->save();
            }

            return $run;
        });
    }

    private function batch(MailMigrationRun $run): bool {
        $owner = User::query()->withoutGlobalScopes()->find($run->owner_user_id);
        $blocker = $owner instanceof User ? $this->blocker($owner, $run) : 'forbidden';
        if ($blocker !== null || ! $owner instanceof User) {
            $this->halt($run, (string) $blocker);

            return false;
        }

        $items = MailMigrationItem::query()->withoutGlobalScopes()
            ->where('mail_migration_run_id', $run->getKey())
            ->where('state', MailMigrationItemState::Pending->value)
            ->where('is_selected', true)
            ->orderBy('position')
            ->limit(self::BATCH)
            ->get();
        foreach ($items as $item) {
            // Angehalten oder verworfen, während der Auftrag lief.
            $current = MailMigrationRun::query()->withoutGlobalScopes()->whereKey($run->getKey())->first(['id', 'status']);
            if ($current?->status !== MailMigrationStatus::Running) {
                return false;
            }
            $blocker = $this->blocker($owner, $run);
            if ($blocker !== null) {
                $this->halt($run, $blocker);

                return false;
            }
            try {
                $outcome = $run->direction === MailMigrationDirection::Export
                    ? $this->export->export($owner, $run, $item)
                    : $this->handler($run->kind)->import($owner, $run, $item);
            } catch (MailProviderException $e) {
                if (in_array($e->errorCode(), self::PAUSING_ERRORS, true)) {
                    $this->halt($run, $e->errorCode());

                    return false;
                }
                $outcome = MailMigrationOutcome::failed($e->errorCode());
            } catch (ValidationException) {
                $outcome = MailMigrationOutcome::failed('invalid');
            } catch (Throwable $e) {
                // Nur die Klasse: Meldungen von Parsern und Diensten können Inhalt tragen.
                Log::warning('mailclient.migration.item_failed', ['run' => $run->getKey(), 'exception' => $e::class]);
                $outcome = MailMigrationOutcome::failed('unexpected');
            }
            $this->settle($item, $outcome);
            MailMigrationRun::query()->withoutGlobalScopes()->whereKey($run->getKey())->update(['updated_at' => CarbonImmutable::now()]);
        }

        $open = MailMigrationItem::query()->withoutGlobalScopes()
            ->where('mail_migration_run_id', $run->getKey())
            ->where('state', MailMigrationItemState::Pending->value)
            ->where('is_selected', true)
            ->exists();
        if (! $open) {
            $this->finish($run);
        }

        return $open;
    }

    private function settle(MailMigrationItem $item, MailMigrationOutcome $outcome): void {
        $values = [
            'state' => $outcome->state,
            'error_code' => $outcome->errorCode,
            'processed_at' => CarbonImmutable::now(),
            'record_type' => $outcome->record?->getMorphClass(),
            'record_id' => $outcome->record?->getKey(),
        ];
        if ($outcome->filePath !== null) {
            $values['file_path'] = $outcome->filePath;
        } elseif ($item->file_path !== null && $outcome->state !== MailMigrationItemState::Failed) {
            // Übernommen oder Dublette: die Rohdatei wird nicht mehr gebraucht.
            $this->files->delete($item->file_path);
            $values['file_path'] = null;
        }
        $item->forceFill($values)->save();
    }

    private function finish(MailMigrationRun $run): void {
        $failed = MailMigrationItem::query()->withoutGlobalScopes()
            ->where('mail_migration_run_id', $run->getKey())
            ->where('state', MailMigrationItemState::Failed->value)
            ->exists();
        $done = $this->transition($run, MailMigrationStatus::Running, $failed ? MailMigrationStatus::Incomplete : MailMigrationStatus::Completed, ['finished_at' => CarbonImmutable::now()]);
        if ($done && $run->kind === MailMigrationKind::Mail && $run->direction === MailMigrationDirection::Import && $run->mail_account_id !== null) {
            // Übernommene Mails erscheinen erst nach dem Abgleich im Postfach.
            SyncMailAccountJob::dispatch((int) $run->mail_account_id, (int) $run->owner_user_id);
        }
    }

    private function halt(MailMigrationRun $run, string $errorCode): void {
        $this->transition($run, MailMigrationStatus::Running, MailMigrationStatus::Paused, ['error_code' => $errorCode]);
    }

    /**
     * Übergang nur aus dem erwarteten Stand — so gewinnt bei Anhalten und
     * Abarbeiten gleichzeitig genau einer.
     *
     * @param  array<string, mixed>  $extra
     */
    private function transition(MailMigrationRun $run, MailMigrationStatus $from, MailMigrationStatus $to, array $extra = []): bool {
        return DB::transaction(function () use ($run, $from, $to, $extra): bool {
            $current = MailMigrationRun::query()->withoutGlobalScopes()->whereKey($run->getKey())->lockForUpdate()->first();
            if ($current === null || $current->status !== $from || ! $from->canTransitionTo($to)) {
                return false;
            }
            $current->forceFill(['status' => $to, ...$extra])->save();
            $run->setRawAttributes($current->getAttributes())->syncOriginal();

            return true;
        });
    }

    private function dispatch(MailMigrationRun $run): void {
        RunMailMigrationJob::dispatch((int) $run->getKey());
    }
}
