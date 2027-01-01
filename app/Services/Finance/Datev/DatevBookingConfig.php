<?php
/*
 * Created on   : Sun Jun 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DatevBookingConfig.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance\Datev;

use App\Enums\Finance\ChartOfAccounts;
use App\Models\Customer\Customer;
use App\Models\Platform\Organization;
use App\Models\Travel\Expense;
use CommonToolkit\Helper\Data\{NumberHelper, StringHelper};
use CommonToolkit\ValueObjects\Decimal;

/**
 * Buchhaltungskonfiguration je Organisation (Feature 045, „Priorität 2": die
 * vor dem Export fehlenden Stammdaten — Berater-/Mandantennummer, Kontenrahmen,
 * Sachkonten, Steuerschlüssel, Debitoren-Nummernkreis, Festschreibekennzeichen).
 *
 * Ablage in organizations.settings['datev'] (Settings-Ebene „global/org", siehe
 * MEMORY: drei Ablage-Ebenen) — keine vierte Mechanik. Dieses Value Object
 * liest die Gruppe robust mit dokumentierten Defaults und kapselt die
 * Debitorennummern-Vergaberegel.
 */
final class DatevBookingConfig {
    /** @var array<string, mixed>|null Kontenplan-Vorlage des Rahmens, einmal je Konfiguration gelesen */
    private ?array $template = null;

    /**
     * @param array<string, string> $taxKeyMap  Steuersatz (als 2-NK-String) ⇒ DATEV-BU-Schlüssel
     * @param array<int, array{account: string, tax_key: string}> $expenseAccounts  Spesenkategorie-ID ⇒ Aufwandskonto + Vorsteuer-BU (MVP-334)
     */
    private function __construct(
        public readonly int $advisorNumber,
        public readonly int $clientNumber,
        public readonly ChartOfAccounts $skr,
        public readonly int $accountLength,
        public readonly string $revenueAccount,
        public readonly string $taxFreeRevenueAccount,
        /** Gegenkonto für gewährtes Skonto (Erlösschmälerung) — S-38. */
        public readonly string $discountAccount,
        /** Gegenkonto für die Ausbuchung uneinbringlicher Forderungen — S-38. */
        public readonly string $writeOffAccount,
        /** Gegenkonto für erhaltenes Skonto an Verbindlichkeiten. */
        public readonly string $receivedDiscountAccount,
        /** Gegenkonto (sonstiger Ertrag) für die Ausbuchung von Verbindlichkeiten. */
        public readonly string $payableWriteOffAccount,
        /** Erträge aus der Währungsumrechnung (Feature 187). */
        public readonly string $exchangeGainAccount,
        /** Aufwendungen aus der Währungsumrechnung (Feature 187). */
        public readonly string $exchangeLossAccount,
        public readonly int $debtorBase,
        public readonly array $taxKeyMap,
        public readonly bool $finalize,
        public readonly string $encoding,
        public readonly array $expenseAccounts,
        /** Gegenkonto der Spesen (Verbindlichkeit gegenüber Mitarbeitern); leer = Regel des Kontenrahmens. */
        private readonly string $expensePayableSetting = '',
        /** Aufwandskonto für Spesen ohne Kategorie-Zuordnung; leer = Regel des Kontenrahmens. */
        private readonly string $expenseDefaultSetting = '',
    ) {}

    public static function forOrganization(?Organization $organization): self {
        $settings = is_array($organization?->settings) ? $organization->settings : [];
        $datev = is_array($settings['datev'] ?? null) ? $settings['datev'] : [];

        $skr = ChartOfAccounts::tryFrom((string) ($datev['skr'] ?? '')) ?? ChartOfAccounts::Skr03;

        $accountLength = (int) ($datev['account_length'] ?? 4);
        if ($accountLength < 4 || $accountLength > 8) {
            $accountLength = 4;
        }

        $revenue = trim((string) ($datev['revenue_account'] ?? ''));
        $revenueFree = trim((string) ($datev['revenue_account_tax_free'] ?? ''));
        $discount = trim((string) ($datev['discount_account'] ?? ''));
        $writeOff = trim((string) ($datev['write_off_account'] ?? ''));
        $receivedDiscount = trim((string) ($datev['received_discount_account'] ?? ''));
        $payableWriteOff = trim((string) ($datev['payable_write_off_account'] ?? ''));
        $exchangeGain = trim((string) ($datev['exchange_gain_account'] ?? ''));
        $exchangeLoss = trim((string) ($datev['exchange_loss_account'] ?? ''));

        $encoding = strtoupper(trim((string) ($datev['encoding'] ?? '')));
        if ($encoding !== 'UTF-8' && $encoding !== 'ISO-8859-1') {
            // DATEV-üblich ist ISO-8859-1 (CP1252-nah); UTF-8 nur, wenn explizit
            // gesetzt. Default daher ISO-8859-1.
            $encoding = 'ISO-8859-1';
        }

        return new self(
            advisorNumber: (int) ($datev['advisor_number'] ?? 0),
            clientNumber: (int) ($datev['client_number'] ?? 0),
            skr: $skr,
            accountLength: $accountLength,
            revenueAccount: $revenue !== '' ? $revenue : $skr->defaultRevenueAccount(),
            taxFreeRevenueAccount: $revenueFree !== '' ? $revenueFree : $skr->defaultTaxFreeRevenueAccount(),
            discountAccount: $discount !== '' ? $discount : $skr->defaultDiscountAccount(),
            writeOffAccount: $writeOff !== '' ? $writeOff : $skr->defaultWriteOffAccount(),
            receivedDiscountAccount: $receivedDiscount !== '' ? $receivedDiscount : $skr->defaultReceivedDiscountAccount(),
            payableWriteOffAccount: $payableWriteOff !== '' ? $payableWriteOff : $skr->defaultPayableWriteOffAccount(),
            exchangeGainAccount: $exchangeGain !== '' ? $exchangeGain : $skr->defaultExchangeGainAccount(),
            exchangeLossAccount: $exchangeLoss !== '' ? $exchangeLoss : $skr->defaultExchangeLossAccount(),
            debtorBase: (int) ($datev['debtor_base'] ?? 10000),
            taxKeyMap: self::resolveTaxKeyMap($datev['tax_keys'] ?? null),
            finalize: self::boolish($datev['finalize'] ?? null, true),
            encoding: $encoding,
            expenseAccounts: self::resolveExpenseAccounts($datev['expense_accounts'] ?? null),
            expensePayableSetting: trim((string) ($datev['expense_payable_account'] ?? '')),
            expenseDefaultSetting: trim((string) ($datev['expense_default_account'] ?? '')),
        );
    }

    /**
     * Erlöskonto je Steuersatz: 0 % / steuerfrei ⇒ eigenes Konto, sonst Standard.
     */
    public function revenueAccountFor(float $taxRate): string {
        return $taxRate <= 0.0 ? $this->taxFreeRevenueAccount : $this->revenueAccount;
    }

    /**
     * Erlöskonto und BU-Schlüssel eines Umsatzes ohne Steuer nach seiner
     * Steuerkategorie (MVP-1623) — aus der Kontenplan-Vorlage des Rahmens
     * (SKR03/SKR04), derselben Quelle wie der Journal-Weg: Kennzeichen der
     * Kategorie (bei `AE` Kz 60 im Inland, sonst Kz 21), Erlösregel des
     * Kennzeichens, Konto. Auf einem Automatikkonto setzt der Stapel keinen
     * Schlüssel. Steuerfrei (`E`) und unbekannte Fälle bleiben beim
     * eingestellten Konto für steuerfreie Erlöse (null).
     *
     * @return array{account: string, tax_key: ?string, automatic: bool}|null
     */
    public function zeroRatedRevenue(string $category, bool $domestic): ?array {
        if ($category === 'E') {
            return null;
        }
        $template = $this->template();

        $code = collect((array) ($template['tax_codes'] ?? []))->first(static fn (array $code): bool => ($code['direction'] ?? '') !== 'both'
            && ($code['tax_category'] ?? null) === $category
            && ($category !== 'AE' || (($code['ustva_base_field'] ?? null) === '60') === $domestic));
        $rule = $code === null ? null : collect((array) ($template['rules'] ?? []))->first(static fn (array $rule): bool => $rule['source_kind'] === 'sales_invoice'
            && $rule['role'] === 'revenue'
            && ($rule['match'] ?? null) === ['tax_code' => $code['code']]);
        if ($rule === null) {
            return null;
        }

        $account = (string) $rule['account'];
        $automatic = collect((array) ($template['accounts'] ?? []))
            ->contains(static fn (array $definition): bool => (string) $definition['number'] === $account && ($definition['datev_automatic'] ?? null) === $code['code']);

        return [
            'account' => $account,
            'tax_key' => $automatic ? null : (isset($code['datev_tax_key']) ? (string) $code['datev_tax_key'] : null),
            'automatic' => $automatic,
        ];
    }

    /**
     * DATEV-BU-Schlüssel für einen Steuersatz (z. B. 19,00 ⇒ "3", 7,00 ⇒ "2",
     * 0,00 ⇒ "0"). Unbekannte Sätze liefern null (Preflight-Warnung).
     */
    public function taxKeyFor(float $taxRate): ?string {
        $value = $this->taxKeyMap[self::rateKey($taxRate)] ?? null;

        return $value !== null && $value !== '' ? $value : null;
    }

    /**
     * Normalisierter, garantiert nicht-numerischer Map-Schlüssel für einen
     * Steuersatz (Präfix verhindert die int-Coercion numerischer Array-
     * Schlüssel und hält den Map-Typ stabil bei array<string, string>).
     */
    private static function rateKey(float|string $rate): string {
        return 'r' . (is_float($rate) ? NumberHelper::toUSFormat($rate, 2) : Decimal::of($rate, 2)->getValue());
    }

    /**
     * Debitorenkonto eines Kunden: explizite customers.debtor_no hat Vorrang;
     * sonst deterministische Vergaberegel (Nummernkreis-Basis + Kunden-ID als
     * Offset). Dokumentiert im Hilfe-Topic.
     */
    public function debtorAccountFor(Customer $customer): string {
        $explicit = trim((string) ($customer->debtor_no ?? ''));
        if ($explicit !== '') {
            return $explicit;
        }

        return (string) ($this->debtorBase + (int) $customer->id);
    }

    /**
     * Aufwandskonto einer Spese: Zuordnung der Kategorie (MVP-334), sonst das
     * eingestellte Standard-Aufwandskonto, sonst die Spesenregel des
     * Kontenrahmens. Nie ein Erlöskonto; leer heißt nicht übergabefähig.
     */
    public function expenseAccountFor(Expense $expense): string {
        $mapping = $this->expenseAccounts[(int) ($expense->expense_category_id ?? 0)] ?? null;
        $account = trim((string) ($mapping['account'] ?? ''));
        if ($account !== '') {
            return $account;
        }

        return $this->expenseDefaultSetting !== '' ? $this->expenseDefaultSetting : $this->expenseRuleAccount('expense');
    }

    /**
     * Gegenkonto der Spese: Verbindlichkeit gegenüber dem Mitarbeiter, wie der
     * Journal-Weg sie bucht (Regel `employee_payable` des Kontenrahmens).
     */
    public function expensePayableAccount(): string {
        return $this->expensePayableSetting !== '' ? $this->expensePayableSetting : $this->expenseRuleAccount('employee_payable');
    }

    /**
     * Vorsteuer-BU-Schlüssel einer Spese: Zuordnung der Kategorie, sonst der
     * Vorsteuerschlüssel des Kontenrahmens zum Steuersatz (19 % ⇒ 9, 7 % ⇒ 8).
     * Nie ein Umsatzsteuerschlüssel; ohne Steuer bleibt das Feld leer.
     */
    public function expenseTaxKeyFor(Expense $expense): ?string {
        $mapping = $this->expenseAccounts[(int) ($expense->expense_category_id ?? 0)] ?? null;
        $taxKey = trim((string) ($mapping['tax_key'] ?? ''));
        if ($taxKey !== '') {
            return $taxKey;
        }

        $rate = self::rateKey($expense->tax_rate !== null ? (float) $expense->tax_rate->getNumericValue() : 0.0);
        $code = collect((array) ($this->template()['tax_codes'] ?? []))->first(static fn (array $code): bool => ($code['direction'] ?? '') === 'input'
            && isset($code['datev_tax_key'], $code['rate'])
            && self::rateKey((string) $code['rate']) === $rate);

        return $code !== null ? (string) $code['datev_tax_key'] : null;
    }

    private function expenseRuleAccount(string $role): string {
        $rule = collect((array) ($this->template()['rules'] ?? []))->first(static fn (array $rule): bool => ($rule['source_kind'] ?? null) === 'expense'
            && ($rule['role'] ?? null) === $role
            && ! isset($rule['match']));

        return $rule !== null ? (string) $rule['account'] : '';
    }

    /** @return array<string, mixed> */
    private function template(): array {
        if ($this->template === null) {
            $templates = app(\App\Services\Accounting\ChartOfAccountsTemplateService::class)->available();
            $this->template = (array) ($templates[$this->skr->value] ?? []);
        }

        return $this->template;
    }

    /**
     * Sind die Pflicht-Stammdaten gepflegt (Berater-/Mandantennummer)?
     */
    public function hasClientNumbers(): bool {
        return $this->advisorNumber > 0 && $this->clientNumber > 0;
    }

    /**
     * Standard-Mapping 19/7/0 % ⇒ BU-Schlüssel, mit Org-Overrides gemerged.
     *
     * @return array<string, string>
     */
    private static function resolveTaxKeyMap(mixed $raw): array {
        $map = [
            self::rateKey(19.0) => '3',
            self::rateKey(7.0) => '2',
            self::rateKey(0.0) => '0',
        ];

        if (! is_array($raw)) {
            return $map;
        }

        foreach ($raw as $rate => $key) {
            $map[self::rateKey((string) $rate)] = (string) $key;
        }

        return $map;
    }

    /**
     * Robustes Einlesen des Spesenkategorie-Mappings aus den Org-Settings.
     *
     * @return array<int, array{account: string, tax_key: string}>
     */
    private static function resolveExpenseAccounts(mixed $raw): array {
        if (! is_array($raw)) {
            return [];
        }

        $map = [];
        foreach ($raw as $categoryId => $entry) {
            if (! is_numeric($categoryId) || ! is_array($entry)) {
                continue;
            }
            $account = trim((string) ($entry['account'] ?? ''));
            $taxKey = trim((string) ($entry['tax_key'] ?? ''));
            if ($account === '' && $taxKey === '') {
                continue;
            }
            $map[(int) $categoryId] = ['account' => $account, 'tax_key' => $taxKey];
        }

        return $map;
    }

    private static function boolish(mixed $value, bool $default): bool {
        if ($value === null) {
            return $default;
        }

        return StringHelper::parseBool($value) ?? false;
    }
}
