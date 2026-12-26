<?php
/*
 * Created on   : Sun Jul 05 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAdminController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Admin;

use App\Enums\Integration\IntegrationInboxStatus;
use App\Enums\Invoicing\InvoiceInquiryMatchKind;
use App\Http\Controllers\Concerns\AuthorizesOrganizationManagement;
use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Mail\EmailConnection;
use App\Models\Platform\{Organization, User};
use App\Plugins\Support\PluginTenantGate;
use App\Services\Communication\Mail\MailToCommunicationNote;
use App\Services\Document\Mail\MailAttachmentsToDms;
use App\Services\Integration\InboxActionService;
use App\Services\Invoicing\Inquiries\{InvoiceInquiryMatcher, InvoiceInquiryService};
use App\Services\Invoicing\Mail\MailToIncomingInvoice;
use App\Services\Licensing\ModuleStatusResolver;
use App\Services\Mail\Contracts\MailboxTransport;
use App\Services\Mail\{MailIntakeService, MailboxCursor, MailboxGateway, MailboxTransports, ParsedMessage};
use App\Services\Mail\Security\{MailHostGuard, MailHostRejectedException, MailServer};
use App\Services\Mail\Trust\OrganizationMailDomains;
use App\Services\ServiceTicket\Mail\MailToServiceTicket;
use App\Support\{ErrorText, SqidEncoder, Tz};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{Artisan, DB};
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Admin-Verwaltung der E-Mail-Eingangspostfächer (Feature 056, MVP-117):
 * IMAP-Postfächer je Organisation anlegen/bearbeiten/deaktivieren, manuell
 * abrufen und einen zugeordneten Mail-Inbox-Eintrag als Kommunikationsnotiz
 * auflösen. Das Passwort erscheint nie in Views/Audit ({@see EmailConnection::$hidden});
 * ein leeres Passwortfeld lässt das bestehende Passwort unangetastet. Den
 * IMAP-Server prüft der {@see MailHostGuard} beim Speichern ohne DNS und vor
 * jeder Verbindung (auch der Ordnerliste im Dialog) mit DNS im Gateway.
 */
class MailAdminController extends Controller {
    use AuthorizesOrganizationManagement;

    public function index(): View {
        $admin = $this->admin();
        $organization = $this->organization($admin);

        $transports = app(MailboxTransports::class)->all();

        return view('admin.mail.index', [
            'transports' => $transports,
            'switchedOff' => PluginTenantGate::switchedOffAmong(collect($transports)->map(static fn (MailboxTransport $transport): string => $transport->pluginId()), (int) $organization->id),
            'connections' => EmailConnection::query()
                ->where('organization_id', $organization->id)
                ->orderBy('name')
                ->get(),
            'openCount' => IntegrationInboxItem::query()
                ->where('organization_id', $organization->id)
                ->where('plugin_id', MailIntakeService::PLUGIN_ID)
                ->where('status', IntegrationInboxStatus::Open)
                ->count(),
        ]);
    }

    /** Dialog: neues Postfach; der Transport steht fest, damit nur seine Felder erscheinen. */
    public function create(Request $request): View {
        $admin = $this->admin();
        $organization = $this->organization($admin);

        $transport = (string) $request->query('transport', EmailConnection::TRANSPORT_IMAP);
        abort_unless(in_array($transport, $this->transportKeys(), true), 404);

        $connection = new EmailConnection([
            'transport' => $transport,
            'folder' => 'INBOX',
            'active' => true,
            'fetch_since' => Tz::today(),
        ]);
        $connection->organization_id = $organization->id;

        return $this->formDialog($organization, $connection);
    }

    /** Ordner zur eingetragenen Postfachadresse, bevor sie gespeichert ist (IMAP braucht dafür Zugangsdaten). */
    public function folders(Request $request): JsonResponse {
        $admin = $this->admin();
        $organization = $this->organization($admin);

        $data = $request->validate([
            'transport' => ['required', Rule::in(array_diff($this->transportKeys(), [EmailConnection::TRANSPORT_IMAP]))],
            'mailbox_address' => ['nullable', 'email', 'max:190'],
        ]);

        $connection = new EmailConnection([
            'transport' => (string) $data['transport'],
            'mailbox_address' => filled($data['mailbox_address'] ?? null) ? mb_strtolower(trim((string) $data['mailbox_address'])) : null,
        ]);
        $connection->organization_id = $organization->id;

        $unavailable = app(MailboxTransports::class)->get((string) $data['transport'])?->unavailableReason($organization);
        [$folders, $error] = $unavailable === null ? $this->folderList($connection) : [[], $unavailable];

        return response()->json([
            'folders' => $folders,
            'message' => $error === null
                ? __('mail.field.folder_hint_select')
                : __('mail.field.folder_hint_unavailable', ['error' => Str::limit($error, 160)]),
        ]);
    }

    public function edit(EmailConnection $connection): View {
        $admin = $this->admin();

        return $this->formDialog($this->organization($admin), $this->owned($admin, $connection));
    }

    public function store(Request $request): RedirectResponse {
        $admin = $this->admin();

        return $this->save($request, $admin, new EmailConnection());
    }

    public function update(Request $request, EmailConnection $connection): RedirectResponse {
        $admin = $this->admin();

        return $this->save($request, $admin, $this->owned($admin, $connection));
    }

    /** Dialog: ältere Mails ab einem Datum nachholen (MVP-1143). */
    public function backfillForm(EmailConnection $connection): View {
        $admin = $this->admin();

        return view('admin.mail._backfill_dialog', ['connection' => $this->owned($admin, $connection)]);
    }

    /**
     * Nachholen = Startpunkt zurückstellen und den Stand verwerfen (E3); die
     * nächsten Läufe arbeiten ab dem Datum, nur im Ordner dieses Eintrags.
     */
    public function backfill(Request $request, EmailConnection $connection): RedirectResponse {
        $admin = $this->admin();
        $connection = $this->owned($admin, $connection);

        $data = $request->validate([
            'fetch_since' => ['required', 'date', 'before_or_equal:' . Tz::today()->toDateString()],
        ]);

        $connection->forceFill([
            'fetch_since' => Carbon::parse((string) $data['fetch_since'])->startOfDay(),
            'sync_cursor' => MailboxCursor::stored($connection, MailboxCursor::start($connection, true)),
        ])->save();
        $connection->audit('mail.backfill_started', ['by_user_id' => (int) $admin->id, 'fetch_since' => $connection->fetch_since?->toDateString()]);

        return redirect()->toList('admin.mail.index')->with('success', __('mail.flash.backfill_started'));
    }

    public function activate(EmailConnection $connection): RedirectResponse {
        $admin = $this->admin();
        $connection = $this->owned($admin, $connection);

        $connection->forceFill(['active' => true])->save();
        $connection->audit('mail.connection_activated', ['by_user_id' => (int) $admin->id]);

        return redirect()->toList('admin.mail.index')->with('success', __('mail.flash.activated'));
    }

    /** Deaktiviert ein Postfach (kein Abruf mehr). */
    public function disconnect(Request $request): RedirectResponse {
        $admin = $this->admin();
        $organization = $this->organization($admin);

        $connection = $this->resolveConnection($organization, (string) $request->input('connection', ''));
        $connection->forceFill(['active' => false])->save();
        $connection->audit('mail.disconnected', ['by_user_id' => (int) $admin->id]);

        return redirect()->toList('admin.mail.index')->with('success', __('mail.flash.disconnected'));
    }

    /** Manueller Abruf aller Postfächer der Organisation. */
    public function poll(): RedirectResponse {
        $admin = $this->admin();
        $organization = $this->organization($admin);

        // Queue statt Request (Vollscan 2026-08-23, J17): ein Voll-Sync im Web-
        // Request lief in den PHP-Timeout; der Worker hat Retry und Laufzeitbudget.
        Artisan::queue('mail:poll', ['--organization' => (string) $organization->id]);

        $off = EmailConnection::query()->where('organization_id', $organization->id)->where('active', true)->orderBy('id')->get()
            ->map(static fn (EmailConnection $connection): ?MailboxTransport => $connection->usesImap() ? null : app(MailboxTransports::class)->get((string) $connection->transport))
            ->filter(static fn (?MailboxTransport $transport): bool => $transport !== null && PluginTenantGate::switchedOff($transport->pluginId(), (int) $organization->id))
            ->map(static fn (?MailboxTransport $transport): string => (string) __('mail.error.transport_switched_off', ['transport' => $transport?->label() ?? '']))
            ->unique();

        return $off->isEmpty()
            ? back()->with('success', __('mail.flash.polled'))
            : back()->with('warning', $off->implode(' '));
    }

    /** Löst einen zugeordneten Mail-Inbox-Eintrag als Kommunikationsnotiz auf. */
    public function book(Request $request, MailToCommunicationNote $resolver): RedirectResponse {
        $admin = $this->admin();
        $organization = $this->organization($admin);

        $data = $request->validate([
            'item' => ['required', 'string'],
            'customer' => ['nullable', 'string'],
        ]);

        $item = $this->resolveInboxItem($organization, (string) $data['item']);
        $customer = $this->resolveCustomer($organization, $data['customer'] ?? null, $item);
        if (! $customer instanceof Customer) {
            return back()->with('error', __('mail.flash.customer_required'));
        }

        try {
            $resolver->bookAsCommunicationNote($item, $customer, $admin);
        } catch (Throwable) {
            return back()->with('error', __('mail.flash.book_failed'));
        }

        return back()->with('success', __('mail.flash.booked'));
    }

    /**
     * „Als Service-Ticket buchen" (MVP-343): erzeugt aus einem zugeordneten
     * Mail-Inbox-Eintrag ein Ticket (Feature 065, Source E-Mail) und schließt
     * den Fall. Kunde optional — leer nutzt den erkannten Absender-Kandidaten.
     */
    public function bookTicket(Request $request, MailToServiceTicket $resolver): RedirectResponse {
        $admin = $this->admin();
        $organization = $this->organization($admin);

        $data = $request->validate([
            'item' => ['required', 'string'],
            'customer' => ['nullable', 'string'],
        ]);

        $item = $this->resolveInboxItem($organization, (string) $data['item']);

        // Idempotenz: ein bereits aufgelöster Fall erzeugt kein zweites Ticket.
        if (! $item->isOpen()) {
            return back()->with('error', __('mail.flash.already_resolved'));
        }

        $customer = $this->resolveCustomer($organization, $data['customer'] ?? null, $item);

        try {
            $resolver->bookAsServiceTicket($item, $customer, $admin);
        } catch (\App\Exceptions\ExternallyLedQueueException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable) {
            return back()->with('error', __('mail.flash.ticket_failed'));
        }

        return back()->with('success', __('mail.flash.ticket_booked'));
    }

    /**
     * „Anhänge ins DMS übernehmen" (MVP-343): übernimmt die beim Intake
     * persistierten Anhänge als Dokumente (idempotent je Message-ID+Index),
     * verortet am erkannten bzw. gewählten Kunden.
     */
    /**
     * Mail als Nachfrage zur Rechnung oder zum Beleg erfassen (Feature 166,
     * MVP-1201): die Nummer wird wie beim automatischen Eingang gegen lokale
     * Rechnungen und den Belegspiegel aufgelöst; die Absenderprüfung entfällt,
     * weil eine Person entscheidet. Korrespondenz wird Notiz beim Kunden.
     */
    public function bookInquiry(Request $request, InvoiceInquiryMatcher $matcher, InvoiceInquiryService $inquiries, MailToCommunicationNote $notes, InboxActionService $actions): RedirectResponse {
        $admin = $this->admin();
        $organization = $this->organization($admin);

        $data = $request->validate([
            'item' => ['required', 'string'],
            'invoice_number' => ['required', 'string', 'max:64'],
        ]);

        $item = $this->resolveInboxItem($organization, (string) $data['item']);
        if (! $item->isOpen()) {
            return back()->with('error', __('mail.flash.already_resolved'));
        }

        $number = trim((string) $data['invoice_number']);
        $targets = $matcher->byNumbers($organization, [$number, mb_strtoupper($number)]);
        if ($targets === []) {
            return back()->with('error', __('mail.flash.inquiry_not_found', ['number' => $number]));
        }
        if (count($targets) > 1) {
            return back()->with('error', __('mail.flash.inquiry_ambiguous', ['number' => $number]));
        }
        $target = $targets[0];

        $message = $this->messageFromItem($item);
        if ($inquiries->exists((int) $organization->id, $message->messageId)) {
            return back()->with('error', __('mail.flash.inquiry_duplicate'));
        }
        $customer = $target->customerId !== null
            ? Customer::query()->whereKey($target->customerId)->where('organization_id', $organization->id)->first()
            : null;

        try {
            DB::transaction(function () use ($item, $target, $message, $customer, $admin, $notes, $inquiries, $actions, $organization): void {
                // Mit Kunde: Notiz samt Anhängen schließt den Inbox-Eintrag; ohne Kunde schließt ihn die Nachfrage.
                $note = $customer instanceof Customer ? $notes->bookAsCommunicationNote($item, $customer, $admin) : null;
                $inquiry = $inquiries->record($organization, $target, $message, InvoiceInquiryMatchKind::Manual, $admin, $note);
                if ($inquiry === null) {
                    throw new \RuntimeException('Nachfrage bereits erfasst.');
                }
                if ($note === null) {
                    $actions->assignTo($item, $inquiry);
                }
            });
        } catch (Throwable) {
            return back()->with('error', __('mail.flash.inquiry_failed'));
        }

        return back()->with('success', __('mail.flash.inquiry_booked', ['number' => $target->number]));
    }

    /** Mail als Kommunikationsnotiz am Auftrag (Feature 166, MVP-1201). */
    public function bookOrder(Request $request, MailToCommunicationNote $resolver): RedirectResponse {
        $admin = $this->admin();
        $organization = $this->organization($admin);

        $data = $request->validate([
            'item' => ['required', 'string'],
            'diary_entry' => ['required', 'string'],
        ]);

        $item = $this->resolveInboxItem($organization, (string) $data['item']);
        if (! $item->isOpen()) {
            return back()->with('error', __('mail.flash.already_resolved'));
        }

        $decoded = app(SqidEncoder::class)->decode(DiaryEntry::class, (string) $data['diary_entry']);
        $entry = $decoded !== null
            ? DiaryEntry::query()->withoutGlobalScopes()->whereKey($decoded)->where('organization_id', $organization->id)->first()
            : null;
        if (! $entry instanceof DiaryEntry) {
            return back()->with('error', __('mail.flash.order_required'));
        }

        try {
            $resolver->bookAsCommunicationNote($item, $entry, $admin);
        } catch (Throwable) {
            return back()->with('error', __('mail.flash.order_failed'));
        }

        return back()->with('success', __('mail.flash.order_booked'));
    }

    public function importDms(Request $request, MailAttachmentsToDms $resolver): RedirectResponse {
        $admin = $this->admin();
        $organization = $this->organization($admin);

        $data = $request->validate([
            'item' => ['required', 'string'],
            'customer' => ['nullable', 'string'],
        ]);

        $item = $this->resolveInboxItem($organization, (string) $data['item']);
        $customer = $this->resolveCustomer($organization, $data['customer'] ?? null, $item);

        try {
            $documents = $resolver->importAttachmentsToDms($item, $admin, $customer);
        } catch (Throwable) {
            return back()->with('error', __('mail.flash.dms_failed'));
        }

        if ($documents === []) {
            return back()->with('error', __('mail.dms.none'));
        }

        return back()->with('success', __('mail.dms.imported', ['count' => count($documents)]));
    }

    /**
     * „Als Eingangsrechnung übernehmen“ (MVP-1144): die abgelegten Anhänge
     * eines Mail-Eintrags laufen durch den Rechnungseingang, auch aus
     * Postfächern ohne Rechnungsschalter.
     */
    public function importInvoice(Request $request, MailToIncomingInvoice $resolver, ModuleStatusResolver $modules): RedirectResponse {
        $admin = $this->admin();
        $organization = $this->organization($admin);
        abort_unless($admin->canManageBilling() && $modules->isActiveFor($organization, 'module.finance'), 403);

        $data = $request->validate([
            'item' => ['required', 'string'],
        ]);
        $item = $this->resolveInboxItem($organization, (string) $data['item']);
        if (! $item->isOpen()) {
            return back()->with('error', __('mail.flash.already_resolved'));
        }

        try {
            $result = $resolver->import($item, $admin);
        } catch (Throwable) {
            return back()->with('error', __('mail.flash.invoice_failed'));
        }

        return match (true) {
            $result['stored'] + $result['unrecognized'] > 0 => back()->with('success', __('mail.flash.invoice_imported', ['count' => $result['stored'] + $result['unrecognized']])),
            $result['duplicates'] > 0 => back()->with('success', __('mail.flash.invoice_duplicate')),
            default => back()->with('error', __('mail.flash.invoice_none')),
        };
    }

    // --- intern -----------------------------------------------------------

    private function formDialog(Organization $organization, EmailConnection $connection): View {
        $transport = $connection->usesImap() ? null : app(MailboxTransports::class)->get((string) $connection->transport);
        $unavailable = $transport?->unavailableReason($organization);

        // Ordnerauswahl (E8): bei M365 sofort, bei IMAP erst mit gespeicherten Zugangsdaten.
        [$folders, $foldersError] = $unavailable === null && ($transport !== null || $connection->exists)
            ? $this->folderList($connection)
            : [[], null];

        return view('admin.mail._form_dialog', [
            'connection' => $connection,
            'transport' => $transport,
            'unavailable' => $unavailable,
            'folders' => $folders,
            'foldersError' => $foldersError,
            'privateNetworkOptIn' => (bool) config('plugins.allow_private_network_opt_in', true),
        ]);
    }

    /** @return array{0: list<string>, 1: ?string} Ordnerpfade und Fehlertext */
    private function folderList(EmailConnection $connection): array {
        try {
            return [app(MailboxGateway::class)->folders($connection), null];
        } catch (Throwable $e) {
            return [[], ErrorText::for($e)];
        }
    }

    /**
     * Gemeinsamer Speicherweg für Anlegen und Bearbeiten. Ein leeres
     * Passwortfeld lässt das bestehende Passwort; Ordner-, Adress- oder
     * Startpunktwechsel verwerfen den Abrufstand (MVP-1139).
     */
    private function save(Request $request, User $admin, EmailConnection $connection): RedirectResponse {
        $organization = $this->organization($admin);
        $transport = $connection->exists
            ? (string) ($connection->transport ?: EmailConnection::TRANSPORT_IMAP)
            : (string) $request->input('transport', EmailConnection::TRANSPORT_IMAP);
        $imap = $transport === EmailConnection::TRANSPORT_IMAP;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'transport' => ['nullable', Rule::in($this->transportKeys())],
            'host' => [Rule::requiredIf($imap), 'nullable', 'string', 'max:190'],
            'port' => [Rule::requiredIf($imap), 'nullable', 'integer', 'min:1', 'max:65535'],
            'encryption' => [Rule::requiredIf($imap), 'nullable', Rule::in(MailServer::ENCRYPTIONS)],
            'username' => [Rule::requiredIf($imap), 'nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:255'],
            'mailbox_address' => ['nullable', 'email', 'max:190'],
            'folder' => ['required', 'string', 'max:190'],
            'processed_folder' => ['nullable', 'string', 'max:190', 'different:folder'],
            // Phase 209: B — Gesendet-Ordner (MVP-2109) und Ordner je Bearbeiter (MVP-2110).
            'sent_folder' => ['nullable', 'string', 'max:190', 'different:folder', 'different:processed_folder'],
            'filing_folder_pattern' => ['nullable', 'string', 'max:190', 'regex:/^[^\x00-\x1F\x7F*%"\\\\]*$/u'],
            'fetch_since' => ['nullable', 'date', 'before_or_equal:' . Tz::today()->toDateString()],
            'active' => ['nullable', 'boolean'],
            'einvoice_intake' => ['nullable', 'boolean'],
            'callreport_intake' => ['nullable', 'boolean'],
            // Phase 206: Echtheitsprüfung (Feature 214) — wessen Authentication-Results gelten.
            'authserv_ids' => ['nullable', 'string', 'max:500', 'regex:/^[\p{L}\p{N}.\-_:\s,;]*$/u'],
            'is_topmost_auth_trusted' => ['nullable', 'boolean'],
        ]);

        $unavailable = $imap ? null : app(MailboxTransports::class)->get($transport)?->unavailableReason($organization);
        if ($unavailable !== null) {
            return back()->with('error', $unavailable)->withInput();
        }

        $attributes = [
            'organization_id' => $organization->id,
            'name' => (string) $data['name'],
            'transport' => $transport,
            'host' => $imap ? trim((string) $data['host']) : null,
            'port' => $imap ? (int) $data['port'] : 0,
            'encryption' => $imap ? (string) $data['encryption'] : 'none',
            // Nur annehmen, wenn der Betreiber die Freigabe zulässt (sonst ist das Feld verborgen); der Bestand bleibt.
            'is_private_network_allowed' => $imap && (bool) config('plugins.allow_private_network_opt_in', true) && $request->has('is_private_network_allowed')
                ? $request->boolean('is_private_network_allowed')
                : (bool) $connection->is_private_network_allowed,
            'username' => $imap ? (string) $data['username'] : null,
            'mailbox_address' => $imap || ! filled($data['mailbox_address'] ?? null) ? null : mb_strtolower(trim((string) $data['mailbox_address'])),
            'folder' => trim((string) $data['folder'], " \t/") ?: 'INBOX',
            'processed_folder' => filled($data['processed_folder'] ?? null) ? trim((string) $data['processed_folder'], " \t/") : null,
            'sent_folder' => filled($data['sent_folder'] ?? null) ? trim((string) $data['sent_folder'], " \t/") : null,
            'filing_folder_pattern' => filled($data['filing_folder_pattern'] ?? null) ? trim((string) $data['filing_folder_pattern'], " \t/") : null,
            'fetch_since' => filled($data['fetch_since'] ?? null) ? Carbon::parse((string) $data['fetch_since'])->startOfDay() : ($connection->fetch_since ?? Tz::today()),
            'active' => (bool) ($data['active'] ?? false),
            'einvoice_intake' => (bool) ($data['einvoice_intake'] ?? false),
            'callreport_intake' => (bool) ($data['callreport_intake'] ?? false),
            'authserv_ids' => StringHelper::trimToNull(implode(', ', array_unique(preg_split('/[\s,;]+/', mb_strtolower((string) ($data['authserv_ids'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: []))),
            // Ohne Kennung nur bei Microsoft 365: ein IMAP-Server ohne eigene Prüfzeile ließe die des Absenders oben stehen.
            'is_topmost_auth_trusted' => ! $imap && (bool) ($data['is_topmost_auth_trusted'] ?? false),
            'created_by' => $connection->exists ? $connection->created_by : $admin->id,
        ];

        $password = trim((string) ($data['password'] ?? ''));
        if (! $imap) {
            $attributes['password'] = null;
        } elseif ($password !== '') {
            $attributes['password'] = $password;
        } elseif (! $connection->exists) {
            return back()->withErrors(['password' => __('mail.flash.password_required')])->withInput();
        }

        $candidate = (clone $connection)->forceFill($attributes);
        if ($imap) {
            try {
                app(MailHostGuard::class)->assertStorable(new MailServer((string) $candidate->host, (int) $candidate->port, (string) $candidate->encryption, $candidate->allowsPrivateNetwork()));
            } catch (MailHostRejectedException $e) {
                return back()->withErrors([$e->field => $e->getMessage()])->withInput();
            }
        }
        $siblings = EmailConnection::query()
            ->where('organization_id', $organization->id)
            ->when($connection->exists, fn ($query) => $query->whereKeyNot($connection->getKey()))
            ->get()
            ->filter(fn (EmailConnection $other): bool => self::sameAccess($other, $candidate));
        if ($siblings->contains(fn (EmailConnection $other): bool => self::sameFolder((string) $other->folder, (string) $candidate->folder))) {
            return back()->withErrors(['folder' => __('mail.validation.duplicate_folder')])->withInput();
        }

        $previousSince = $connection->fetch_since?->copy();
        $sentChanged = $connection->exists && (string) $connection->sent_folder !== (string) $attributes['sent_folder'];
        $restart = $connection->exists && (
            ! self::sameFolder((string) $connection->folder, (string) $attributes['folder'])
            || $connection->mailbox_address !== $attributes['mailbox_address']
            || ! $previousSince?->equalTo($attributes['fetch_since'])
        );

        $connection->forceFill($attributes)->save();
        if ($restart) {
            $backfill = $previousSince !== null && $attributes['fetch_since']->lessThan($previousSince);
            $connection->forceFill(['sync_cursor' => MailboxCursor::stored($connection, MailboxCursor::start($connection, $backfill))])->save();
        }
        // Ein neu gewählter Gesendet-Ordner beginnt am Tag der Einstellung, auch wenn er früher schon einmal gewählt war.
        if ($sentChanged) {
            $connection->forceFill(['sync_cursor' => array_diff_key((array) ($connection->sync_cursor ?? []), [MailboxCursor::SENT_SLOT => true]) ?: null])->save();
        }
        $connection->audit('mail.connection_saved', ['by_user_id' => (int) $admin->id, 'active' => $connection->active]);
        OrganizationMailDomains::forget((int) $organization->id);

        $redirect = redirect()->toList('admin.mail.index')->with('success', __('mail.flash.saved'));
        $chained = $siblings->first(fn (EmailConnection $other): bool => ($connection->processed_folder !== null && self::sameFolder((string) $connection->processed_folder, (string) $other->folder))
            || ($other->processed_folder !== null && self::sameFolder((string) $other->processed_folder, (string) $connection->folder)));

        return $chained instanceof EmailConnection
            ? $redirect->with('warning', __('mail.flash.chained_folders', ['name' => $chained->name]))
            : $redirect;
    }

    /** Gleicher Zugang (E19): IMAP-Benutzer und -Server bzw. dasselbe M365-Postfach. */
    private static function sameAccess(EmailConnection $a, EmailConnection $b): bool {
        if ($a->usesImap() !== $b->usesImap()) {
            return false;
        }
        if ($a->usesImap()) {
            return mb_strtolower(trim((string) $a->username)) === mb_strtolower(trim((string) $b->username))
                && mb_strtolower(trim((string) $a->host)) === mb_strtolower(trim((string) $b->host));
        }

        return $a->transport === $b->transport
            && mb_strtolower(trim((string) $a->mailbox_address)) === mb_strtolower(trim((string) $b->mailbox_address));
    }

    /** Ordnerpfade gleich, `INBOX` ohne Rücksicht auf die Schreibweise. */
    private static function sameFolder(string $a, string $b): bool {
        $normalize = static fn (string $path): string => preg_replace('/^inbox(?=\/|$)/i', 'INBOX', trim($path, " \t/")) ?? $path;

        return $normalize($a) === $normalize($b);
    }

    /** @return list<string> */
    private function transportKeys(): array {
        return [EmailConnection::TRANSPORT_IMAP, ...array_map(static fn (MailboxTransport $t): string => $t->key(), app(MailboxTransports::class)->all())];
    }

    private function owned(User $admin, EmailConnection $connection): EmailConnection {
        abort_unless((int) $connection->organization_id === (int) $admin->organization_id, 404);

        return $connection;
    }

    private function resolveConnection(Organization $organization, string $sqid): EmailConnection {
        $decoded = app(SqidEncoder::class)->decode(EmailConnection::class, $sqid);
        $connection = $decoded !== null
            ? EmailConnection::query()->whereKey($decoded)->where('organization_id', $organization->id)->first()
            : null;
        abort_unless($connection instanceof EmailConnection, 404);

        return $connection;
    }

    private function resolveInboxItem(Organization $organization, string $sqid): IntegrationInboxItem {
        $decoded = app(SqidEncoder::class)->decode(IntegrationInboxItem::class, $sqid);
        $item = $decoded !== null
            ? IntegrationInboxItem::query()
                ->whereKey($decoded)
                ->where('organization_id', $organization->id)
                ->where('plugin_id', MailIntakeService::PLUGIN_ID)
                ->first()
            : null;
        abort_unless($item instanceof IntegrationInboxItem, 404);

        return $item;
    }

    /** Nachricht aus dem beim Eingang gesicherten Snapshot (Nachfrage von Hand, MVP-1201). */
    private function messageFromItem(IntegrationInboxItem $item): ParsedMessage {
        $snapshot = $item->remote_snapshot ?? [];
        $from = (array) ($snapshot['from'] ?? []);

        return new ParsedMessage(
            messageId: (string) ($item->external_id ?: ($snapshot['message_id'] ?? '')),
            uid: 0,
            fromEmail: (string) ($from['email'] ?? ''),
            fromName: (string) ($from['name'] ?? ''),
            subject: (string) ($snapshot['subject'] ?? $item->display_title ?? ''),
            body: (string) ($snapshot['body'] ?? ''),
            receivedAt: isset($snapshot['received_at']) ? Carbon::parse((string) $snapshot['received_at']) : ($item->occurred_at ?? now()),
        );
    }

    private function resolveCustomer(Organization $organization, ?string $sqid, IntegrationInboxItem $item): ?Customer {
        if (filled($sqid)) {
            $decoded = app(SqidEncoder::class)->decode(Customer::class, (string) $sqid);

            return $decoded !== null
                ? Customer::query()->whereKey($decoded)->where('organization_id', $organization->id)->first()
                : null;
        }

        // Fallback: der beim Import gefundene Haupt-Kandidat (falls Kunde).
        $candidate = $item->referenceable;

        return $candidate instanceof Customer ? $candidate : null;
    }

    private function organization(User $admin): Organization {
        $org = $admin->organization;
        abort_unless($org instanceof Organization, 422, 'Kein Organisationskontext.');

        return $org;
    }
}
