<?php
/*
 * Created on   : Thu Aug 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SepaFileBuilder.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Billing\Sepa;

use App\Enums\Finance\{MandateKind, PaymentRunKind};
use App\Models\Finance\{PaymentRun, PaymentRunItem};
use App\Services\Billing\FinancialFormatsSupport;
use App\Support\Setting;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\BankHelper;
use InvalidArgumentException;
use RuntimeException;

/**
 * Erzeugt die SEPA-XML eines Zahllaufs (Feature 120, MVP-609).
 *
 * Die Klassen des privaten Pakets `php-financial-formats` werden erst NACH dem
 * Verfügbarkeits-Guard und vollqualifiziert instanziiert (AGENTS.md §9.1) —
 * ohne das Paket bleibt die App lauffähig, nur der Export fehlt.
 */
class SepaFileBuilder {
    /**
     * Fassungen nach Anlage 3 des DFÜ-Abkommens der Deutschen Kreditwirtschaft.
     * Die Vorgabe des Pakets ist neuer (.12 und .11) und wird nicht überall angenommen.
     */
    private const string CREDIT_TRANSFER_NAMESPACE = 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.09';

    private const string DIRECT_DEBIT_NAMESPACE = 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.08';

    public function build(PaymentRun $run, string $messageId): string {
        FinancialFormatsSupport::ensureAvailable();

        try {
            return $run->kind === PaymentRunKind::DirectDebit
                ? $this->buildDirectDebit($run, $messageId)
                : $this->buildCreditTransfer($run, $messageId);
        } catch (InvalidArgumentException $e) {
            // Das Paket prüft vor dem Schreiben und nennt Feld und Position, nie eine Kontonummer.
            // Ohne previous: ErrorText ersetzte den Fachtext sonst durch den Verweis aufs Protokoll.
            throw new RuntimeException((string) __('sepa.error.file_rejected', ['reason' => $e->getMessage()]));
        }
    }

    private function buildCreditTransfer(PaymentRun $run, string $messageId): string {
        $account = $run->bankAccount;
        $debtorIban = trim((string) ($account->iban ?? ''));
        if ($debtorIban === '') {
            throw new RuntimeException((string) __('sepa.error.account_without_iban'));
        }

        $debtorName = trim((string) ($account?->account_holder ?: $account?->label));
        $builder = new \CommonToolkit\FinancialFormats\Builders\ISO20022\Pain\Pain001DocumentBuilder;
        $builder = $builder
            ->setMessageId($messageId)
            ->setInitiatingParty(new \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\PartyIdentification(name: $debtorName))
            ->beginPaymentInstruction(
                $messageId . '-PMT',
                new \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\PartyIdentification(name: $debtorName),
                new \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\AccountIdentification(iban: $debtorIban),
                $this->agent($account?->bic),
            )
            ->setRequestedExecutionDate($this->executionDate($run));

        foreach ($run->items as $item) {
            $builder = $builder->addTransaction(new \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\Type1\CreditTransferTransaction(
                paymentId: \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\PaymentIdentification::fromEndToEndId(SepaText::identifier($item->end_to_end_id)),
                amount: $this->money($item),
                currency: \CommonToolkit\Enums\CurrencyCode::Euro,
                creditor: \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\PartyIdentification::fromName((string) $item->party_name),
                creditorAccount: \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\AccountIdentification::fromIban((string) $item->iban),
                // BIC ist im SEPA-Raum optional — eine erfundene wäre schlimmer
                // als keine.
                creditorAgent: $this->agent($item->bic),
                // Das Entgeltkennzeichen (SLEV) setzt der Builder am Sammler; auf
                // beiden Ebenen zugleich ist es nach DK Anlage 3 nicht zulässig.
                remittanceInformation: \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\RemittanceInformation::fromText((string) $item->reference),
            ));
        }

        $document = $builder->endPaymentInstruction()->build();

        return (new \CommonToolkit\FinancialFormats\Generators\ISO20022\Pain\Pain001Generator(self::CREDIT_TRANSFER_NAMESPACE))->generate($document);
    }

    private function buildDirectDebit(PaymentRun $run, string $messageId): string {
        $account = $run->bankAccount;
        $creditorIban = trim((string) ($account->iban ?? ''));
        if ($creditorIban === '') {
            throw new RuntimeException((string) __('sepa.error.account_without_iban'));
        }

        $creditorId = trim((string) Setting::get('finance.sepa_creditor_id', ''));
        if ($creditorId === '') {
            // Ohne Gläubiger-Identifikationsnummer weist die Bank die Datei
            // zurück — das gehört vor den Export, nicht danach.
            throw new RuntimeException((string) __('sepa.error.missing_creditor_id'));
        }

        $creditorName = trim((string) ($account?->account_holder ?: $account?->label));

        // Die Sequenz gehört zum Mandat, nicht zur Datei: Erst-, Folge- und Einmaleinzug bekommen je einen Sammler.
        $groups = [];
        $collected = [];
        foreach ($run->items as $item) {
            $mandate = $item->mandate;
            if ($mandate === null) {
                throw new RuntimeException((string) __('sepa.error.item_without_mandate'));
            }
            $sequence = match (true) {
                $mandate->kind === MandateKind::OneOff => \CommonToolkit\FinancialFormats\Enums\ISO20022\Pain\SequenceType::ONE_OFF,
                $mandate->isFirstCollection() && ! isset($collected[(int) $mandate->id]) => \CommonToolkit\FinancialFormats\Enums\ISO20022\Pain\SequenceType::FIRST,
                default => \CommonToolkit\FinancialFormats\Enums\ISO20022\Pain\SequenceType::RECURRING,
            };
            $collected[(int) $mandate->id] = true;
            $groups[$sequence->value][] = [$item, $mandate];
        }

        $builder = (new \CommonToolkit\FinancialFormats\Builders\ISO20022\Pain\Pain008DocumentBuilder)
            ->setMessageId($messageId)
            ->setInitiatingParty(new \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\PartyIdentification(name: $creditorName));

        foreach ($groups as $code => $collections) {
            $builder = $builder
                ->beginSepaCorInstruction(
                    $messageId . '-' . (count($groups) === 1 ? 'PMT' : $code),
                    new \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\PartyIdentification(name: $creditorName),
                    new \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\AccountIdentification(iban: $creditorIban),
                    $creditorId,
                    \CommonToolkit\FinancialFormats\Enums\ISO20022\Pain\SequenceType::from($code),
                    $this->agent($account?->bic),
                )
                ->setRequestedCollectionDate($this->executionDate($run));

            foreach ($collections as [$item, $mandate]) {
                $builder = $builder->addTransaction(\CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\Type8\DirectDebitTransaction::sepa(
                    endToEndId: SepaText::identifier($item->end_to_end_id),
                    amount: $this->money($item),
                    mandateId: (string) $mandate->reference,
                    mandateDate: new \DateTimeImmutable((string) CarbonImmutable::parse($mandate->signed_on)->toDateString()),
                    debtorName: (string) $item->party_name,
                    debtorIban: (string) $item->iban,
                    debtorBic: $this->bic($item->bic),
                    remittanceInfo: (string) $item->reference,
                ));
            }
            $builder = $builder->endPaymentInstruction();
        }

        $document = $builder->build();

        return (new \CommonToolkit\FinancialFormats\Generators\ISO20022\Pain\Pain008Generator(self::DIRECT_DEBIT_NAMESPACE))->generate($document);
    }

    private function money(PaymentRunItem $item): \CommonToolkit\ValueObjects\Money {
        return \CommonToolkit\ValueObjects\Money::of((string) $item->amount, \CommonToolkit\Enums\CurrencyCode::Euro);
    }

    private function agent(?string $bic): ?object {
        $bic = $this->bic($bic);

        return $bic === null
            ? null
            : \CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\FinancialInstitution::fromBic($bic);
    }

    /** Ein falsch gelesener BIC lehnte die ganze Datei ab; ohne BIC findet die Bank das Konto über die IBAN. */
    private function bic(?string $bic): ?string {
        $bic = BankHelper::normalizeBIC((string) $bic);

        return $bic !== null && BankHelper::isBIC($bic) ? $bic : null;
    }

    private function executionDate(PaymentRun $run): \DateTimeImmutable {
        return new \DateTimeImmutable(CarbonImmutable::parse($run->execution_date)->toDateString());
    }
}
