<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountDiagnosticsController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Http\Controllers\Concerns\{ResolvesCurrentOrganization, ResolvesGlobalDateRange};
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailAccountEvent};
use App\Services\MailClient\Diagnostics\MailAccountDiagnostics;
use App\Support\Query\DateRange;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Diagnose der Postfächer (Feature 209, MVP-2045): Betriebsstand ohne Inhalt
 * und ohne Geheimnisse. Eine Übersicht aller Konten der Organisation gibt es
 * mit `mailclient.diagnostics.view`; die Seite eines Kontos sehen zusätzlich
 * seine Verwalter. Wer am Konto nicht Mitglied ist und das Recht nicht hat,
 * bekommt 404.
 */
class MailAccountDiagnosticsController extends Controller {
    use ResolvesCurrentOrganization;
    use ResolvesGlobalDateRange;

    /** Journalzeilen je Seite; ältere Einträge über einen kürzeren Zeitraum. */
    private const int JOURNAL_LIMIT = 200;

    public function __construct(private readonly MailAccountDiagnostics $diagnostics) {}

    public function index(): View {
        Gate::authorize('viewDiagnostics', MailAccount::class);

        $accounts = MailAccount::query()
            ->where('organization_id', $this->currentOrganizationId())
            ->with('owner:id,name')
            ->orderBy('kind')->orderBy('name')->orderBy('id')
            ->paginate(50)->withQueryString();

        return view('mailclient.accounts.diagnostics_index', [
            'accounts' => $accounts,
            'rows' => $this->diagnostics->overview($accounts->getCollection()),
        ]);
    }

    public function show(MailAccount $account): View {
        $this->assertSameOrganization($account);
        if (! Gate::allows('viewDiagnostics', MailAccount::class)) {
            Gate::authorize('update', $account);
        }

        [$from, $to] = $this->globalDateRangeBounds();
        $journal = MailAccountEvent::query()->where('mail_account_id', $account->getKey());
        DateRange::whereTimestampBetween($journal, 'occurred_at', $from, $to);
        $entries = $journal->with('actor')
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->limit(self::JOURNAL_LIMIT)
            ->get()
            // Nur übersetzte Codes und Ursachen; die übrige Nutzlast bleibt verborgen.
            ->each(static fn (MailAccountEvent $entry) => $entry->setAttribute('note', MailAccountDiagnostics::journalNote($entry)));

        return view('mailclient.accounts.diagnostics', [
            'diagnosis' => $this->diagnostics->diagnose($account),
            'journal' => $entries,
            'overview' => Gate::allows('viewDiagnostics', MailAccount::class),
        ]);
    }
}
