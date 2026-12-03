<?php
/*
 * Created on   : Mon Jun 01 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DataTransferController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Export\{ExportEntity, ExportFormat, ExportRunState};
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Audit\AuditLog;
use App\Models\Integration\{ExportRun, ImportRun};
use App\Models\Platform\User;
use App\Services\Export\{ExportRunner, ExportSpecRegistry};
use App\Support\MorphMap;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{Auth, Storage};
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Datentransfer — zentraler Im-/Export-Bereich (Admin).
 *
 * Bündelt den CSV-Import-Wizard ({@see ImportController}) und einen
 * neuen Export-Bereich unter einer gemeinsamen Tab-Navigation
 * (Import · Export · Verlauf).
 */
class DataTransferController extends Controller {
    use ResolvesCurrentOrganization;

    public function __construct(
        private readonly ExportSpecRegistry $registry,
        private readonly ExportRunner $runner,
    ) {}

    /** Export-Tab: Formular + jüngste Export-Läufe. */
    public function index(Request $request): View {
        $this->authorizeHub();
        $organization = $this->currentOrganization();
        $entity = ExportEntity::tryFrom($request->string('entity')->toString()) ?? ExportEntity::Customers;

        $runs = ExportRun::query()
            ->where('organization_id', $organization->id)
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.data.index', [
            'organization' => $organization,
            'entity' => $entity,
            'entities' => ExportEntity::cases(),
            'formats' => ExportFormat::cases(),
            'runs' => $runs,
        ]);
    }

    /** Verlauf-Tab: Import- und Export-Läufe gemeinsam. */
    public function history(Request $request): View {
        $this->authorizeHub();
        $organization = $this->currentOrganization();

        $imports = ImportRun::query()
            ->where('organization_id', $organization->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $exports = ExportRun::query()
            ->where('organization_id', $organization->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('admin.data.history', [
            'organization' => $organization,
            'imports' => $imports,
            'exports' => $exports,
        ]);
    }

    public function export(Request $request): RedirectResponse {
        $organization = $this->currentOrganization();
        $data = $request->validate([
            'entity' => ['required', \Illuminate\Validation\Rule::enum(ExportEntity::class)],
            'format' => ['required', \Illuminate\Validation\Rule::enum(ExportFormat::class)],
            'status' => ['nullable', 'string', 'max:32'],
            'q' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'user_id' => ['nullable', 'integer'],
        ]);

        $entity = ExportEntity::from($data['entity']);
        $format = ExportFormat::from($data['format']);
        $this->authorizeExport($entity);

        $filters = array_filter([
            'status' => $data['status'] ?? null,
            'q' => $data['q'] ?? null,
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'user_id' => $data['user_id'] ?? null,
        ], static fn($v): bool => $v !== null && $v !== '');

        $run = $this->runner->run(
            $this->registry->for($entity),
            $organization,
            $filters,
            $format,
            Auth::user(),
        );

        AuditLog::create([
            'organization_id' => $organization->id,
            'user_id' => Auth::id(),
            'event' => $run->state === ExportRunState::Ready ? 'export.created' : 'export.failed',
            'auditable_type' => MorphMap::stableKey(ExportRun::class),
            'auditable_id' => $run->id,
            'changes' => [
                'entity' => $entity->value,
                'format' => $format->value,
                'rows_total' => $run->rows_total,
            ],
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        if ($run->state !== ExportRunState::Ready) {
            return redirect()->route('admin.data.index', ['entity' => $entity->value])
                ->withErrors(['export' => __('Export fehlgeschlagen: :msg', ['msg' => $run->error_message ?? ''])]);
        }

        return redirect()->route('admin.data.download', $run)
            ->with('success', trans_choice(':count Datensatz exportiert.|:count Datensätze exportiert.', $run->rows_total));
    }

    public function download(Request $request, ExportRun $export): StreamedResponse {
        $this->assertSameOrganization($export, 403);
        // Access-Control: das entitätsbezogene Export-Recht gilt auch beim
        // Herunterladen — nicht nur beim Erzeugen (sonst käme ein Nutzer mit
        // nur einem Export-Recht an fremde Entitäts-Exporte inkl. PII).
        $this->authorizeExport($export->entity);
        // Enthält die Datei Spalten mit eigenem Recht, braucht auch der Download dieses Recht (MVP-1625).
        $denied = \App\Services\Import\ColumnAccess::denied($this->registry->for($export->entity), $this->authUser());
        abort_if(array_intersect((array) $export->restricted_columns, $denied) !== [], 403);
        abort_unless($export->state === ExportRunState::Ready, 409);

        $disk = Storage::disk(ExportRunner::DISK);
        abort_unless($disk->exists($export->storage_path), 404);

        $stream = $disk->readStream($export->storage_path);
        abort_if($stream === null, 404);

        return response()->streamDownload(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, $export->output_filename, [
            'Content-Type' => $export->format->mime(),
        ]);
    }

    public function destroy(Request $request, ExportRun $export): RedirectResponse {
        $this->assertSameOrganization($export, 403);
        // Löschen erfordert dasselbe entitätsbezogene Recht wie das Erzeugen.
        $this->authorizeExport($export->entity);

        $disk = Storage::disk(ExportRunner::DISK);
        if ($export->storage_path !== '' && $disk->exists($export->storage_path)) {
            $disk->delete($export->storage_path);
        }
        $export->delete();

        return redirect()->toList('admin.data.index')
            ->with('success', __('Export wurde gelöscht.'));
    }

    private function authorizeExport(ExportEntity $entity): void {
        $user = Auth::user();
        abort_unless(
            $user instanceof User && ($user->isAdmin() || $user->hasEffectivePermission($entity->permission())),
            403
        );
    }

    /** Zugang zum Datentransfer-Bereich: Admin oder mindestens ein Export-Recht. */
    private function authorizeHub(): void {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        if ($user->isAdmin()) {
            return;
        }

        foreach (ExportEntity::cases() as $entity) {
            if ($user->hasEffectivePermission($entity->permission())) {
                return;
            }
        }

        abort(403);
    }
}
