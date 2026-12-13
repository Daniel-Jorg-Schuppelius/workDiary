<?php
/*
 * Created on   : Sat Aug 22 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PeriodClosingController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Enums\User\Permission;
use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Models\Accounting\{AccountingFiscalYear, AccountingPeriod};
use App\Services\Accounting\{FixedAssetService, LedgerDatevExportService, OpeningBalanceImportService, PeriodClosingService};
use App\Services\Finance\Datev\TaxCheck\DatevTaxCheckService;
use App\Support\ErrorText;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Periodenabschluss (Feature 125, MVP-677).
 *
 * Schließen und Wiedereröffnen sind getrennte Rechte — die Wiedereröffnung
 * hebt eine Festschreibung auf und verlangt zusätzlich eine Begründung.
 */
class PeriodClosingController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    public function __construct(
        private readonly PeriodClosingService $closing,
        private readonly OpeningBalanceImportService $openingBalances,
        private readonly LedgerDatevExportService $datev,
        private readonly FixedAssetService $fixedAssets,
        private readonly DatevTaxCheckService $taxCheck,
    ) {}

    public function index(): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerView->value), 403);
        $organization = $this->currentOrganizationOrAbort();

        $years = AccountingFiscalYear::query()
            ->where('organization_id', $organization->id)
            ->with(['periods' => fn ($query) => $query->orderBy('sequence')])
            ->orderByDesc('starts_on')
            ->get();

        return view('finance.accounting.closing', [
            'years' => $years,
            'datevRange' => $this->globalDateRange(),
            'canClose' => Gate::allows(Permission::AccountingLedgerClose->value),
            'canReopen' => Gate::allows(Permission::AccountingLedgerReopen->value),
            'canPrepare' => Gate::allows(Permission::AccountingLedgerPrepare->value),
        ]);
    }

    /** Prüfstand einer Periode, bevor sie geschlossen wird. */
    public function preflight(AccountingPeriod $period): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerClose->value), 403);
        $this->assertSameOrganization($period);

        return view('finance.accounting._closing_dialog', [
            'period' => $period,
            'report' => $this->closing->preflight($period),
        ]);
    }

    public function softClose(Request $request, AccountingPeriod $period): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerClose->value), 403);
        $this->assertSameOrganization($period);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $this->closing->softClose($period, $actor);

        return back()->with('status', __('accounting.closing.flash.soft_closed'));
    }

    public function close(Request $request, AccountingPeriod $period): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerClose->value), 403);
        $this->assertSameOrganization($period);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $this->closing->close($period, $actor);

        return back()->with('status', __('accounting.closing.flash.closed'));
    }

    public function reopenForm(AccountingPeriod $period): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerReopen->value), 403);
        $this->assertSameOrganization($period);

        return view('finance.accounting._reopen_dialog', ['period' => $period]);
    }

    public function reopen(Request $request, AccountingPeriod $period): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerReopen->value), 403);
        $this->assertSameOrganization($period);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $data = $request->validate(['reopen_reason' => ['required', 'string', 'max:500']]);
        $this->closing->reopen($period, $actor, (string) $data['reopen_reason']);

        return back()->with('status', __('accounting.closing.flash.reopened'));
    }

    public function closeYear(Request $request, AccountingFiscalYear $year): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerClose->value), 403);
        abort_unless((int) $year->organization_id === (int) $this->currentOrganizationOrAbort()->id, 404);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $this->closing->closeFiscalYear($year, $actor);

        return back()->with('status', __('accounting.closing.flash.year_closed'));
    }

    /**
     * Jahres-AfA aller Anlagen als Inbox-Entwürfe vorschlagen (Feature 133).
     * Festgeschrieben wird in der Inbox — nie hier.
     */
    public function proposeDepreciation(Request $request, AccountingFiscalYear $year): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerPrepare->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        abort_unless((int) $year->organization_id === (int) $organization->id, 404);
        $actor = $request->user();
        abort_if($actor === null, 403);

        $result = $this->fixedAssets->proposeForYear($organization, $year, $actor);

        return back()->with('status', __('accounting.closing.flash.depreciation_proposed', [
            'year' => $year->label,
            'prepared' => $result['prepared'],
            'skipped' => $result['skipped'],
            'failed' => count($result['failed']),
        ]));
    }

    /** Startsalden als Probelauf prüfen oder übernehmen. */
    public function importOpeningBalances(Request $request): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerClose->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        $actor = $request->user();
        abort_if($actor === null, 403);

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:4096'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $path = $request->file('file')?->getRealPath();
        abort_if($path === null || $path === false, 422);

        if ($request->boolean('dry_run', true)) {
            $result = $this->openingBalances->dryRun($organization, $path);

            return back()->with('status', __('accounting.opening.flash.dry_run', [
                'lines' => count($result['lines']),
                'debit' => $result['debit'],
                'credit' => $result['credit'],
                'errors' => count($result['errors']),
            ]));
        }

        $entry = $this->openingBalances->import($organization, $path, $actor);

        return back()->with('status', $entry->status->isPosted()
            ? __('accounting.opening.flash.imported', ['no' => (string) $entry->journal_no])
            : __('accounting.inbox.flash.awaiting_approval'));
    }

    /**
     * Steuerprüfung vor der DATEV-Übergabe (Feature 207, MVP-1661): Befunde
     * mit Sprung zur Buchung, Export und — bei Fehlern — die begründete
     * Freigabe auf einer Seite.
     */
    public function datevCheck(Request $request): View {
        abort_unless(Gate::allows(Permission::AccountingLedgerClose->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        [$from, $to] = $this->resolveRange($request);
        $to = $to->startOfDay();

        return view('finance.accounting.datev_check', [
            'from' => $from,
            'to' => $to,
            'check' => $this->taxCheck->forLedger($organization, $from, $to),
            'canRelease' => Gate::allows(Permission::AccountingTaxCheckRelease->value),
        ]);
    }

    /** Offene Fehler der Steuerprüfung begründet freigeben (auditiert in der Ereigniskette). */
    public function datevRelease(Request $request): RedirectResponse {
        abort_unless(Gate::allows(Permission::AccountingLedgerClose->value), 403);
        abort_unless(Gate::allows(Permission::AccountingTaxCheckRelease->value), 403);
        $organization = $this->currentOrganizationOrAbort();
        [$from, $to] = $this->datevPeriod($request);
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']])['reason'];

        $count = $this->taxCheck->releaseLedger($organization, $from, $to, $reason, $this->authUser());

        return redirect()
            ->route('finance.accounting.closing.datev-check', ['from' => $from->toDateString(), 'to' => $to->toDateString()])
            ->with('status', $count > 0
                ? __('accounting.datev_check.flash.released', ['count' => $count])
                : __('accounting.datev_check.flash.nothing_to_release'));
    }

    /** DATEV-Übergabe aus den Festbuchungen des globalen Zeitraums. */
    public function datevExport(Request $request): \Symfony\Component\HttpFoundation\Response {
        abort_unless(Gate::allows(Permission::AccountingLedgerClose->value), 403);
        $organization = $this->currentOrganizationOrAbort();

        [$from, $to] = $this->datevPeriod($request);
        $data = ['from' => $from->toDateString(), 'to' => $to->toDateString()];

        // Steuerprüfung vor dem Schreiben (MVP-1661): offene Fehler sperren, die Exportlogik bleibt unberührt.
        if ($this->taxCheck->forLedger($organization, $from, $to)->isBlocked()) {
            return redirect()
                ->route('finance.accounting.closing.datev-check', $data)
                ->with('error', __('accounting.datev_check.error.blocked'));
        }

        // EXTF-V700 (von DATEV importierbar), sobald das financial-formats-
        // Paket vorliegt; sonst die einfache Journal-CSV als Zweitformat
        // (Vollscan 2026-08-23, C2).
        if (\App\Services\Billing\FinancialFormatsSupport::isAvailable()) {
            try {
                $result = $this->datev->buildExtf($organization, $from, $to);
            } catch (\RuntimeException $e) {
                return back()->with('error', ErrorText::for($e));
            }

            return response($result['content'], 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"',
            ]);
        }

        $result = $this->datev->build($organization, $from, $to);

        return response($result['csv'], 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="datev-journal-' . $data['from'] . '_' . $data['to'] . '.csv"',
        ]);
    }

    /** @return array{0: \Carbon\CarbonImmutable, 1: \Carbon\CarbonImmutable} */
    private function datevPeriod(Request $request): array {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        return [
            \Carbon\CarbonImmutable::parse((string) $data['from'])->startOfDay(),
            \Carbon\CarbonImmutable::parse((string) $data['to'])->startOfDay(),
        ];
    }
}
