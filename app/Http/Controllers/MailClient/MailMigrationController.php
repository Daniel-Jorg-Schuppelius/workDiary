<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\{MailMigrationDirection, MailMigrationItemState, MailMigrationKind, MailMigrationStatus, MailRight};
use App\Http\Controllers\Concerns\ResolvesGlobalDateRange;
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailFolder, MailMigrationItem, MailMigrationRun};
use App\Models\Platform\User;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Migration\Export\MailMigrationExport;
use App\Services\MailClient\Migration\{MailMessageImporters, MailMigrationService, MailMigrationUpload};
use App\Support\Tz;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Umstieg (Feature 209, MVP-2091): Mails, Kontakte, Termine, Aufgaben und
 * Notizen übernehmen, Mails als `.eml` exportieren. Jeder Lauf gehört seiner
 * Person; fremde Läufe antworten wie unbekannte (404), auch für Org-Admins.
 */
class MailMigrationController extends Controller {
    use ResolvesGlobalDateRange;

    private const int PER_PAGE = 50;

    private const int ITEMS_PER_PAGE = 100;

    public function __construct(
        private readonly MailMigrationService $migrations,
        private readonly MailAccountAccess $access,
        private readonly MailMessageImporters $importers,
        private readonly MailMigrationExport $export,
    ) {}

    /** Offene Läufe immer, abgeschlossene im Zeitraum der Kopfzeile. */
    public function index(Request $request): View {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        $runs = MailMigrationRun::query()->withoutGlobalScopes()
            ->ownedBy($user)
            ->where(fn (Builder $q) => $q->whereNot('status', MailMigrationStatus::Completed->value)
                ->orWhereBetween('finished_at', Tz::dayBounds(...$this->resolveRange($request))))
            ->with(['account', 'folder'])
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('mailclient.migration.index', [
            'runs' => $runs,
            'counts' => $runs->getCollection()->mapWithKeys(static fn (MailMigrationRun $run): array => [$run->id => $run->counts()])->all(),
            'kinds' => MailMigrationKind::cases(),
        ]);
    }

    public function create(string $kind): View {
        Gate::authorize('viewAny', MailAccount::class);
        $kind = MailMigrationKind::from($kind);

        $user = $this->authUser();

        return view('mailclient.migration._import_dialog', [
            'kind' => $kind,
            'folders' => $kind === MailMigrationKind::Mail ? $this->folders($user, true) : [],
            // Ein Anbieter ohne Mail-Import steht als „nicht verfügbar“ im Dialog, nie als wählbar.
            'unavailable' => $kind === MailMigrationKind::Mail
                ? $this->access->accounts($user, MailRight::Edit)->reject(fn (MailAccount $account): bool => $this->importers->supports($account))->values()
                : collect(),
            'maxMb' => intdiv(MailMigrationUpload::MAX_UPLOAD_KB, 1024),
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse {
        Gate::authorize('viewAny', MailAccount::class);
        $kind = MailMigrationKind::from($kind);
        $user = $this->authUser();
        $data = $request->validate([
            'file' => ['required', 'file', 'max:' . MailMigrationUpload::MAX_UPLOAD_KB, 'extensions:' . implode(',', $kind->extensions())],
            'mail_folder_id' => [Rule::requiredIf($kind === MailMigrationKind::Mail), 'nullable', 'string', 'max:64'],
            'mark_read' => ['sometimes', 'boolean'],
            'is_private' => ['sometimes', 'boolean'],
        ], [], $this->attributes());

        [$folder, $account] = $kind === MailMigrationKind::Mail ? $this->folder($user, (string) $data['mail_folder_id'], MailRight::Edit) : [null, null];
        $options = match ($kind) {
            MailMigrationKind::Mail => ['mark_read' => $request->boolean('mark_read')],
            MailMigrationKind::Calendar => ['private' => $request->boolean('is_private')],
            default => [],
        };
        $run = $this->migrations->prepareImport($user, $kind, $request->file('file'), $options, $account, $folder);

        return redirect()->route('mailclient.migration.show', $run)->with('success', (string) __('mailclient_migration.flash.prepared'));
    }

    /** Der Zeitraum steht in der Adresse des Formulars, damit gespeichert wird, was der Dialog nennt. */
    public function exportCreate(Request $request): View {
        Gate::authorize('viewAny', MailAccount::class);
        [$from, $to] = $this->resolveRange($request);

        return view('mailclient.migration._export_dialog', [
            'folders' => $this->folders($this->authUser(), false),
            'from' => $from,
            'to' => $to,
            'max' => MailMigrationExport::MAX_MESSAGES,
        ]);
    }

    public function exportStore(Request $request): RedirectResponse {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        $data = $request->validate(['mail_folder_id' => ['required', 'string', 'max:64']], [], $this->attributes());
        [$folder, $account] = $this->folder($user, (string) $data['mail_folder_id'], MailRight::Read);
        [$from, $to] = $this->resolveRange($request);
        $run = $this->migrations->prepareExport($user, $account, $folder, $from, $to);
        $this->migrations->start($user, $run);

        return redirect()->route('mailclient.migration.show', $run)->with('success', (string) __('mailclient_migration.flash.export_started'));
    }

    public function show(Request $request, MailMigrationRun $run): View {
        $this->authorizeRun($run);
        $state = MailMigrationItemState::tryFrom((string) $request->query('state', ''));
        $items = MailMigrationItem::query()->withoutGlobalScopes()
            ->where('mail_migration_run_id', $run->getKey())
            ->when($state !== null, static fn (Builder $q) => $q->where('state', $state?->value))
            ->orderBy('position')
            ->paginate(self::ITEMS_PER_PAGE)
            ->withQueryString();

        return view('mailclient.migration.show', [
            'run' => $run->loadMissing(['account', 'folder']),
            'items' => $items,
            'counts' => $run->counts(),
            'state' => $state,
            'stale' => $this->migrations->isStale($run),
            'blocker' => $run->status->isOpen() ? $this->migrations->blocker($this->authUser(), $run) : null,
        ]);
    }

    /** Auswahl der angezeigten Seite; Einträge anderer Seiten bleiben, wie sie sind. */
    public function select(Request $request, MailMigrationRun $run): RedirectResponse {
        $this->authorizeRun($run);
        $data = $request->validate([
            'shown' => ['array', 'max:' . self::ITEMS_PER_PAGE],
            'shown.*' => ['integer', 'min:1'],
            'selected' => ['array', 'max:' . self::ITEMS_PER_PAGE],
            'selected.*' => ['integer', 'min:1'],
        ]);
        $shown = array_values(array_map('intval', $data['shown'] ?? []));
        $selected = array_values(array_intersect(array_map('intval', $data['selected'] ?? []), $shown));
        $this->migrations->select($run, $shown, $selected);

        return redirect()->to(url()->previous(route('mailclient.migration.show', $run)))->with('success', (string) __('mailclient_migration.flash.selected'));
    }

    public function start(MailMigrationRun $run): RedirectResponse {
        $user = $this->authorizeRun($run);
        $this->migrations->start($user, $run);

        return $this->back($run, 'started');
    }

    public function pause(MailMigrationRun $run): RedirectResponse {
        $this->authorizeRun($run);

        return $this->back($run, $this->migrations->pause($run) ? 'paused' : 'not_running');
    }

    public function resume(MailMigrationRun $run): RedirectResponse {
        $user = $this->authorizeRun($run);

        return $this->back($run, $this->migrations->resume($user, $run) ? 'resumed' : 'not_paused');
    }

    public function retry(MailMigrationRun $run): RedirectResponse {
        $user = $this->authorizeRun($run);
        $count = $this->migrations->retry($user, $run);

        return redirect()->route('mailclient.migration.show', $run)->with('success', trans_choice('mailclient_migration.flash.retried', $count, ['count' => $count]));
    }

    public function destroy(MailMigrationRun $run): RedirectResponse {
        $this->authorizeRun($run);
        $this->migrations->discard($run);

        return redirect()->toList('mailclient.migration.index')->with('success', (string) __('mailclient_migration.flash.discarded'));
    }

    /** ZIP der exportierten Mails; nur für die Person und solange sie das Postfach lesen darf. */
    public function download(MailMigrationRun $run): Response|RedirectResponse {
        $user = $this->authorizeRun($run);
        abort_unless($run->direction === MailMigrationDirection::Export, 404);
        if ($this->migrations->blocker($user, $run) === 'membership') {
            abort(404);
        }
        $archive = $this->export->archive($run);
        if ($archive === null) {
            return redirect()->route('mailclient.migration.show', $run)->with('warning', (string) __('mailclient_migration.flash.nothing_exported'));
        }

        return response($archive, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="mail-export-' . $run->sqid . '.zip"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function authorizeRun(MailMigrationRun $run): User {
        $user = $this->authUser();
        abort_unless(Gate::forUser($user)->allows('view', $run), 404);

        return $user;
    }

    private function back(MailMigrationRun $run, string $flash): RedirectResponse {
        $run->refresh();
        $tone = in_array($flash, ['not_running', 'not_paused'], true) ? 'warning' : 'success';

        return redirect()->route('mailclient.migration.show', $run)->with($tone, (string) __('mailclient_migration.flash.' . $flash));
    }

    /**
     * Ordner, in die importiert (Bearbeiten, Anbieter kann ablegen) bzw. aus
     * denen exportiert (Lesen) werden kann.
     *
     * @return list<array{value: string, label: string}>
     */
    private function folders(User $user, bool $import): array {
        $options = [];
        foreach ($this->access->accounts($user, $import ? MailRight::Edit : MailRight::Read) as $account) {
            if (! $account->status->allowsSync() || ($import && ! $this->importers->supports($account))) {
                continue;
            }
            $folders = MailFolder::query()->withoutGlobalScopes()
                ->where('mail_account_id', $account->getKey())
                ->where('is_selectable', true)
                ->orderBy('path')
                ->get();
            foreach ($folders as $folder) {
                $options[] = ['value' => $folder->sqid, 'label' => $account->name . ' · ' . $folder->path];
            }
        }

        return $options;
    }

    /** @throws ValidationException */
    /** @return array{0: MailFolder, 1: MailAccount} */
    private function folder(User $user, string $sqid, MailRight $right): array {
        $folder = (new MailFolder)->resolveRouteBinding($sqid);
        $account = $folder instanceof MailFolder ? MailAccount::query()->withoutGlobalScopes()->find($folder->mail_account_id) : null;
        if (! $folder instanceof MailFolder || ! $account instanceof MailAccount || ! $this->access->allows($user, $account, $right)) {
            throw ValidationException::withMessages(['mail_folder_id' => (string) __('mailclient_migration.error.folder_missing')]);
        }
        $folder->setRelation('account', $account);

        return [$folder, $account];
    }

    /** @return array<string, string> */
    private function attributes(): array {
        return [
            'file' => (string) __('mailclient_migration.field.file'),
            'mail_folder_id' => (string) __('mailclient_migration.field.folder'),
            'mark_read' => (string) __('mailclient_migration.field.mark_read'),
            'is_private' => (string) __('mailclient_migration.field.private'),
        ];
    }
}
