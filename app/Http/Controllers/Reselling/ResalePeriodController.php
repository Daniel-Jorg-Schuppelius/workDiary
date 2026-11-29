<?php
/*
 * Created on   : Fri Sep 04 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ResalePeriodController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Reselling;

use App\Enums\Reselling\{LinkOrigin, PeriodStatus};
use App\Exceptions\ResaleLinkDeviationException;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reselling\{BulkWaiveResalePeriodsRequest, LinkResalePeriodRequest, QuickLinkResalePeriodRequest, WaiveResalePeriodRequest};
use App\Models\Customer\Customer;
use App\Models\Reselling\{ResaleIgnoredLine, ResalePeriod, ResalePeriodLink, ResaleSubscription};
use App\Services\Reselling\Marketplace\ProductNameMatcher;
use App\Services\Reselling\Mirror\{InvoiceMirror, MirrorLine};
use App\Services\Reselling\Plan\RecurringPlans;
use App\Services\Reselling\Register\{LicenseMonths, LineFit, LinkDeviation, LinkProposer, PeriodLinker, ResaleInvoiceDraftService};
use App\Support\{ErrorText, Sqid};
use App\Support\Query\DateRange;
use CommonToolkit\Helper\Data\StringHelper;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{DB, Log};
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Abrechnungsperioden und ihre Rechnungsbezüge (Feature 152, MVP-761):
 * Vorschlagslauf, Bestätigen, Verzichten, manuelle Bezüge — die Antwort auf
 * „was wurde berechnet und was nicht".
 */
class ResalePeriodController extends Controller {
    use ResolvesCurrentOrganization;

    private const int PER_PAGE = 50;

    /** Lizenzpositionen ohne Abo: mehr zeigt die Periodenseite nicht (C12). */
    private const int UNLINKED_LIMIT = 100;

    public function __construct(private readonly PeriodLinker $linker, private readonly InvoiceMirror $mirror) {}

    public function index(Request $request): View {
        $organization = $this->currentOrganizationOrAbort(404);
        $today = ResalePeriod::today();
        // Standard „Nur Probleme" (Phase 163, MVP-1429): Vorschläge gelten ohne Bestätigung, hier steht, wo Geld fehlt.
        $filters = [
            'status' => (string) $request->query('status', 'problems'),
            'customer' => (string) $request->query('customer', ''),
            'q' => trim((string) $request->query('q', '')),
        ];
        $query = ResalePeriod::query()
            ->with(['subscription.customer:id,name', 'subscription.foreignCustomer:id,name,customer_id', 'subscription.foreignCustomer.customer:id,name', 'links'])
            ->started($today);
        if ($filters['status'] === 'problems') {
            // Probleme = offen, teilweise, strittig — unbestätigte Vorschläge sind keine (Filter „proposed" als Stichprobe).
            $query->whereIn('status', [PeriodStatus::Open->value, PeriodStatus::Partial->value, PeriodStatus::Disputed->value]);
        } elseif ($filters['status'] === 'proposed') {
            $query->whereIn('status', [PeriodStatus::Billed->value, PeriodStatus::Partial->value])->whereNull('decided_at')
                ->whereHas('links', static fn(Builder $l) => $l->where('origin', LinkOrigin::Proposed->value));
        } elseif (PeriodStatus::tryFrom($filters['status']) !== null) {
            $query->where('status', $filters['status']);
        }
        $customerId = $filters['customer'] !== '' ? Sqid::decode(Customer::class, $filters['customer']) : null;
        $customer = $customerId !== null ? Customer::query()->find($customerId) : null;
        if ($customer !== null) {
            $query->whereHas('subscription', static fn(Builder $s) => $s->where(static fn(Builder $w) => $w->where('customer_id', $customer->id)
                ->orWhereIn('foreign_customer_id', \App\Models\Customer\ForeignCustomer::query()->where('customer_id', $customer->id)->select('id'))));
        }
        if ($filters['q'] !== '') {
            $q = $filters['q'];
            // Auch nach Rechnungsnummer (Pilot 2026-11-01): die Perioden, an denen der Beleg hängt.
            $query->where(static fn(Builder $outer) => $outer
                ->whereHas('subscription', static fn(Builder $s) => $s->where(static fn(Builder $w) => $w->whereLikeEscaped('label', $q)
                    ->orWhereLikeEscaped('company_name', $q)
                    ->orWhereHas('customer', static fn(Builder $c) => $c->whereLikeEscaped('name', $q))
                    ->orWhereHas('foreignCustomer', static fn(Builder $f) => $f->whereLikeEscaped('name', $q))))
                ->orWhereHas('links', static fn(Builder $l) => $l->whereLikeEscaped('voucher_number', $q)));
        }
        $periods = $query->orderBy('starts_on')->orderBy('subscription_id')->paginate(self::PER_PAGE)->withQueryString();
        $this->mirror->preload($organization, $periods->getCollection()->flatMap(static fn(ResalePeriod $p) => $p->links));

        $counts = ResalePeriod::query()->where('starts_on', '<', DateRange::dayAfter($today))
            ->whereHas('subscription', static fn(Builder $s) => $s->where('is_own_holding', false))
            ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->all();

        // Lizenzpositionen ohne Bezug zu einer Periode (alle Quellen) — Hinweis auf
        // fehlende Abos oder falsche Halter; gezählt einmal, geladen begrenzt (C12).
        $unlinked = $this->mirror->unlinkedLines($organization, self::UNLINKED_LIMIT);
        // Bewusst ignorierte Positionen (Phase 163, MVP-1432) mit ihrer Spiegelzeile — zurückholbar.
        $ignored = ResaleIgnoredLine::query()->with('creator:id,name')->latest()->limit(self::UNLINKED_LIMIT)->get();
        $ignoredLines = [];
        foreach ($ignored->groupBy('linkable_type') as $morph => $rows) {
            foreach ($this->mirror->linesByMorph($organization, (string) $morph, array_values(array_map('intval', $rows->pluck('linkable_id')->all()))) as $id => $line) {
                $ignoredLines[$morph . ':' . $id] = $line;
            }
        }

        return view('finance.resale.periods', [
            'periods' => $periods,
            'filters' => $filters,
            'filterCustomer' => $customer,
            'counts' => $counts,
            'statuses' => PeriodStatus::cases(),
            'today' => $today,
            'unlinkedTotal' => $unlinked['total'],
            'unlinked' => $unlinked['lines'],
            'ignored' => $ignored,
            'ignoredLines' => $ignoredLines,
            // Serienvorlage läuft noch für diese Periode (Phase 163, MVP-1431): Hinweis statt Alarm.
            'plannedNext' => app(RecurringPlans::class)->nextExecutions($organization),
        ]);
    }

    /** Position ohne Abo bewusst ausblenden (Phase 163, MVP-1432): Historie, Partner-Sammelrechnung, Fremdprodukt. */
    public function ignoreLine(Request $request): RedirectResponse {
        $organization = $this->currentOrganizationOrAbort(404);
        $data = $request->validate(['key' => ['required', 'string', 'max:64'], 'note' => ['nullable', 'string', 'max:255']]);
        $line = $this->mirror->lineByKey($organization, $data['key']);
        if ($line === null) {
            throw ValidationException::withMessages(['key' => (string) __('resale.unlinked.error.missing')]);
        }
        ResaleIgnoredLine::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'linkable_type' => $line->morphClass, 'linkable_id' => $line->morphId],
            ['note' => StringHelper::trimToNull($data['note'] ?? null), 'created_by' => $request->user()?->id],
        );

        return back()->with('success', __('resale.unlinked.flash.ignored', ['voucher' => $line->voucherNumber ?? '—']));
    }

    public function restoreLine(ResaleIgnoredLine $ignored): RedirectResponse {
        $ignored->delete();

        return back()->with('success', __('resale.unlinked.flash.restored'));
    }

    public function propose(LinkProposer $proposer): RedirectResponse {
        $organization = $this->currentOrganizationOrAbort(404);
        try {
            $result = $proposer->propose($organization);
        } catch (RuntimeException $e) {
            // Lauf läuft schon (Sperre je Organisation): Hinweis statt 500.
            return back()->with('warning', ErrorText::for($e));
        }

        return back()->with('success', __('resale.link.flash.proposed', $result));
    }

    public function confirm(Request $request, ResalePeriod $period): RedirectResponse {
        // Derselbe Guard wie in der Sammelaktion (Sicherheitsaudit 2026-11-02, sec-05): ohne offenen Vorschlag
        // oder an einer bevorstehenden Periode gäbe es sonst eine „Entscheidung“ mit leerer Belegliste.
        if (! $period->isConfirmable()) {
            return back()->with('error', __('resale.link.error.not_confirmable'));
        }
        $this->confirmPeriod($period, $request->user()?->id, (string) $request->input('note', ''));

        return back()->with('success', __('resale.link.flash.confirmed'));
    }

    /** Vorschläge einer Periode bestätigen — Einzel- und Sammelaktion schreiben dasselbe Audit. */
    private function confirmPeriod(ResalePeriod $period, ?int $userId, string $note): void {
        $period->links()->where('origin', LinkOrigin::Proposed->value)->update(['origin' => LinkOrigin::Confirmed->value, 'confirmed_at' => now()]);
        $period->unsetRelation('links');
        $this->linker->settle($period, $userId, $note);
        $period->audit('resale_period.confirmed', ['status' => $period->status->value, 'vouchers' => $period->links->pluck('voucher_number')->all()]);
    }

    /**
     * Sammelaktion (Feature 185, MVP-1415): Vorschläge der gewählten Perioden bestätigen.
     * Übersprungen wird, was keinen offenen Vorschlag hat oder noch bevorsteht.
     */
    public function bulkConfirm(Request $request): RedirectResponse {
        $periods = $this->selectedPeriods($request);
        $done = 0;
        foreach ($periods as $period) {
            if (! $period->isConfirmable()) {
                continue;
            }
            $this->confirmPeriod($period, $request->user()?->id, '');
            $done++;
        }
        $skipped = $periods->count() - $done;

        return redirect()->toList('finance.resale.periods.index')
            ->with($done === 0 ? 'warning' : ($skipped > 0 ? 'warning' : 'success'), __('resale.bulk.flash.confirmed', ['done' => $done, 'skipped' => $skipped]));
    }

    public function bulkWaiveCreate(Request $request): View {
        $periods = $this->selectedPeriods($request)->load('subscription');

        return view('finance.resale._bulk_waive_dialog', ['periods' => $periods]);
    }

    /** Verzichten oder strittig stellen mit einem Grund für alle — je Periode derselbe Weg und dasselbe Audit wie einzeln. */
    public function bulkWaive(BulkWaiveResalePeriodsRequest $request): RedirectResponse {
        $periods = ResalePeriod::query()->whereKey($request->periodIds())->get();
        $done = 0;
        foreach ($periods as $period) {
            if (! $period->isDecidable()) {
                continue;
            }
            $this->linker->decide($period, $request->status(), $request->reason(), $request->user()?->id);
            $done++;
        }
        $skipped = $periods->count() - $done;

        return redirect()->toList('finance.resale.periods.index')
            ->with($done === 0 ? 'warning' : 'success', __('resale.bulk.flash.waived', ['done' => $done, 'skipped' => $skipped]));
    }

    /** Rechnungsentwurf je Rechnungsempfänger der gewählten Perioden (alle offenen Perioden des Empfängers, wie der Dialog). */
    public function bulkDraft(Request $request, ResaleInvoiceDraftService $drafts): RedirectResponse {
        $organization = $this->currentOrganizationOrAbort(404);
        $periods = $this->selectedPeriods($request)->load('subscription.customer', 'subscription.foreignCustomer.customer');
        $recipients = [];
        foreach ($periods as $period) {
            $recipient = $period->subscription->billedTo();
            if ($recipient !== null) {
                $recipients[$recipient->id] = $recipient;
            }
        }
        if ($recipients === []) {
            return redirect()->toList('finance.resale.periods.index')->with('warning', __('resale.bulk.flash.nothing'));
        }
        $lines = [];
        $failed = 0;
        foreach ($recipients as $recipient) {
            try {
                $result = $drafts->draft($organization, $recipient, $request->user());
                $lines[] = __($result['local'] ? 'resale.draft_flash.created_local' : 'resale.draft_flash.created', [
                    'customer' => $recipient->name, 'lines' => $result['lines'], 'net' => Money::ofFloat($result['net'], $recipient->currency, 2)->format(), 'id' => $result['draft_id'],
                    'target' => \App\Enums\Finance\TransferTarget::tryFrom((string) $result['target'])?->label() ?? $result['target'],
                ]);
            } catch (\Throwable $e) {
                $failed++;
                $lines[] = __('resale.bulk.flash.draft_failed', ['customer' => $recipient->name, 'error' => $e::class === RuntimeException::class ? ErrorText::for($e) : (string) __('resale.draft_flash.failed')]);
                if ($e::class !== RuntimeException::class) {
                    Log::warning('resale: Sammel-Rechnungsentwurf fehlgeschlagen', ['customer_id' => $recipient->id, 'exception' => $e::class, 'message' => $e->getMessage()]);
                }
            }
        }

        return redirect()->toList('finance.resale.periods.index')->with($failed > 0 ? 'warning' : 'success', implode(' · ', $lines));
    }

    /**
     * Gewählte Perioden der Organisation aus `ids[]` (Sqids, höchstens 200).
     *
     * @return Collection<int, ResalePeriod>
     */
    private function selectedPeriods(Request $request): Collection {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:' . BulkWaiveResalePeriodsRequest::MAX_IDS],
            'ids.*' => ['string', 'max:64'],
        ]);
        $ids = Sqid::decodeMany(ResalePeriod::class, $data['ids']);

        return ResalePeriod::query()->whereKey($ids)->with('links')->orderBy('starts_on')->get();
    }

    /**
     * Beleg hinter einem Rechnungsbezug (Nachbesserung 2026-10-27): Kopf, Text,
     * Leistungszeitraum, alle Positionen mit ihrem Verbrauch — neben einer
     * Periode dazu der Vergleich, ob Datum, Leistung und Artikel zu ihr passen.
     */
    public function voucherShow(Request $request, string $source, string $voucher, InvoiceMirror $mirror, PeriodLinker $linker): View {
        $organization = $this->currentOrganizationOrAbort(404);
        $mirrorVoucher = $mirror->voucherByKey($organization, $source, $voucher);
        if ($mirrorVoucher === null) {
            abort(404);
        }
        $periodId = Sqid::decode(ResalePeriod::class, (string) $request->query('period', ''));
        $period = $periodId !== null ? ResalePeriod::query()->with('subscription.customer', 'subscription.foreignCustomer', 'links')->find($periodId) : null;
        $highlight = (int) $request->query('line', 0);
        $lines = collect($mirrorVoucher->lines);
        $line = $lines->first(static fn(MirrorLine $l): bool => $l->morphId === $highlight)
            ?? $lines->first(static fn(MirrorLine $l): bool => $l->articleIsLicence)
            ?? $lines->first();
        $comparison = null;
        if ($period !== null && $line !== null) {
            $reference = LicenseMonths::referenceDate($line);
            // Was DIESER Bezug an der Periode deckt: eine 24-Monats-Position kann je 12 an zwei Perioden gehen.
            $covers = $period->links
                ->filter(static fn(ResalePeriodLink $l): bool => $l->linkable_type === $line->morphClass && (int) $l->linkable_id === $line->morphId)
                ->sum(static fn(ResalePeriodLink $l): float => (float) $l->months);
            $comparison = [
                'line' => $line,
                'days' => $reference !== null ? (int) $period->starts_on->diffInDays($reference, false) : null,
                'in_window' => LinkProposer::inWindow($period, $line),
                'service' => $line->serviceFrom !== null || $line->serviceTo !== null ? LicenseMonths::serviceCovers($line, $period->starts_on) : null,
                // Artikelschlüssel, Namensabgleich oder (Domain-Abo) der Domainname — dieselbe Regel wie im Vorschlagslauf.
                'article' => LinkProposer::matchesProductOf($period->subscription, $line, new ProductNameMatcher),
                'sure' => LinkProposer::isSure($period, $period->subscription, $line),
                'line_months' => LicenseMonths::ofLine($line),
                // Lizenzen × Monate der Position aus dem Leistungszeitraum — „24 Monat" ist meist EINE Lizenz über zwei Jahre.
                'split' => LicenseMonths::split($line),
                'certain' => LicenseMonths::isLicenceCountCertain($line),
                'reference' => $reference,
                'reference_kind' => $reference !== null && $line->serviceFrom !== null ? 'service' : 'invoice',
                'needed' => $period->requiredMonths(),
                'term' => $period->termMonths(),
                'covers' => $covers > 0.001 ? (float) $covers : null,
            ];
        }

        return view('finance.resale._voucher_dialog', [
            'voucher' => $mirrorVoucher,
            'period' => $period,
            'highlight' => $highlight,
            'consumed' => $linker->consumed($mirrorVoucher->lines),
            'comparison' => $comparison,
        ]);
    }

    public function waiveCreate(Request $request, ResalePeriod $period): View {
        // Vorbelegter Grund, etwa „Forderungsausfall: Rechnung … storniert“ aus der Abgleichstafel (Phase 166, MVP-1451).
        $reason = StringHelper::trimToNull(mb_substr((string) $request->query('reason', ''), 0, 255));

        return view('finance.resale._waive_dialog', ['period' => $period->load('subscription'), 'reasonDefault' => $reason ?? '']);
    }

    public function waive(WaiveResalePeriodRequest $request, ResalePeriod $period): RedirectResponse {
        try {
            $this->linker->decide($period, $request->status(), $request->reason(), $request->user()?->id);
        } catch (\InvalidArgumentException|RuntimeException $e) {
            // Entschieden oder bevorstehend: der Dialog zeigt den Grund (Sicherheitsaudit 2026-11-02, sec-03).
            throw ValidationException::withMessages(['decision' => ErrorText::for($e)]);
        }

        return redirect(url()->previous(route('finance.resale.periods.index')))->with('success', __('resale.link.flash.waived'));
    }

    public function reopen(ResalePeriod $period): RedirectResponse {
        try {
            $this->linker->reopen($period);
        } catch (RuntimeException $e) {
            return back()->with('error', ErrorText::for($e));
        }

        return back()->with('success', __('resale.link.flash.reopened'));
    }

    /**
     * Abweichende Bezüge einer Periode begründen (MVP-1769): anderer Artikel
     * oder anderer Betrag bleibt stehen, zählt aber nicht mehr als Prüffall.
     */
    public function deviationStore(Request $request, ResalePeriod $period): RedirectResponse {
        $reason = (string) $request->validate(['deviation_reason' => ['required', 'string', 'max:255']])['deviation_reason'];
        $period->forceFill(['deviation_note' => trim($reason)])->save();
        $period->audit('resale_period.deviation_accepted', ['reason' => trim($reason)]);

        return back()->with('success', __('resale.deviation.flash'));
    }

    /**
     * Dialog für den manuellen Bezug: nur Abo-Positionen (Artikel laut
     * Einstufung) des Empfängers im Fenster der Periode, je Position
     * Lizenzen × Monate und der noch freie Rest; verbrauchte Positionen
     * bleiben sichtbar, aber gesperrt. Support-Stunden und Hardware haben
     * hier nichts verloren — sie waren die lange Liste. Alle übrigen Rechnungen
     * des Empfängers (Suche nach Nummer, Pilot 2026-11-01) kommen erst mit
     * `all=1` — sonst lädt jeder Dialog alle Rechnungen seit Beginn
     * (Leistungsanalyse 2026-11-02, perfc-08).
     */
    public function linkCreate(Request $request, ResalePeriod $period): View {
        $organization = $this->currentOrganizationOrAbort(404);
        $all = $request->boolean('all');
        $period->load(['subscription.customer', 'subscription.foreignCustomer.customer', 'links']);
        $billedTo = $period->subscription->billedTo();
        $hasSource = $billedTo !== null && $this->mirror->coversRecipient($organization, $billedTo);
        $candidates = $billedTo === null ? ['window' => collect(), 'other' => collect()] : $this->mirror->candidatesFor($organization, $billedTo->id, $period, $all);
        // Bezüge an DIESER Periode zählen nicht: ein erneuter Bezug ersetzt sie; sie werden nur markiert.
        $consumed = $this->linker->consumed($candidates['window']->concat($candidates['other']), $period);
        $linked = $period->links->map(static fn(ResalePeriodLink $l): string => $l->mirrorIdentity())->all();
        $competitors = LineFit::competitorsOf($period);
        $groups = ['window' => [], 'other' => []];
        foreach ($candidates as $group => $lines) {
            foreach ($lines as $line) {
                $split = LicenseMonths::split($line);
                $months = $split['licences'] * $split['months'];
                $taken = $consumed[$line->identity()] ?? null;
                $free = max(0.0, $months - ($taken['months'] ?? 0.0));
                $groups[$group][] = [
                    'line' => $line,
                    'licences' => $split['licences'],
                    'per_licence' => $split['months'],
                    'free' => $free,
                    'used' => in_array($line->identity(), $linked, true) || $free <= 0.001,
                    'partly' => $free > 0.001 && $free < $months - 0.001,
                    'taken_by' => $taken['periods'] ?? [],
                    'fit' => LineFit::of($line, $period, $competitors),
                    'deviation' => LinkDeviation::of($period, $line, max(0.01, min($free, $period->openMonths()))),
                    // Suche im Dialog (Pilot 2026-11-01): Nummer, Datum, Leistungszeitraum, Artikel.
                    'haystack' => mb_strtolower(implode(' ', array_filter([$line->voucherNumber, $line->voucherDate?->format('d.m.Y'), $line->servicePeriodLabel(), $line->label()]))),
                ];
            }
        }
        // Passende zuerst (Phase 166, MVP-1448), sonst neueste Rechnung zuerst wie aus dem Spiegel.
        usort($groups['window'], static fn(array $a, array $b): int => $a['fit']->rank() <=> $b['fit']->rank());

        return view('finance.resale._link_dialog', [
            'period' => $period,
            'rows' => $groups['window'],
            'others' => $groups['other'],
            'needed' => $period->openMonths(),
            'hasSource' => $hasSource,
            'all' => $all,
        ]);
    }

    public function linkStore(LinkResalePeriodRequest $request, ResalePeriod $period): RedirectResponse {
        $line = $request->line();
        if ($line === null) {
            throw ValidationException::withMessages(['line_id' => (string) __('resale.link.error.line_missing')]);
        }
        $link = $this->attach($period, $line, $request->months(), $request->note(), $request->user()?->id, $request->input('deviation_reason'));

        // Zurück dorthin, wo der Dialog geöffnet wurde (Mappe, Abo-Seite, Perioden-Liste) — wie beim Verzicht.
        return redirect(url()->previous(route('finance.resale.show', $period->subscription->sqid)))->with('success', __('resale.link.flash.linked', ['voucher' => (string) $link->voucher_number]));
    }

    /**
     * Schnellzuordnung aus der Rechnungsliste des Abos: Position → gewählte Periode.
     */
    public function quickLink(QuickLinkResalePeriodRequest $request, ResaleSubscription $subscription): RedirectResponse {
        $period = $request->period();
        $line = $request->line();
        if ($period === null || $line === null) {
            throw ValidationException::withMessages(['line_id' => (string) __('resale.link.error.line_missing')]);
        }
        $link = $this->attach($period, $line, $request->months(), null, $request->user()?->id, $request->input('deviation_reason'));

        return redirect()->route('finance.resale.show', $subscription->sqid)->with('success', __('resale.link.flash.linked', ['voucher' => (string) $link->voucher_number]));
    }

    /** Bezug schreiben; „mehr als frei" wird zum Feldfehler an `months`. */
    private function attach(ResalePeriod $period, MirrorLine $line, float $months, ?string $note, ?int $userId, mixed $reason = null): ResalePeriodLink {
        try {
            return $this->linker->attach($period, $line, $months, $note, $userId, is_string($reason) ? $reason : null);
        } catch (ResaleLinkDeviationException $e) {
            throw ValidationException::withMessages(['deviation_reason' => ErrorText::for($e)]);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['months' => ErrorText::for($e)]);
        }
    }

    /**
     * Prüffall „zeitlich unpassend" (Feature 185, MVP-1403): Bezug auf eine
     * andere Periode DESSELBEN Abos verschieben — als Lösen plus neuer Bezug
     * mit denselben Monaten, damit die Überbuchungsprüfung greift.
     */
    public function linkMove(Request $request, ResalePeriodLink $link): RedirectResponse {
        $target = ResalePeriod::query()->find(\App\Support\Sqid::decode(ResalePeriod::class, (string) $request->input('period_id', '')) ?? 0);
        if ($target === null || $target->subscription_id !== $link->subscription_id || $target->id === $link->period_id) {
            throw ValidationException::withMessages(['period_id' => (string) __('resale.link.error.line_missing')]);
        }
        $line = $link->mirrorLine();
        if ($line === null) {
            throw ValidationException::withMessages(['period_id' => (string) __('resale.link.error.line_missing')]);
        }
        $source = $link->period;
        // Hängt dieselbe Position schon an der Zielperiode, ersetzt der neue Bezug sie — beide zusammen zählen.
        $months = abs((float) $link->months) + abs((float) (ResalePeriodLink::query()->where('period_id', $target->id)
            ->where('linkable_type', $link->linkable_type)->where('linkable_id', $link->linkable_id)->value('months') ?? 0));
        // In einer Transaktion (Phase 167, MVP-1452): scheitert der neue Bezug (Zielperiode voll), bleibt der alte.
        $moved = DB::transaction(function () use ($link, $source, $target, $line, $months, $request): ResalePeriodLink {
            $link->delete();
            $source->unsetRelation('links');
            $this->linker->settle($source, null, null, false);

            return $this->attach($target, $line, abs($months), $link->note, $request->user()?->id);
        });
        $target->audit('resale_period.link_moved', ['voucher_number' => $moved->voucher_number, 'months' => $moved->months, 'from' => $source->label(), 'status_now' => $target->status->value]);

        return back()->with('success', __('resale.account.finding.move_flash', ['period' => $target->label()]));
    }

    public function linkDestroy(ResalePeriodLink $link): RedirectResponse {
        DB::transaction(fn () => $this->removeLink($link));

        return back()->with('success', __('resale.link.flash.unlinked'));
    }

    /** Mehrere Bezüge in einem Schritt lösen (MVP-1784): die Prüffall-Liste lädt einmal statt je Bezug. */
    public function linkBulkDestroy(Request $request): RedirectResponse {
        $ids = [];
        foreach ((array) $request->input('ids', []) as $sqid) {
            $id = is_string($sqid) ? Sqid::decode(ResalePeriodLink::class, $sqid) : null;
            if ($id !== null) {
                $ids[] = $id;
            }
        }
        $links = $ids === [] ? collect() : ResalePeriodLink::query()->whereIn('id', $ids)->with('period')->get();
        DB::transaction(function () use ($links): void {
            foreach ($links as $link) {
                $this->removeLink($link);
            }
        });

        return back()->with('success', trans_choice('resale.link.flash.unlinked_many', $links->count(), ['count' => $links->count()]));
    }

    private function removeLink(ResalePeriodLink $link): void {
        $period = $link->period;
        $link->delete();
        $period->unsetRelation('links');
        $this->linker->settle($period, null, null, false);
        $period->audit('resale_period.link_removed', ['voucher_number' => $link->voucher_number, 'months' => $link->months, 'origin' => $link->origin->value, 'status_now' => $period->status->value]);
    }
}
