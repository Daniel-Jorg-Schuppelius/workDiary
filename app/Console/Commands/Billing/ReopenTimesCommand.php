<?php
/*
 * Created on   : Sun Aug 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReopenTimesCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Console\Commands\Billing;

use App\Console\Concerns\IteratesOrganizations;
use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Customer\Customer;
use App\Models\Platform\Organization;
use App\Models\Time\TimeEntry;
use App\Support\{MorphMap, Sqid};
use App\Support\Tz;
use CommonToolkit\Helper\Data\DateHelper;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Gegenstück zum Altbestand-Abschluss („Als abgerechnet markieren", MVP-472):
 * öffnet versehentlich geschlossene Zeiten wieder, damit sie erneut in
 * „Offene Zeiten" und in der Fakturierung auftauchen.
 *
 * Bewusst eng geführt — der `exported`-Flag ist der Verbraucht-Nachweis aller
 * Abrechnungspfade. Nie angefasst werden Zeiten, die
 *  - an einer nicht stornierten Rechnung hängen (Pivot
 *    `invoice_item_time_entries` oder die Einzel-FK `invoice_items.time_entry_id`;
 *    ein Storno gibt seine Zeiten seit MVP-1521 selbst frei, ältere Stornos
 *    holt dieser Befehl zurück),
 *  - in einer bestätigten/übergebenen Faktura-Übergabe stecken,
 *  - zu einem saldo-geführten Kunden gehören (dort setzt der Monatsabschluss
 *    `exported`; ein Rückholen würde den Saldo verfälschen).
 *
 * Ohne --apply nur Dry-Run. Der Lauf wird als `time_entries.reopened`
 * auditiert (Anzahl + Filter, keine Einzelwerte) — die ursprüngliche
 * Massenaktion hinterlässt keine Spur, die Korrektur schon.
 */
class ReopenTimesCommand extends Command {
    use IteratesOrganizations;

    protected $signature = 'billing:reopen-times '
        . self::ORGANIZATION_OPTION
        . ' {--from= : Leistungsdatum ab (YYYY-MM-DD oder TT.MM.JJJJ), Pflicht}'
        . ' {--to= : Leistungsdatum bis (YYYY-MM-DD oder TT.MM.JJJJ)}'
        . ' {--customer= : Kundennummer, Sqid oder ID eines einzelnen Kunden}'
        . ' {--apply : Änderungen schreiben (sonst Dry-Run)}';

    protected $description = 'Öffnet fälschlich als abgerechnet markierte Zeiten ab einem Leistungsdatum wieder. Zeiten nicht stornierter Rechnungen, bestätigter Übergaben und saldo-geführter Kunden bleiben unangetastet. Ohne --apply nur Dry-Run.';

    public function handle(): int {
        $fromRaw = trim((string) $this->option('from'));
        if ($fromRaw === '') {
            $this->error('--from ist Pflicht (Leistungsdatum ab, z. B. --from=2026-04-01).');

            return self::FAILURE;
        }

        // Strikt parsen (ISO oder deutsches Format): ein unlesbares Datum
        // ginge sonst als roher String in den Vergleich und schaltete den
        // Filter faktisch ab ('2019-04-29' >= '01.04.2027' ist als
        // Stringvergleich wahr — die Massenaktion träfe ALLE Zeiten).
        $from = DateHelper::parseFlexible($fromRaw)?->format('Y-m-d');
        if ($from === null) {
            $this->error(sprintf('--from=%s ist kein lesbares Datum (YYYY-MM-DD oder TT.MM.JJJJ).', $fromRaw));

            return self::FAILURE;
        }

        $toRaw = trim((string) $this->option('to'));
        $to = null;
        if ($toRaw !== '') {
            $to = DateHelper::parseFlexible($toRaw)?->format('Y-m-d');
            if ($to === null) {
                $this->error(sprintf('--to=%s ist kein lesbares Datum (YYYY-MM-DD oder TT.MM.JJJJ).', $toRaw));

                return self::FAILURE;
            }
        }

        if ($from > Tz::today()->toDateString()) {
            $this->warn(sprintf('Hinweis: --from=%s liegt in der Zukunft — es wird nichts zu öffnen geben.', $from));
        }

        $apply = (bool) $this->option('apply');

        $failures = $this->forEachOrganization(function (Organization $org) use ($from, $to, $apply): void {
            $customerId = $this->customerId();
            if ($this->option('customer') !== null && $this->option('customer') !== '' && $customerId === null) {
                $this->warn(sprintf('Organisation #%d (%s): Kunde nicht gefunden — übersprungen.', $org->id, $org->name));

                return;
            }

            $query = $this->query($from, $to, $customerId);
            $total = (clone $query)->count();

            if ($total === 0) {
                $this->line(sprintf('Organisation #%d (%s): nichts zu öffnen.', $org->id, $org->name));

                return;
            }

            // Übersicht je Kunde, damit vor dem Schreiben sichtbar ist, wen es trifft.
            foreach ($this->byCustomer($from, $to, $customerId) as $row) {
                $this->line(sprintf(
                    '  %s: %d Einträge (%s – %s)',
                    $row['customer_name'],
                    $row['entries'],
                    $row['first_date'],
                    $row['last_date'],
                ));
            }

            if ($apply) {
                // Mass-Update ohne Model-Events — symmetrisch zum Abschluss und
                // ohne Rückschreibung an Toggl & Co. auszulösen.
                (clone $query)->update(['exported' => false]);

                // Auditiert an der Organisation (auditable ist nicht nullable);
                // die Einzelwerte stehen bewusst nicht drin — nur Umfang und Filter.
                $org->audit('time_entries.reopened', [
                    'count' => $total,
                    'from' => $from,
                    'to' => $to,
                    'customer_id' => $customerId,
                ]);
            }

            $this->info(sprintf(
                'Organisation #%d (%s): %d Einträge %s.',
                $org->id,
                $org->name,
                $total,
                $apply ? 'wieder geöffnet' : 'würden geöffnet (Dry-Run, --apply zum Schreiben)',
            ));
        });

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return Builder<TimeEntry> */
    private function query(string $from, ?string $to, ?int $customerId): Builder {
        return TimeEntry::query()
            ->where('exported', true)
            ->whereDate('date', '>=', $from)
            ->when($to !== null, fn(Builder $q) => $q->whereDate('date', '<=', $to))
            ->when($customerId !== null, fn(Builder $q) => $q->whereHas('project', fn(Builder $p) => $p->where('customer_id', $customerId)))
            // Saldo-geführte Kunden: dort ist `exported` das Ergebnis des
            // Monatsabschlusses, kein Abrechnungs-Versehen.
            ->withoutLedgerManagedCustomers()
            // An einer nicht stornierten Rechnung hängende Zeiten bleiben verbraucht.
            ->whereNotExists(fn($sub) => $sub->selectRaw('1')
                ->from('invoice_item_time_entries')
                ->join('invoice_items', 'invoice_items.id', '=', 'invoice_item_time_entries.invoice_item_id')
                ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                ->whereColumn('invoice_item_time_entries.time_entry_id', 'time_entries.id')
                ->where('invoices.status', '!=', InvoiceStatus::Cancelled->value))
            ->whereNotExists(fn($sub) => $sub->selectRaw('1')
                ->from('invoice_items')
                ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                ->whereColumn('invoice_items.time_entry_id', 'time_entries.id')
                ->where('invoices.status', '!=', InvoiceStatus::Cancelled->value))
            // Ebenso Zeiten, die in einer bestätigten/übergebenen Übergabe stecken.
            ->whereNotExists(fn($sub) => $sub->selectRaw('1')
                ->from('billing_transfer_items')
                ->join('billing_transfers', 'billing_transfers.id', '=', 'billing_transfer_items.billing_transfer_id')
                ->whereColumn('billing_transfer_items.source_id', 'time_entries.id')
                ->where('billing_transfer_items.source_type', MorphMap::alias(TimeEntry::class))
                ->whereIn('billing_transfers.status', ['confirmed', 'transferred']));
    }

    /**
     * Betroffene Einträge je Kunde — Grundlage der Dry-Run-Ausgabe.
     *
     * @return array<int, array{customer_name: string, entries: int, first_date: string, last_date: string}>
     */
    private function byCustomer(string $from, ?string $to, ?int $customerId): array {
        $rows = $this->query($from, $to, $customerId)
            ->leftJoin('projects', 'projects.id', '=', 'time_entries.project_id')
            ->leftJoin('customers', 'customers.id', '=', 'projects.customer_id')
            ->reorder()
            ->groupBy('customers.id', 'customers.name')
            ->selectRaw('COALESCE(customers.name, ?) as customer_name, COUNT(*) as entries, MIN(time_entries.date) as first_date, MAX(time_entries.date) as last_date', [(string) __('finance.field.source_deleted')])
            ->orderByDesc('entries')
            ->get();

        return $rows->map(static fn(TimeEntry $row): array => [
            'customer_name' => (string) $row->getAttribute('customer_name'),
            'entries' => (int) $row->getAttribute('entries'),
            'first_date' => (string) $row->getAttribute('first_date'),
            'last_date' => (string) $row->getAttribute('last_date'),
        ])->values()->all();
    }

    /**
     * Kunden-Option als Kundennummer, Sqid oder interne ID; null = alle Kunden
     * der Organisation. Die Kundennummer gewinnt bewusst vor der numerischen
     * ID: sie ist der im UI sichtbare Wert — eine rein numerische Kundennummer
     * darf nicht als interne ID eines anderen Kunden fehlinterpretiert werden.
     */
    private function customerId(): ?int {
        $value = trim((string) ($this->option('customer') ?? ''));
        if ($value === '') {
            return null;
        }

        $byNumber = Customer::query()->where('number', $value)->value('id');
        if ($byNumber !== null) {
            return (int) $byNumber;
        }

        $id = Sqid::decodeOrNumeric(Customer::class, $value);

        return $id !== null && Customer::query()->whereKey($id)->exists() ? $id : null;
    }
}
