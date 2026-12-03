<?php
/*
 * Created on   : Fri Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AccountingJournalTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Finance;

use App\Enums\Finance\{AccountType, AccountingEntryStatus, ProfitDetermination};
use App\Models\Accounting\{AccountingAccount, AccountingEntry, AccountingEvent};
use App\Models\Platform\{Organization, User};
use App\Services\Accounting\{AccountingProfileService, AccountingSovereigntyException, ChartOfAccountsService, FiscalYearService, JournalService};
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

/**
 * Buchungskern (Feature 125, MVP-672).
 *
 * Zwei Zusagen: Keine unausgeglichene oder periodenfremde Buchung wird
 * festgeschrieben, und eine Festbuchung ist nur über eine nachgewiesene
 * Gegenbuchung korrigierbar.
 */
class AccountingJournalTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private AccountingAccount $bank;

    private AccountingAccount $revenue;

    private CarbonImmutable $startsOn;

    protected function setUp(): void {
        parent::setUp();
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        $this->admin = User::factory()->admin()->create(['organization_id' => $this->org->id]);

        $this->startsOn = CarbonImmutable::create(2026, 1, 1);
        app(AccountingProfileService::class)->configure($this->org, [
            'profit_determination' => ProfitDetermination::DoubleEntry,
            'base_currency' => CurrencyCode::Euro,
            'fiscal_year_start_month' => 1,
            'starts_on' => $this->startsOn,
            'note' => null,
        ]);
        app(FiscalYearService::class)->create($this->org, $this->startsOn);
        app(AccountingProfileService::class)->activateLocal($this->org, $this->admin);

        $accounts = app(ChartOfAccountsService::class);
        $this->bank = $accounts->create($this->org, ['number' => '1200', 'name' => 'Bank', 'type' => AccountType::Asset, 'is_bank' => true]);
        $this->revenue = $accounts->create($this->org, ['number' => '8400', 'name' => 'Erlöse 19 %', 'type' => AccountType::Income]);
    }

    private function journal(): JournalService {
        return app(JournalService::class);
    }

    /** @param list<array<string, mixed>>|null $lines */
    private function entryData(?array $lines = null, ?CarbonImmutable $bookedOn = null, ?string $sourceKey = null): array {
        return [
            'booked_on' => $bookedOn ?? $this->startsOn->addMonth(),
            'memo' => 'Zahlungseingang Rechnung 2026-001',
            'source_key' => $sourceKey,
            'lines' => $lines ?? [
                ['accounting_account_id' => $this->bank->id, 'debit' => '119.00', 'credit' => '0.00'],
                ['accounting_account_id' => $this->revenue->id, 'debit' => '0.00', 'credit' => '119.00'],
            ],
        ];
    }

    public function test_posting_assigns_a_gapless_journal_number(): void {
        $first = $this->journal()->postDirect($this->org, $this->entryData(), $this->admin);
        $second = $this->journal()->postDirect($this->org, $this->entryData(), $this->admin);

        $this->assertSame(1, $first->journal_no);
        $this->assertSame(2, $second->journal_no);
        $this->assertSame(AccountingEntryStatus::Posted, $first->status);
        $this->assertNotNull($first->posted_at);
    }

    /** MVP-1953: Das Suchfeld des Journals findet die Journalnummer. */
    public function test_the_journal_search_finds_the_journal_number(): void {
        $this->travelTo($this->startsOn->addMonths(5));
        app(\App\Services\UI\DateRangeContext::class)->set(\App\Services\UI\DateRangeContext::PRESET_THIS_YEAR);
        $this->journal()->postDirect($this->org, ['memo' => 'Umbuchung A'] + $this->entryData(bookedOn: $this->startsOn), $this->admin);
        $second = $this->journal()->postDirect($this->org, ['memo' => 'Umbuchung B'] + $this->entryData(bookedOn: $this->startsOn), $this->admin);

        $found = fn (string $q): array => collect($this->actingAs($this->admin)->get(route('finance.accounting.journal.index', ['q' => $q]))->assertOk()->viewData('entries')->items())->pluck('id')->all();
        $this->assertSame([$second->id], $found((string) $second->journal_no));
        $this->assertSame([$second->id], $found('Umbuchung B'));
        $this->assertSame([], $found('4711'));
    }

    public function test_unbalanced_entry_cannot_be_posted(): void {
        $entry = $this->journal()->draft($this->org, $this->entryData([
            ['accounting_account_id' => $this->bank->id, 'debit' => '119.00', 'credit' => '0.00'],
            ['accounting_account_id' => $this->revenue->id, 'debit' => '0.00', 'credit' => '100.00'],
        ]), $this->admin);

        $this->expectException(ValidationException::class);
        $this->journal()->post($entry, $this->admin);
    }

    public function test_a_line_carries_either_debit_or_credit(): void {
        $entry = $this->journal()->draft($this->org, $this->entryData([
            ['accounting_account_id' => $this->bank->id, 'debit' => '119.00', 'credit' => '119.00'],
            ['accounting_account_id' => $this->revenue->id, 'debit' => '0.00', 'credit' => '119.00'],
        ]), $this->admin);

        $this->expectException(ValidationException::class);
        $this->journal()->post($entry, $this->admin);
    }

    public function test_single_line_entry_cannot_be_posted(): void {
        $entry = $this->journal()->draft($this->org, $this->entryData([
            ['accounting_account_id' => $this->bank->id, 'debit' => '119.00', 'credit' => '0.00'],
        ]), $this->admin);

        $this->expectException(ValidationException::class);
        $this->journal()->post($entry, $this->admin);
    }

    /** Ohne Periode gibt es keinen Ort für die Buchung. */
    public function test_date_outside_any_fiscal_year_is_rejected(): void {
        $this->expectException(ValidationException::class);
        $this->journal()->draft($this->org, $this->entryData(null, CarbonImmutable::create(2030, 5, 1)), $this->admin);
    }

    /** Vor dem Stichtag führt die Organisation kein lokales Hauptbuch. */
    public function test_posting_before_the_sovereignty_start_is_refused(): void {
        app(FiscalYearService::class)->create($this->org, $this->startsOn->subYear());

        $entry = $this->journal()->draft($this->org, $this->entryData(null, $this->startsOn->subMonths(2)), $this->admin);

        $this->expectException(AccountingSovereigntyException::class);
        $this->journal()->post($entry, $this->admin);
    }

    /** UI-Fuzz 2026-09-21: zusammengesetzte Buchungstexte (Skonto + Notiz) sprengten memo varchar(191). */
    public function test_overlong_memo_is_truncated_to_the_column(): void {
        $entry = $this->journal()->draft($this->org, ['memo' => str_repeat('Ä', 250)] + $this->entryData(), $this->admin);

        $this->assertSame(191, mb_strlen((string) $entry->refresh()->memo));
    }

    /** UI-Fuzz 2026-09-21: scheiterndes Festschreiben ließ einen Entwurf zurück. */
    public function test_post_direct_leaves_no_draft_when_sovereignty_refuses(): void {
        app(FiscalYearService::class)->create($this->org, $this->startsOn->subYear());

        try {
            $this->journal()->postDirect($this->org, $this->entryData(null, $this->startsOn->subMonths(2)), $this->admin);
            $this->fail('Festschreiben vor dem Stichtag hätte verweigert werden müssen.');
        } catch (AccountingSovereigntyException) {
            // erwartet
        }

        $this->assertSame(0, AccountingEntry::query()->count());
    }

    /** UI-Fuzz 2026-09-21: „Festschreiben“ im Journal-Dialog endete in HTTP 500. */
    public function test_journal_store_reports_sovereignty_refusal_instead_of_server_error(): void {
        app(FiscalYearService::class)->create($this->org, $this->startsOn->subYear());
        $payload = [
            'booked_on' => $this->startsOn->subMonths(2)->toDateString(),
            'memo' => 'Vor dem Stichtag',
            'rows' => [
                ['account' => $this->bank->number, 'debit' => '10.00'],
                ['account' => $this->revenue->number, 'credit' => '10.00'],
            ],
            'post' => '1',
        ];

        $this->actingAs($this->admin)
            ->post(route('finance.accounting.journal.store'), $payload)
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($this->admin)
            ->postJson(route('finance.accounting.journal.store'), $payload)
            ->assertStatus(409)
            ->assertJsonStructure(['message']);

        $this->assertSame(0, AccountingEntry::query()->count());
    }

    public function test_inactive_account_cannot_be_posted_on(): void {
        app(ChartOfAccountsService::class)->deactivate($this->revenue);

        $entry = $this->journal()->draft($this->org, $this->entryData(), $this->admin);

        $this->expectException(ValidationException::class);
        $this->journal()->post($entry, $this->admin);
    }

    public function test_posted_entry_is_immutable(): void {
        $entry = $this->journal()->postDirect($this->org, $this->entryData(), $this->admin);

        $this->expectException(RuntimeException::class);
        $entry->update(['memo' => 'nachträglich geändert']);
    }

    public function test_posted_entry_cannot_be_deleted(): void {
        $entry = $this->journal()->postDirect($this->org, $this->entryData(), $this->admin);

        $this->expectException(RuntimeException::class);
        $entry->delete();
    }

    public function test_lines_of_a_posted_entry_are_immutable(): void {
        $entry = $this->journal()->postDirect($this->org, $this->entryData(), $this->admin);
        $line = $entry->lines()->first();
        $this->assertNotNull($line);

        $this->expectException(RuntimeException::class);
        $line->update(['memo' => 'nachträglich']);
    }

    public function test_reversal_creates_a_mirrored_counter_entry(): void {
        $entry = $this->journal()->postDirect($this->org, $this->entryData(), $this->admin);

        $reversal = $this->journal()->reverse($entry, 'Doppelt erfasst', $this->admin);

        $this->assertSame(AccountingEntryStatus::Posted, $reversal->status);
        $this->assertSame($entry->id, $reversal->reverses_entry_id);
        $this->assertSame(AccountingEntryStatus::Reversed, $entry->refresh()->status);
        $this->assertSame($reversal->id, $entry->reversed_by_entry_id);
        $this->assertSame('Doppelt erfasst', $entry->reversal_reason);

        // Gespiegelt: aus Soll wird Haben, die Summe der beiden Buchungen ist null.
        $reversalBankLine = $reversal->lines->firstWhere('accounting_account_id', $this->bank->id);
        $this->assertNotNull($reversalBankLine);
        $this->assertSame('119.00', $reversalBankLine->credit?->getAmount());
        $this->assertSame('0.00', $reversalBankLine->debit?->getAmount());
    }

    public function test_reversal_requires_a_reason(): void {
        $entry = $this->journal()->postDirect($this->org, $this->entryData(), $this->admin);

        $this->expectException(ValidationException::class);
        $this->journal()->reverse($entry, '   ', $this->admin);
    }

    public function test_only_posted_entries_can_be_reversed(): void {
        $entry = $this->journal()->draft($this->org, $this->entryData(), $this->admin);

        $this->expectException(ValidationException::class);
        $this->journal()->reverse($entry, 'Versehen', $this->admin);
    }

    /** Der Nachweis hängt an der Kette, nicht am Statusfeld. */
    public function test_posting_and_reversal_are_recorded_in_the_hash_chain(): void {
        $entry = $this->journal()->postDirect($this->org, $this->entryData(), $this->admin);
        $this->journal()->reverse($entry, 'Falscher Betrag', $this->admin);

        $events = AccountingEvent::query()->orderBy('id')->get();
        $this->assertSame(
            ['accounting.entry_posted', 'accounting.entry_posted', 'accounting.entry_reversed'],
            $events->pluck('event')->all(),
        );
        $this->assertNull($events->first()?->prev_hash);
        $this->assertSame($events[0]->hash, $events[1]->prev_hash);
        $this->assertSame($events[1]->hash, $events[2]->prev_hash);
    }

    public function test_accounting_events_are_append_only(): void {
        $this->journal()->postDirect($this->org, $this->entryData(), $this->admin);
        $event = AccountingEvent::query()->firstOrFail();

        $this->expectException(RuntimeException::class);
        $event->update(['event' => 'manipuliert']);
    }

    /** Dieselbe Quelle darf nie zweimal im Journal landen. */
    public function test_the_same_source_key_yields_the_same_entry(): void {
        $first = $this->journal()->postDirect($this->org, $this->entryData(null, null, 'invoice:42'), $this->admin);
        $second = $this->journal()->postDirect($this->org, $this->entryData(null, null, 'invoice:42'), $this->admin);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, AccountingEntry::query()->where('source_key', 'invoice:42')->count());
    }

    /** Nach einem Storno darf die Quelle neu gebucht werden — mit eigenem Schlüssel. */
    public function test_a_source_can_be_booked_again_after_a_reversal(): void {
        $first = $this->journal()->postDirect($this->org, $this->entryData(null, null, 'invoice:43'), $this->admin);
        $this->journal()->reverse($first, 'Korrektur', $this->admin);

        $again = $this->journal()->postDirect($this->org, $this->entryData(null, null, 'invoice:43'), $this->admin);

        $this->assertNotSame($first->id, $again->id);
        $this->assertSame('invoice:43#2', $again->source_key);
    }

    public function test_opening_balance_posts_on_the_start_date(): void {
        $equity = app(ChartOfAccountsService::class)->create($this->org, [
            'number' => '9000', 'name' => 'Saldenvorträge', 'type' => AccountType::Equity,
        ]);

        $entry = $this->journal()->openingBalance($this->org, [
            ['accounting_account_id' => $this->bank->id, 'debit' => '5000.00', 'credit' => '0.00'],
            ['accounting_account_id' => $equity->id, 'debit' => '0.00', 'credit' => '5000.00'],
        ], $this->admin);

        $this->assertSame($this->startsOn->toDateString(), $entry->booked_on->toDateString());
        $this->assertSame('opening_balance', $entry->source_key);
        $this->assertSame(AccountingEntryStatus::Posted, $entry->status);
    }

    public function test_account_in_use_cannot_be_deleted_but_can_be_deactivated(): void {
        $this->journal()->postDirect($this->org, $this->entryData(), $this->admin);
        $accounts = app(ChartOfAccountsService::class);

        $this->assertTrue($accounts->isInUse($this->bank));
        $this->assertFalse($accounts->deactivate($this->bank)->is_active);

        $this->expectException(ValidationException::class);
        $accounts->delete($this->bank->refresh());
    }

    public function test_chart_of_accounts_csv_import_creates_and_updates(): void {
        $path = tempnam(sys_get_temp_dir(), 'coa') . '.csv';
        file_put_contents($path, implode("\r\n", [
            'number;name;type;normal_balance;is_open_item;datev_account',
            '1000;Kasse;asset;debit;0;1000',
            '1200;Bank (neu benannt);asset;debit;0;1200',
            ';Ohne Nummer;asset;debit;0;',
        ]) . "\r\n");

        $result = app(ChartOfAccountsService::class)->importCsv($this->org, $path);
        unlink($path);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(1, $result['updated']);
        $this->assertCount(1, $result['errors']);
        $this->assertSame('Bank (neu benannt)', $this->bank->refresh()->name);
    }

    /** Der Import hatte Route und Dienst, aber keinen Einstieg im Kontenplan. */
    public function test_chart_of_accounts_is_imported_from_the_accounts_page(): void {
        $this->actingAs($this->admin)->get(route('finance.accounting.accounts.index'))->assertOk()
            ->assertSee('data-open-dialog="accounts-import"', false)
            ->assertSee(route('finance.accounting.accounts.import'), false)
            ->assertSee('enctype="multipart/form-data"', false);

        $csv = implode("\r\n", [
            'number;name;type;normal_balance;is_open_item;datev_account',
            '1000;Kasse;asset;debit;0;1000',
            '1200;Bank (neu benannt);asset;debit;0;1200',
            ';Ohne Nummer;asset;debit;0;',
        ]) . "\r\n";

        $this->actingAs($this->admin)->from(route('finance.accounting.accounts.index'))
            ->post(route('finance.accounting.accounts.import'), [
                'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('kontenplan.csv', $csv),
            ])
            ->assertRedirect(route('finance.accounting.accounts.index'))
            ->assertSessionHas('status', __('accounting.ledger.flash.imported', ['imported' => 1, 'updated' => 1, 'errors' => 1]));

        $this->assertSame('Bank (neu benannt)', $this->bank->refresh()->name);
        $this->assertDatabaseHas('accounting_accounts', ['organization_id' => $this->org->id, 'number' => '1000', 'name' => 'Kasse']);

        // Nur lesend: weder Knopf noch Import.
        $reader = User::factory()->create(['organization_id' => $this->org->id]);
        $reader->givePermissionTo(\App\Enums\User\Permission::AccountingLedgerView->value);
        $this->actingAs($reader)->get(route('finance.accounting.accounts.index'))->assertOk()
            ->assertDontSee('accounts-import', false);
        $this->actingAs($reader)->post(route('finance.accounting.accounts.import'), [
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('kontenplan.csv', $csv),
        ])->assertForbidden();
    }

    public function test_journal_pages_require_permissions(): void {
        $member = User::factory()->create(['organization_id' => $this->org->id]);
        $entry = $this->journal()->postDirect($this->org, $this->entryData(), $this->admin);

        $this->actingAs($member)->get(route('finance.accounting.journal.index'))->assertForbidden();
        $this->actingAs($member)->post(route('finance.accounting.journal.post', $entry))->assertForbidden();

        $this->actingAs($this->admin)->get(route('finance.accounting.journal.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('finance.accounting.journal.show', $entry))->assertOk();
        $this->actingAs($this->admin)->get(route('finance.accounting.accounts.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('finance.accounting.journal.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('finance.accounting.accounts.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('finance.accounting.journal.reverse-form', $entry))->assertOk();
    }

    public function test_handwritten_entry_over_http_posts_immediately(): void {
        $this->actingAs($this->admin)->post(route('finance.accounting.journal.store'), [
            'booked_on' => $this->startsOn->addMonth()->toDateString(),
            'memo' => 'Bareinzahlung',
            'rows' => [
                ['account' => $this->bank->number, 'debit' => '250.00'],
                ['account' => $this->revenue->number, 'credit' => '250.00'],
                ['account' => '', 'debit' => '', 'credit' => ''],
            ],
            'post' => '1',
        ])->assertRedirect();

        $entry = AccountingEntry::query()->latest('id')->firstOrFail();
        $this->assertSame(AccountingEntryStatus::Posted, $entry->status);
        $this->assertSame('250.00', $entry->debitTotal()->getAmount());
    }
}
