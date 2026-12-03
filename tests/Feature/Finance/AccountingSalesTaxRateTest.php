<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AccountingSalesTaxRateTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Enums\Finance\{PostingAccountRole, PostingSourceKind, ProfitDetermination};
use App\Enums\Invoicing\InvoiceStatus;
use App\Models\Accounting\{AccountingAccount, AccountingPostingRule, AccountingTaxCode};
use App\Models\Customer\Customer;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\{Organization, User};
use App\Services\Accounting\{AccountingProfileService, ChartOfAccountsTemplateService, FiscalYearService};
use App\Services\Accounting\Posting\{PostingProposal, PostingSourceRegistry};
use Carbon\CarbonImmutable;
use CommonToolkit\Enums\CurrencyCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ausgangsrechnung: Das Steuerkennzeichen muss zum Satz des Belegs passen (MVP-1936). */
class AccountingSalesTaxRateTest extends TestCase {
    use RefreshDatabase;

    private Organization $org;

    private Customer $customer;

    private int $number = 0;

    protected function setUp(): void {
        parent::setUp();
        $this->org = Organization::factory()->create();
        app()->instance('currentOrganization', $this->org);
        $admin = User::factory()->admin()->create(['organization_id' => $this->org->id]);
        $startsOn = CarbonImmutable::parse('2026-01-01');
        app(AccountingProfileService::class)->configure($this->org, [
            'profit_determination' => ProfitDetermination::DoubleEntry,
            'base_currency' => CurrencyCode::Euro,
            'fiscal_year_start_month' => 1,
            'starts_on' => $startsOn,
            'note' => null,
        ]);
        app(FiscalYearService::class)->create($this->org, $startsOn);
        app(AccountingProfileService::class)->activateLocal($this->org, $admin);
        app(ChartOfAccountsTemplateService::class)->apply($this->org, 'skr03', $startsOn);
        $this->customer = Customer::factory()->create(['organization_id' => $this->org->id, 'country' => 'DE']);
    }

    private function code(string $code): AccountingTaxCode {
        return AccountingTaxCode::query()->where('organization_id', $this->org->id)->where('code', $code)->sole();
    }

    private function dropRules(PostingAccountRole $role): void {
        AccountingPostingRule::query()->where('organization_id', $this->org->id)
            ->where('source_kind', PostingSourceKind::SalesInvoice->value)->where('role', $role->value)->delete();
    }

    /** @param array<string, string>|null $match */
    private function addRule(PostingAccountRole $role, string $account, ?string $code, ?array $match = null): void {
        AccountingPostingRule::query()->create([
            'organization_id' => $this->org->id, 'source_kind' => PostingSourceKind::SalesInvoice, 'role' => $role,
            'accounting_account_id' => AccountingAccount::query()->where('organization_id', $this->org->id)->where('number', $account)->sole()->id,
            'accounting_tax_code_id' => $code !== null ? $this->code($code)->id : null,
            'match_criteria' => $match, 'priority' => 100, 'version' => 1, 'valid_from' => '2026-01-01', 'is_active' => true,
        ]);
    }

    /**
     * @param list<array<string, mixed>> $breakdown
     * @param array<string, mixed> $attributes
     */
    private function proposal(array $breakdown, array $attributes = []): PostingProposal {
        $net = array_sum(array_map(static fn (array $row): float => (float) $row['net'], $breakdown));
        $tax = array_sum(array_map(static fn (array $row): float => (float) $row['tax'], $breakdown));
        $invoice = Invoice::query()->create($attributes + [
            'organization_id' => $this->org->id,
            'customer_id' => $this->customer->id,
            'number' => 'RE-' . ++$this->number,
            'status' => InvoiceStatus::Issued,
            'issued_on' => '2026-03-10',
            'currency' => 'EUR',
            'subtotal' => number_format($net, 2, '.', ''),
            'tax_amount' => number_format($tax, 2, '.', ''),
            'total' => number_format($net + $tax, 2, '.', ''),
            'tax_breakdown' => $breakdown,
        ])->refresh();

        return app(PostingSourceRegistry::class)->for(PostingSourceKind::SalesInvoice)->proposalFor($this->org, $invoice);
    }

    /** @return list<string|null> Kürzel an den Erlöszeilen */
    private function revenueCodes(PostingProposal $proposal): array {
        $codes = AccountingTaxCode::query()->pluck('code', 'id');

        return array_values(array_map(
            static fn ($line): ?string => $line->taxCodeId !== null ? $codes[$line->taxCodeId] : null,
            array_filter($proposal->lines, static fn ($line): bool => $line->role === PostingAccountRole::Revenue),
        ));
    }

    private function blocker(string $code, PostingAccountRole $role, string $codeRate, string $rate): string {
        return (string) __('accounting.inbox.blocker.tax_code_rate', ['code' => $code, 'role' => $role->label(), 'code_rate' => $codeRate, 'rate' => $rate]);
    }

    /** Auffangregel mit USt19 und ein Beleg mit zwei Sätzen: jeder Satz bekommt sein Kennzeichen, nichts sperrt. */
    public function test_mixed_rates_take_the_code_of_their_rate(): void {
        $this->dropRules(PostingAccountRole::Revenue);
        $this->addRule(PostingAccountRole::Revenue, '8400', 'USt19');

        $proposal = $this->proposal([['rate' => 19, 'net' => '100.00', 'tax' => '19.00'], ['rate' => 7, 'net' => '200.00', 'tax' => '14.00']]);

        $this->assertSame([], $proposal->blockers);
        $this->assertSame(['USt19', 'USt7'], $this->revenueCodes($proposal));

        // Gutschrift und Schlussrechnung mit Absetzung: dieselben Sätze mit umgekehrtem Vorzeichen.
        $credit = $this->proposal([['rate' => 19, 'net' => '-100.00', 'tax' => '-19.00'], ['rate' => 7, 'net' => '-200.00', 'tax' => '-14.00']], ['type' => Invoice::TYPE_CREDIT_NOTE]);
        $this->assertSame([], $credit->blockers);
        $this->assertSame(['USt19', 'USt7'], $this->revenueCodes($credit));
    }

    public function test_a_code_that_fits_no_rule_blocks(): void {
        $this->dropRules(PostingAccountRole::TaxOutput);
        $this->addRule(PostingAccountRole::TaxOutput, '1776', 'USt19');

        $this->assertSame([], $this->proposal([['rate' => 19, 'net' => '100.00', 'tax' => '19.00']])->blockers);
        $reduced = $this->proposal([['rate' => 7, 'net' => '100.00', 'tax' => '7.00']]);
        $this->assertSame([$this->blocker('USt19', PostingAccountRole::TaxOutput, '19,00', '7,00')], $reduced->blockers);
        $this->assertFalse($reduced->isPostable());

        // Nur die Erlösregel trägt ein Kennzeichen.
        $this->dropRules(PostingAccountRole::TaxOutput);
        $this->addRule(PostingAccountRole::TaxOutput, '1776', null);
        $this->dropRules(PostingAccountRole::Revenue);
        $this->addRule(PostingAccountRole::Revenue, '8400', 'USt19');
        $this->assertSame([], $this->proposal([['rate' => 19, 'net' => '100.00', 'tax' => '19.00']])->blockers);
        $this->assertSame(
            [$this->blocker('USt19', PostingAccountRole::Revenue, '19,00', '7,00')],
            $this->proposal([['rate' => 7, 'net' => '100.00', 'tax' => '7.00']])->blockers,
        );
    }

    /** Ein Vorsteuerkennzeichen an der Erlösregel passt nie, auch bei gleichem Satz. */
    public function test_an_input_tax_code_never_fits(): void {
        $this->dropRules(PostingAccountRole::Revenue);
        $this->addRule(PostingAccountRole::Revenue, '8400', 'VSt19');

        $this->assertSame(['USt19'], $this->revenueCodes($this->proposal([['rate' => 19, 'net' => '100.00', 'tax' => '19.00']])));
    }

    /** 0 %, Reverse Charge, Ausfuhr und Kleinunternehmer sperren nie — auch nicht mit USt19 an der Auffangregel. */
    public function test_untaxed_documents_never_block(): void {
        $this->dropRules(PostingAccountRole::Revenue);
        $this->addRule(PostingAccountRole::Revenue, '8400', 'USt19');
        $zero = [['rate' => 0, 'net' => '100.00', 'tax' => '0.00']];

        foreach ([
            'FREI' => ['tax_context' => ['category' => 'E']],
            'RC21' => ['tax_context' => ['category' => 'AE'], 'is_reverse_charge' => true, 'customer_id' => Customer::factory()->create(['organization_id' => $this->org->id, 'country' => 'AT', 'vat_id' => 'ATU99999999'])->id],
            'RC60' => ['tax_context' => ['category' => 'AE'], 'is_reverse_charge' => true],
            'IGL' => ['tax_context' => ['category' => 'K'], 'category' => Invoice::CATEGORY_MATERIAL],
            'AUSF' => ['tax_context' => ['category' => 'G'], 'category' => Invoice::CATEGORY_MATERIAL],
        ] as $code => $attributes) {
            $proposal = $this->proposal($zero, $attributes);
            $this->assertSame([], $proposal->blockers, $code);
            $this->assertSame([$code], $this->revenueCodes($proposal));
        }

        // Cent-Betrag: 19 % auf 2 Cent ergeben 0 Cent Steuer; das Kennzeichen bleibt das des Satzes.
        $cents = $this->proposal([['rate' => 19, 'net' => '0.02', 'tax' => '0.00']]);
        $this->assertSame([], $cents->blockers);
        $this->assertSame(['USt19'], $this->revenueCodes($cents));

        // Kleinunternehmer melden keine Kennziffern: kein Kennzeichen, auch nicht das der Auffangregel.
        $this->org->forceFill(['settings' => ['einvoice' => ['small_business' => '1']] + (array) $this->org->settings])->save();
        $small = $this->proposal($zero);
        $this->assertSame([], $small->blockers);
        $this->assertSame([null], $this->revenueCodes($small));
    }

    /** Altbeleg ohne Satz in der Aufschlüsselung: nichts zu vergleichen. */
    public function test_a_breakdown_without_a_rate_is_not_checked(): void {
        $this->dropRules(PostingAccountRole::Revenue);
        $this->dropRules(PostingAccountRole::TaxOutput);
        $this->addRule(PostingAccountRole::Revenue, '8400', null);
        $this->addRule(PostingAccountRole::TaxOutput, '1776', 'USt19');

        $proposal = $this->proposal([['net' => '100.00', 'tax' => '19.00']]);
        $this->assertSame([], $proposal->blockers);
        $this->assertSame(['USt19'], $this->revenueCodes($proposal));
    }
}
