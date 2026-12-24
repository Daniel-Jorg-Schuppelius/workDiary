<?php
/*
 * Created on   : Wed Jul 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Enums\Billing\DocumentDirection;
use App\Enums\Document\DocumentType;
use App\Enums\Invoicing\{IncomingEInvoiceStatus, IncomingInvoiceRecognition, IncomingInvoiceTransferStatus};
use App\Exceptions\IncomingInvoiceDecisionException;
use App\Http\Controllers\Concerns\{AuthorizesOrganizationManagement, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Jobs\Invoicing\AnalyzeIncomingInvoicePagesJob;
use App\Models\Accounting\FixedAsset;
use App\Models\Customer\Customer;
use App\Models\Document\Document;
use App\Models\Finance\PaymentAllocation;
use App\Models\Invoicing\{IncomingEInvoice, IncomingEInvoiceTransfer};
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Services\Invoicing\EInvoice\{IncomingEInvoiceService, IncomingInvoiceQueue, IncomingInvoiceTransferGate, IncomingInvoiceTransferService};
use App\Services\Invoicing\GiroCode\GiroCodeReader;
use App\Services\Invoicing\IncomingInvoiceCoverage;
use App\Services\Invoicing\Mail\IncomingMailOriginRefresher;
use App\Services\Invoicing\Requirements\IncomingInvoiceRequirements;
use App\Support\{CarbonFmt, ErrorText, SortableQuery, Sqid, Tz};
use CommonToolkit\Helper\Data\CryptoHelper;
use CommonToolkit\Helper\FileSystem\File;
use ERechnungToolkit\Generators\InvoiceHtmlGenerator;
use Illuminate\Http\{RedirectResponse, Request, UploadedFile};
use Illuminate\Support\Facades\{Auth, Gate, Storage};
use Illuminate\View\View;

/**
 * Eingangs-E-Rechnung (Nachtrag 045b): Empfang + Visualisierung von
 * XRechnung/ZUGFeRD. Die Rechnung wird als Document (Typ Rechnung) im DMS
 * abgelegt — KEINE lokale Invoice (Rechnungshoheit beim externen
 * Faktura-Programm); die Detailseite parst das Original bei jedem Aufruf.
 */
class IncomingInvoiceController extends Controller {
    use AuthorizesOrganizationManagement;
    use ResolvesGlobalDateRange;

    public function __construct(
        private readonly IncomingEInvoiceService $eInvoices,
        private readonly IncomingInvoiceTransferService $transfers,
        private readonly IncomingInvoiceQueue $queue,
    ) {}

    /** Reiter der Arbeitsliste (MVP-1110/1111): benannte Filterzustände. */
    public const array TABS = ['assign', 'review', 'waiting', 'transfer', 'failed', 'duplicates', 'rejected', 'all'];

    /** Sortierbare Spalten → SQL-Spalte. */
    private const array SORTS = [
        'received_at' => 'received_at',
        'issue_date' => 'issue_date',
        'amount' => 'amount_gross',
        'number' => 'invoice_number',
    ];

    /**
     * Arbeitsliste des Rechnungseingangs (Feature 163, MVP-1110): Zuzuordnen
     * und Zu prüfen immer vollständig, „Alle“ im globalen Zeitraum. Sichtbar
     * ist, was das Original im DMS sehen lässt.
     */
    public function index(Request $request): View {
        Gate::authorize('viewAny', Document::class);
        $user = $this->authUser();
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'assign';
        [$sort, $dir] = SortableQuery::resolve($request, self::SORTS, 'received_at');
        $direction = DocumentDirection::tryFrom($request->string('direction')->toString());
        $recognition = IncomingInvoiceRecognition::tryFrom($request->string('recognition')->toString());
        $status = IncomingEInvoiceStatus::tryFrom($request->string('status')->toString());
        $term = trim($request->string('q')->toString());

        $open = [IncomingInvoiceTransferStatus::Pending, IncomingInvoiceTransferStatus::Waiting];
        $failed = [IncomingInvoiceTransferStatus::Failed];
        $bounds = Tz::dayBounds(...$this->globalDateRangeBounds());

        $query = match ($tab) {
            'assign' => IncomingEInvoice::query()->visibleTo($user)->awaitingAssignment(),
            'review' => IncomingEInvoice::query()->visibleTo($user)->awaitingReview(),
            'waiting' => IncomingEInvoice::query()->visibleTo($user)->awaitingInvoice(),
            'transfer' => IncomingEInvoice::query()->visibleTo($user)->inTransfer($open),
            'failed' => IncomingEInvoice::query()->visibleTo($user)->inTransfer($failed),
            'duplicates' => IncomingEInvoice::query()->visibleTo($user)->openDuplicates(),
            'rejected' => IncomingEInvoice::query()->visibleTo($user)->rejected(),
            // Aufgeteilte Sammel-PDF (Feature 208): in der Liste stehen ihre Teile, der Sammel-Eingang bleibt am Original.
            default => IncomingEInvoice::query()->visibleTo($user)->where('status', '!=', IncomingEInvoiceStatus::Split->value)->whereBetween('received_at', $bounds),
        };
        $query->with(['document', 'supplier:id,name,is_collective', 'customer:id,name,is_collective', 'duplicateOf:id,status'])
            ->when(in_array($tab, ['transfer', 'failed'], true), static fn ($q) => $q->with('transfers'))
            ->when($direction !== null, static fn ($q) => $q->where('direction', $direction?->value))
            ->when($recognition !== null, static fn ($q) => $q->where('recognition', $recognition?->value))
            ->when($status !== null && $tab === 'all', static fn ($q) => $q->where('status', $status?->value))
            ->when($term !== '', static fn ($q) => $q->where(static fn ($w) => $w->whereLikeEscaped('invoice_number', $term)
                ->orWhereLikeEscaped('seller_name', $term)->orWhereLikeEscaped('buyer_name', $term)->orWhereLikeEscaped('sender_email', $term)));
        $query->orderBy(self::SORTS[$sort], $dir)->orderByDesc('id');

        return view('finance.incoming-invoices.index', [
            'incomings' => $query->paginate(25)->withQueryString(),
            'tab' => $tab,
            'sort' => $sort,
            'dir' => $dir,
            'assignCount' => IncomingEInvoice::query()->visibleTo($user)->awaitingAssignment()->count(),
            'reviewCount' => IncomingEInvoice::query()->visibleTo($user)->awaitingReview()->count(),
            'waitingCount' => IncomingEInvoice::query()->visibleTo($user)->awaitingInvoice()->count(),
            'transferCount' => IncomingEInvoice::query()->visibleTo($user)->inTransfer($open)->count(),
            'failedCount' => IncomingEInvoice::query()->visibleTo($user)->inTransfer($failed)->count(),
            'duplicateCount' => IncomingEInvoice::query()->visibleTo($user)->openDuplicates()->count(),
            'rejectedCount' => IncomingEInvoice::query()->visibleTo($user)->rejected()->count(),
            'canUpload' => Gate::allows('create', Document::class),
            'canManage' => $user->canManageBilling(),
            // Sammelaktion (MVP-1224) auch für zugeordnete, noch nicht übergebene Eingänge: umhängen, aufheben.
            'bulkParties' => in_array($tab, ['assign', 'review', 'waiting', 'all'], true) && $user->canManageBilling() ? $this->assignmentOptions() : null,
            'bulkDiscard' => $tab === 'rejected' && $user->canManageBilling(),
            // Durcharbeiten (MVP-1806): Einstieg beim ersten Eingang des Reiters.
            'queue' => IncomingInvoiceQueue::from($tab),
            'queueStart' => IncomingInvoiceQueue::from($tab) !== null ? $this->queue->first($tab, $user)?->document : null,
            'kindHints' => app(\App\Services\Invoicing\EInvoice\IncomingInvoiceKindHints::class),
        ]);
    }

    /** Abgelehnte Eingänge endgültig löschen (Sammelaktion, MVP-1212): Beleg, Dokument, Dateien — es bleibt der Audit-Eintrag. */
    public function bulkDiscard(Request $request): RedirectResponse {
        $actor = $this->authorizeBilling();
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['string', 'max:64'],
        ]);
        $ids = Sqid::decodeMany(IncomingEInvoice::class, $data['ids']);
        $deleted = 0;
        $skipped = 0;
        foreach (IncomingEInvoice::query()->whereKey($ids)->where('status', IncomingEInvoiceStatus::Rejected->value)->get() as $incoming) {
            try {
                $this->eInvoices->discard($incoming, (string) __('Von Hand endgültig gelöscht.'), $actor);
                $deleted++;
            } catch (\RuntimeException) {
                $skipped++;
            }
        }
        $skipped = count($ids) - $deleted;

        return redirect()->toList('finance.incoming-invoices.index')
            ->with($skipped > 0 ? 'warning' : 'success', __(':deleted Eingänge endgültig gelöscht, :skipped übersprungen.', ['deleted' => $deleted, 'skipped' => $skipped]));
    }

    /**
     * „Keine Rechnung – löschen“ (MVP-1805) für die Auswahl oder einen Eingang
     * (`only`): Zuordnung aufheben, ablehnen, verwerfen. Übergebene, schon
     * entschiedene und gehaltene Eingänge bleiben mit Grund stehen.
     */
    public function notInvoice(Request $request): RedirectResponse {
        $actor = $this->authorizeBilling();
        $data = $request->validate([
            'only' => ['nullable', 'string', 'max:64'],
            'ids' => ['required_without:only', 'array', 'max:200'],
            'ids.*' => ['string', 'max:64'],
        ]);
        $single = isset($data['only']);
        $ids = Sqid::decodeMany(IncomingEInvoice::class, $single ? [(string) $data['only']] : $data['ids']);
        $deleted = 0;
        /** @var array<string, int> $skipped */
        $skipped = [];
        $last = null;
        foreach (IncomingEInvoice::query()->whereKey($ids)->get() as $incoming) {
            try {
                $this->eInvoices->dismissAsNoInvoice($incoming, $actor);
                $deleted++;
                $last = $incoming;
            } catch (\RuntimeException $e) {
                $reason = ErrorText::for($e);
                $skipped[$reason] = ($skipped[$reason] ?? 0) + 1;
            }
        }
        if ($single) {
            if ($last === null) {
                return back()->with('error', array_key_first($skipped) ?? (string) __('Der Eingang wurde nicht gefunden.'));
            }
            $next = $this->queue->continueUrl(IncomingInvoiceQueue::from($request->input('queue')), $actor, $last);

            return ($next !== null ? redirect()->to($next) : redirect()->toList('finance.incoming-invoices.index'))
                ->with('success', __('Eingang als „keine Rechnung“ gelöscht.'));
        }
        $message = (string) __(':deleted Eingänge als „keine Rechnung“ gelöscht, :skipped übersprungen.', ['deleted' => $deleted, 'skipped' => count($ids) - $deleted]);
        if ($skipped !== []) {
            arsort($skipped);
            $message .= ' ' . __('Gründe: :reasons', ['reasons' => implode(' ', array_map(static fn (string $reason, int $count): string => $count . ' × ' . $reason, array_keys($skipped), $skipped))]);
        }

        return redirect()->toList('finance.incoming-invoices.index')->with($deleted < count($ids) ? 'warning' : 'success', $message);
    }

    /**
     * Auswahl für Zuordnungsdialog und Sammelaktion: Lieferanten und Kunden
     * ohne Sammelkontakte; die Sammelkontakte stehen als eigene Wahl davor.
     *
     * @return array{suppliers: \Illuminate\Support\Collection<int, Supplier>, customers: \Illuminate\Support\Collection<int, Customer>}
     */
    private function assignmentOptions(): array {
        return [
            'suppliers' => Supplier::query()->withoutCollective()->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'vat_id']),
            'customers' => Customer::query()->withoutCollective()->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'vat_id']),
        ];
    }

    public function store(Request $request): RedirectResponse {
        Gate::authorize('create', Document::class);

        // MVP-1066: auch PDF ohne E-Rechnungsdaten und Fotos, mehrere auf einmal.
        $types = 'mimetypes:application/xml,text/xml,text/plain,application/pdf,image/jpeg,image/png,image/tiff';
        $request->validate([
            'files' => ['required_without:file', 'array', 'max:20'],
            'files.*' => ['file', 'max:20480', $types],
            'file' => ['required_without:files', 'file', 'max:20480', $types],
        ]);
        /** @var list<UploadedFile> $files */
        $files = array_values(array_filter((array) ($request->file('files') ?? [$request->file('file')]), static fn ($f): bool => $f instanceof UploadedFile));

        /** @var User $actor */
        $actor = Auth::user();
        // Zentrale Eingangsverarbeitung (MVP-165/167): Hash-Dedup, Parse,
        // Validierung, Vorschläge/Abweichungen, DMS-Ablage — kanalneutral.
        $results = array_map(fn (UploadedFile $file): array => $this->eInvoices->storeIncoming(
            $actor,
            File::read((string) $file->getRealPath()),
            $file->getMimeType(),
            $file->getRealPath(),
            'upload',
            $file,
        ), $files);

        if (count($results) > 1) {
            $count = static fn (string $status): int => count(array_filter($results, static fn (array $r): bool => $r['status'] === $status));

            $message = (string) __(':created Rechnungen erfasst, :duplicates Dubletten, :failed nicht lesbar oder abgewiesen.', [
                'created' => $count('created'),
                'duplicates' => $count('duplicate'),
                'failed' => $count('unreadable') + $count('infected'),
            ]);
            if ($count('discarded') > 0) {
                $message .= ' ' . __(':count laut Posteingangsregel verworfen.', ['count' => $count('discarded')]);
            }
            // Phase 209: A — Dateien, die schon mit einer geprüften Mail kamen, erben deren Urteil (MVP-2100).
            $inherited = count(array_filter($results, static fn (array $r): bool => $r['inherited_trust'] !== null));
            if ($inherited > 0) {
                $message .= ' ' . __('mail_trust.invoice.flash.inherited_count', ['count' => $inherited]);
            }

            return redirect()->toList('finance.incoming-invoices.index')->with('success', $message);
        }

        $result = $results[0];
        $incoming = $result['incoming'];
        if ($result['status'] === 'duplicate' && $incoming !== null) {
            return redirect()->route('finance.incoming-invoices.show', $incoming->document)
                ->with('error', __('Diese E-Rechnung wurde bereits am :date erfasst (Dublette).', [
                    'date' => CarbonFmt::orgTz($incoming->received_at)->isoFormat('L LT'),
                ]));
        }
        if ($result['status'] === 'discarded') {
            return redirect()->toList('finance.incoming-invoices.index')->with('warning', __('Die Datei wurde laut Posteingangsregel verworfen und nicht abgelegt.'));
        }
        if ($result['status'] !== 'created' || $incoming === null || $result['document'] === null) {
            if ($result['status'] === 'infected') {
                return back()->with('error', __('Die Datei wurde von der Sicherheitsprüfung abgewiesen und nicht abgelegt.'));
            }

            return back()->with('error', __('Die Datei ist keine lesbare Rechnung (XRechnung, ZUGFeRD oder PDF/Bild mit erkennbarer Nummer und Summe).'));
        }

        $redirect = redirect()->route('finance.incoming-invoices.show', $result['document'])
            ->with('success', __((bool) data_get($incoming->summary, 'unstructured') ? 'Rechnung :number aus PDF bzw. Bild erkannt — bitte die Werte prüfen.' : 'E-Rechnung :number erfasst und im DMS abgelegt.', [
                'number' => (string) data_get($incoming->summary, 'number'),
            ]));
        // Phase 209: A — Dublette einer Mail-Datei: das Urteil der Mail gilt auch hier (MVP-2100).
        if ($result['inherited_trust'] !== null) {
            $redirect->with('warning', __('mail_trust.invoice.flash.inherited', [
                'date' => CarbonFmt::orgTz($result['inherited_trust']->checked_at)->isoFormat('L LT'),
                'level' => $result['inherited_trust']->level->label(),
            ]));
        }

        return $redirect;
    }

    /**
     * Download der extrahierten Rechnungs-XML (MVP-166, Restpaket):
     * deterministisch aus dem unveränderten Original extrahiert; der
     * Abruf wird als Übergabenachweis auditiert (MVP-168).
     */
    public function xml(Document $document): \Symfony\Component\HttpFoundation\Response {
        Gate::authorize('view', $document);
        abort_unless($document->document_type === DocumentType::Invoice, 404);

        $version = $document->currentVersion;
        abort_if($version === null || ! Storage::disk('local')->exists((string) $version->path), 404);

        $contents = (string) Storage::disk('local')->get((string) $version->path);
        $xml = $this->eInvoices->extractXml($contents, (string) $version->mime, Storage::disk('local')->path((string) $version->path));
        if ($xml === null) {
            return back()->with('error', __('Aus diesem Beleg lässt sich kein Rechnungs-XML extrahieren.'));
        }

        $filename = 'e-rechnung-' . $document->getKey() . '.xml';
        $document->audit('document.einvoice_xml_exported', [
            'filename' => $filename,
            'sha256' => CryptoHelper::hash($xml),
        ]);

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Original neben den erkannten Werten: PDF und Bild wie abgelegt, ein
     * TIFF-Scan als PDF, eine XML-Rechnung als Sichtdarstellung des Toolkits.
     * Fremdes XML läuft nie als Markup, die Darstellung steht in einer
     * Sandbox ohne Skripte.
     */
    public function preview(Document $document): \Symfony\Component\HttpFoundation\Response {
        Gate::authorize('view', $document);
        abort_unless($document->document_type === DocumentType::Invoice, 404);

        $version = $document->currentVersion;
        abort_if($version === null || ! Storage::disk('local')->exists((string) $version->path), 404);
        $contents = (string) Storage::disk('local')->get((string) $version->path);
        $mime = IncomingEInvoiceService::previewMime($contents);
        $parsed = $mime === null ? $this->eInvoices->parse($contents, (string) $version->mime, Storage::disk('local')->path((string) $version->path)) : null;
        abort_if($mime === null && $parsed === null, 404);

        $document->auditConfidentialAccess($this->authUser());

        $sandbox = ['Content-Type' => 'text/html; charset=UTF-8', 'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'self'"];
        if ($parsed !== null) {
            return response((new InvoiceHtmlGenerator)->generate($parsed), 200, $sandbox);
        }
        $body = IncomingEInvoiceService::previewBody($contents);
        if ($body === null) {
            // Die Seite kennt das Scheitern der Umwandlung nicht; das iframe zeigt den Hinweis statt einer Fehlerseite.
            return response()->view('finance.incoming-invoices._preview_unavailable', [], 200, $sandbox);
        }
        $name = (string) $version->original_name;
        if ($body !== $contents) {
            $name = pathinfo($name, PATHINFO_FILENAME) . '.pdf';
        }

        return response($body, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . addcslashes($name, '"\\') . '"',
        ]);
    }

    /**
     * Übergabe an die Buchhaltung. Mit eingeschalteten Zielen (MVP-1111)
     * startet sie sofort für alle Ziele, auch nach ausgeschöpften
     * Wiederholungen; das Tor entscheidet. Ohne Ziel bleibt es beim
     * idempotenten Vermerk nach fachlicher Freigabe (MVP-168).
     */
    public function transfer(IncomingEInvoice $incoming): RedirectResponse {
        $this->authorizeBilling();
        $back = redirect()->route('finance.incoming-invoices.show', $incoming->document);

        $organization = $incoming->organization;
        if ($organization !== null && $this->transfers->hasTargets($organization)) {
            $journals = $this->transfers->transfer($incoming, $this->authUser());
            if ($journals === []) {
                return $back->with('info', __('Kein Buchhaltungsziel gilt für diesen Eingang, oder eine Übergabe läuft gerade.'));
            }
            $done = count(array_filter($journals, static fn (IncomingEInvoiceTransfer $journal): bool => $journal->status->isFinal()));

            return $done === count($journals)
                ? $back->with('success', __('Eingang an die Buchhaltung übergeben.'))
                : $back->with('warning', __('Übergabe: :done von :total Zielen abgeschlossen. Die Gründe stehen bei der Übergabe.', ['done' => $done, 'total' => count($journals)]));
        }

        if (! in_array($incoming->status, [IncomingEInvoiceStatus::Approved, IncomingEInvoiceStatus::PaymentReleased], true)) {
            return back()->with('error', __('Nur fachlich freigegebene Eingänge werden an die Buchhaltung übergeben.'));
        }

        if ($incoming->transferred_at !== null) {
            return $back->with('success', __('Bereits am :date übergeben — kein erneuter Übergabevorgang.', [
                'date' => CarbonFmt::orgTz($incoming->transferred_at)->isoFormat('L LT'),
            ]));
        }

        $incoming->update(['transferred_at' => now(), 'transferred_by' => (int) Auth::id()]);
        $incoming->audit('incoming_einvoice.transferred', ['sha256' => $incoming->sha256]);

        return $back->with('success', __('Eingang an die führende Buchhaltung übergeben.'));
    }

    /**
     * Prüf-Entscheidung (MVP-167): Freigabe, Ablehnung, Rückfrage sowie
     * Zahlungsfreigabe (nur NACH fachlicher Freigabe). Keine automatische
     * Stammdatenänderung — reine Statusführung mit Audit.
     */
    /** Treffer ohne Rechnungsnummer als denselben Beleg übernehmen (MVP-1146). */
    public function linkTransferCandidate(IncomingEInvoice $incoming, string $target): RedirectResponse {
        $this->authorizeBilling();
        $this->transfers->linkCandidate($this->candidateJournal($incoming, $target), $this->authUser());

        return redirect()->route('finance.incoming-invoices.show', $incoming->document)->with('success', __('Mit dem vorhandenen Beleg verknüpft.'));
    }

    /** Anderer Beleg: im Ziel neu anlegen, ohne erneute unscharfe Suche (MVP-1146). */
    public function dismissTransferCandidate(IncomingEInvoice $incoming, string $target): RedirectResponse {
        $this->authorizeBilling();
        $this->transfers->dismissCandidate($this->candidateJournal($incoming, $target), $this->authUser());

        return redirect()->route('finance.incoming-invoices.show', $incoming->document)->with('success', __('Übergabe als neuer Beleg angestoßen.'));
    }

    private function candidateJournal(IncomingEInvoice $incoming, string $target): IncomingEInvoiceTransfer {
        return $incoming->transfers()->where('target', $target)->whereNotNull('candidate_external_id')->firstOrFail();
    }

    /**
     * „Kein Doppel“ (MVP-1145): gibt einen als möglichen Doppel-Eingang
     * gesperrten Eingang frei und stößt die Übergabe an, sofern Ziele bestehen.
     */
    public function clearDuplicate(IncomingEInvoice $incoming): RedirectResponse {
        $this->authorizeBilling();
        $back = redirect()->route('finance.incoming-invoices.show', $incoming->document);
        if (! $incoming->isPossibleDuplicate()) {
            return $back;
        }

        $incoming->forceFill(['duplicate_cleared_user_id' => (int) Auth::id(), 'duplicate_cleared_at' => now()])->save();
        $incoming->audit('incoming_einvoice.duplicate_cleared', ['duplicate_of_id' => $incoming->duplicate_of_id]);

        $organization = $incoming->organization;
        if ($organization !== null && $incoming->counterparty() !== null && $this->transfers->hasTargets($organization)) {
            $this->transfers->transfer($incoming, $this->authUser());
        }

        return $back->with('success', __('Als kein Doppel bestätigt.'));
    }

    /** Herkunfts-Mail aus dem Postfach nachladen (MVP-1813). */
    public function refreshMail(IncomingEInvoice $incoming, IncomingMailOriginRefresher $refresher): RedirectResponse {
        $this->authorizeBilling();
        abort_if($incoming->document === null, 404);
        Gate::authorize('view', $incoming->document);

        return match ($refresher->refresh($incoming)) {
            IncomingMailOriginRefresher::REFRESHED => back()->with('success', __('E-Mail aus dem Postfach nachgeladen.')),
            IncomingMailOriginRefresher::NOT_FOUND => back()->with('warning', __('Das Postfach hat diese E-Mail nicht mehr.')),
            IncomingMailOriginRefresher::FAILED => back()->with('error', __('Das Postfach ist gerade nicht erreichbar.')),
            default => back()->with('error', __('Zu diesem Eingang lässt sich keine E-Mail nachladen.')),
        };
    }

    /** GiroCode nachlesen (MVP-1807): der Stand „Lesewerkzeug fehlt“ stammt vom Eingang und heilt sonst nie. */
    public function rereadGiroCode(IncomingEInvoice $incoming, GiroCodeReader $reader): RedirectResponse {
        $this->authorizeBilling();
        abort_if($incoming->document === null, 404);
        Gate::authorize('view', $incoming->document);
        if (! GiroCodeReader::lacksTool($incoming) || $incoming->isClosed()) {
            return back()->with('error', __('incoming_pdf.girocode.reread.not_needed'));
        }
        if (! $reader->isAvailable()) {
            return back()->with('error', __('incoming_pdf.girocode.reread.still_missing'));
        }
        $incoming->forceFill(['girocode' => ['status' => GiroCodeReader::PENDING]])->saveQuietly();
        AnalyzeIncomingInvoicePagesJob::dispatch((int) $incoming->id, (int) $incoming->organization_id);

        return back()->with('success', __('incoming_pdf.girocode.reread.queued'));
    }

    public function decide(Request $request, \App\Models\Invoicing\IncomingEInvoice $incoming): RedirectResponse {
        $this->authorizeBilling();

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected,question,payment_released'],
            'note' => ['nullable', 'string', 'max:500', 'required_if:decision,rejected'],
        ]);

        $target = IncomingEInvoiceStatus::from((string) $data['decision']);
        try {
            $this->eInvoices->decide($incoming, $target, $this->authUser(), $data['note'] ?? null);
        } catch (IncomingInvoiceDecisionException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Durcharbeiten (MVP-1806): verlässt der Eingang die Schlange, folgt der nächste.
        $queue = IncomingInvoiceQueue::from($request->input('queue'));
        $next = $this->queue->continueUrl($queue, $this->authUser(), $incoming);
        $redirect = match (true) {
            $next !== null => redirect()->to($next),
            $queue !== null => redirect()->toList('finance.incoming-invoices.index'),
            default => redirect()->route('finance.incoming-invoices.show', $incoming->document),
        };
        $redirect = $redirect->with('success', __('Entscheidung gespeichert.'));

        // Feature 117: Bei der Zahlungsfreigabe warnen, wenn dem Lieferanten
        // Pflichtnachweise fehlen. Sperren wäre hier zu spät — die Leistung
        // ist erbracht —, aber schweigen wäre falsch: Genau die Altfälle,
        // deren Bestellung vor der Sperre entstand, laufen hier durch.
        $warning = $target === IncomingEInvoiceStatus::PaymentReleased
            ? $this->credentialWarning($incoming)
            : null;

        return $warning === null ? $redirect : $redirect->with('warning', $warning);
    }

    /**
     * Fachliche Freigabe für die Auswahl (Sammelaktion, MVP-1249): nur Eingänge
     * mit zulässigem Übergang und ohne Hindernis am Übergabe-Tor; der Rest
     * bleibt mit Grund stehen — eine Freigabe lässt sich nicht zurücknehmen.
     */
    public function bulkApprove(Request $request, IncomingInvoiceTransferGate $gate): RedirectResponse {
        $this->authorizeBilling();
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['string', 'max:64'],
        ]);
        $ids = Sqid::decodeMany(IncomingEInvoice::class, $data['ids']);
        $actor = $this->authUser();
        $done = 0;
        /** @var array<string, int> $skipped */
        $skipped = [];
        foreach (IncomingEInvoice::query()->whereKey($ids)->get() as $incoming) {
            $reason = $incoming->status->canTransitionTo(IncomingEInvoiceStatus::Approved)
                ? ($gate->blockers($incoming)[0] ?? null)
                : (string) __('Status :status erlaubt keine fachliche Freigabe.', ['status' => $incoming->status->label()]);
            if ($reason !== null) {
                $skipped[$reason] = ($skipped[$reason] ?? 0) + 1;

                continue;
            }
            $this->eInvoices->decide($incoming, IncomingEInvoiceStatus::Approved, $actor);
            $done++;
        }
        $message = (string) __(':done Eingänge fachlich freigegeben, :skipped übersprungen.', ['done' => $done, 'skipped' => array_sum($skipped)]);
        if ($skipped !== []) {
            arsort($skipped);
            $message .= ' ' . __('Gründe: :reasons', ['reasons' => implode(' ', array_map(static fn (string $reason, int $count): string => $count . ' × ' . $reason, array_keys($skipped), $skipped))]);
        }

        return redirect()->toList('finance.incoming-invoices.index')->with($skipped !== [] ? 'warning' : 'success', $message);
    }

    public function show(Request $request, Document $document, IncomingInvoiceCoverage $coverage): View {
        Gate::authorize('view', $document);
        abort_unless($document->document_type === DocumentType::Invoice, 404);
        $incoming = \App\Models\Invoicing\IncomingEInvoice::query()->where('document_id', $document->id)->first();
        // Aufgeteilte Sammel-PDF (Feature 208): die Seite zeigt das Original mit seinen Teilen, nicht den Sammel-Eingang zur Bearbeitung.
        $splitContainer = $incoming?->isSplitBundle() ? $incoming : null;
        if ($splitContainer !== null) {
            $incoming = null;
        }
        // Neue Dokumentfassung (MVP-2079): die Pflichtangaben laufen für sie neu.
        if ($incoming !== null) {
            app(IncomingInvoiceRequirements::class)->refreshIfStale($incoming);
        }

        $version = $document->currentVersion;
        $parsed = null;
        $previewMime = null;
        if ($version !== null && Storage::disk('local')->exists((string) $version->path)) {
            $contents = (string) Storage::disk('local')->get((string) $version->path);
            $parsed = $this->eInvoices->parse($contents, (string) $version->mime, Storage::disk('local')->path((string) $version->path));
            $previewMime = IncomingEInvoiceService::previewMime($contents);
        }

        $organization = $incoming?->organization;
        $targets = $organization !== null ? $this->transfers->targets($organization) : [];
        $user = $this->authUser();
        $queue = IncomingInvoiceQueue::from($request->query('queue'));
        $inQueue = $queue !== null && $incoming !== null && $this->queue->contains($queue, $user, $incoming);

        return view('finance.incoming-invoices.show', [
            'incoming' => $incoming,
            // Durcharbeiten (MVP-1806): Stand und Nachbarn in der Schlange des Reiters.
            'queue' => $inQueue ? $queue : null,
            'queueNav' => $inQueue ? [
                ...$this->queue->position($queue, $user, $incoming),
                'previous' => $this->queue->previous($queue, $user, $incoming)?->document,
                'next' => $this->queue->next($queue, $user, $incoming)?->document,
            ] : null,
            'splitContainer' => $splitContainer,
            'transferTargets' => $targets,
            'transferJournals' => $incoming !== null && $targets !== [] ? $incoming->transfers()->get()->keyBy('target') : collect(),
            'transferBlockers' => $incoming !== null && $targets !== [] ? app(IncomingInvoiceTransferGate::class)->blockers($incoming) : [],
            'document' => $document->load('currentVersion'),
            'parsed' => $parsed,
            // Inhaltstyp der Vorschau-Route; eine XML-Rechnung kommt als Sichtdarstellung.
            'previewMime' => $previewMime ?? ($parsed !== null ? 'text/html' : null),
            'summary' => $parsed !== null ? $this->eInvoices->summary($parsed) : null,
            'kindHintLabel' => $incoming === null ? null : app(\App\Services\Invoicing\EInvoice\IncomingInvoiceKindHints::class)->label($incoming->kindHint()),
            'canTemplate' => $incoming !== null && $incoming->recognition !== IncomingInvoiceRecognition::Structured && str_contains(mb_strtolower((string) $version?->mime), 'pdf') && (auth()->user()?->canManageBilling() ?? false),
            'reminderTargets' => $incoming?->reminderTargets() ?? new \Illuminate\Database\Eloquent\Collection(),
            // Zahlungen aus dem Bankabgleich (MVP-2016); den Link zum Auszug sieht nur, wer ihn öffnen darf.
            'payments' => $incoming === null ? collect() : PaymentAllocation::query()
                ->where('allocatable_type', $incoming->getMorphClass())->where('allocatable_id', $incoming->id)
                ->with('transaction.statement')->orderBy('id')->get(),
            'openAmount' => $incoming === null ? null : $coverage->open($incoming),
            'fixedAsset' => $incoming === null ? null : FixedAsset::query()
                ->where('source_type', $incoming->getMorphClass())->where('source_id', $incoming->id)->first(),
        ]);
    }

    /**
     * Warnung zu fehlenden Pflichtnachweisen des Lieferanten (Feature 117).
     * Der Lieferant wird über den Verkäufernamen des Belegs gefunden; ohne
     * Treffer gibt es nichts zu warnen — eine erfundene Zuordnung wäre
     * schlimmer als keine.
     */
    private function credentialWarning(\App\Models\Invoicing\IncomingEInvoice $incoming): ?string {
        $name = trim((string) ($incoming->seller_name ?? ''));
        // Feste Zuordnung (MVP-1108) zuerst, der Name nur für Altbestand.
        $supplier = $incoming->supplier ?? ($name === '' ? null : \App\Models\Supplier\Supplier::query()
            ->where('organization_id', $incoming->organization_id)
            ->where('name', $name)
            ->first());
        if (! $supplier instanceof \App\Models\Supplier\Supplier) {
            return null;
        }

        $missing = app(\App\Services\Supplier\SupplierCredentialService::class)->missingReasons($supplier);

        return $missing === [] ? null : (string) __('procurement.credentials.release_warning', [
            'supplier' => $supplier->name,
            'list' => implode(', ', $missing),
        ]);
    }
}
