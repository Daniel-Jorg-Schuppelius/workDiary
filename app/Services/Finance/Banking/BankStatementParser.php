<?php
/*
 * Created on   : Sat Jun 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : BankStatementParser.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Finance\Banking;

use App\Enums\Finance\{BankStatementFormat, TransactionDirection};
use App\Services\Billing\FinancialFormatsSupport;
use App\Services\Finance\BankImportException;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\FinancialFormats\Entities\ISO20022\Camt\Type52\Transaction as Camt052Transaction;
use CommonToolkit\FinancialFormats\Entities\ISO20022\Camt\Type53\{Document as Camt053Document, Transaction as Camt053Transaction};
use CommonToolkit\FinancialFormats\Entities\ISO20022\Camt\Type54\Transaction as Camt054Transaction;
use CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\Type1\Document as Pain001Document;
use CommonToolkit\FinancialFormats\Entities\ISO20022\Pain\Type8\Document as Pain008Document;
use CommonToolkit\FinancialFormats\Entities\OFX\{Statement as OfxStatement, Transaction as OfxTransaction};
use CommonToolkit\FinancialFormats\Entities\QIF\{Document as QifDocument, Transaction as QifTransaction};
use CommonToolkit\FinancialFormats\Entities\QXF\Transaction as QxfTransaction;
use CommonToolkit\FinancialFormats\Entities\Swift\Mt9xx\Purpose as Mt940Purpose;
use CommonToolkit\FinancialFormats\Entities\Swift\Mt9xx\Type940\{Document as Mt940Document, Transaction as Mt940Transaction};
use CommonToolkit\FinancialFormats\Entities\Swift\Mt9xx\Type942\{Document as Mt942Document, Transaction as Mt942Transaction};
use CommonToolkit\FinancialFormats\Enums\BankFormat;
use CommonToolkit\FinancialFormats\Enums\ISO20022\Camt\CamtType;
use CommonToolkit\FinancialFormats\Enums\ISO20022\Pain\PainType;
use CommonToolkit\FinancialFormats\Helper\Data\BankFormatDetector;
use CommonToolkit\FinancialFormats\Parsers\ISO20022\{CamtParser, PainParser};
use CommonToolkit\FinancialFormats\Parsers\OFX\OfxDocumentParser;
use CommonToolkit\FinancialFormats\Parsers\QIF\QifDocumentParser;
use CommonToolkit\FinancialFormats\Parsers\QXF\QxfDocumentParser;
use CommonToolkit\FinancialFormats\Parsers\Swift\{Mt940DocumentParser, Mt942DocumentParser};
use CommonToolkit\ValueObjects\CreditorIdentifier;
use DateTimeInterface;
use Throwable;

/**
 * Adapter um `php-financial-formats` (Feature 045, „Technischer Zuschnitt").
 * Toolkit-Entities werden NICHT in Controller/Modelle gereicht — hier werden
 * sie in {@see NormalizedStatement}/{@see NormalizedTransaction} überführt.
 *
 * Verifizierte CreditDebit-Semantik (gegen den echten vendor-Code):
 * `CommonToolkit\Enums\CreditDebit::CREDIT` = „Gutschrift / Haben" = Geldeingang
 * aufs eigene Konto ⇒ {@see TransactionDirection::Credit}.
 *
 * MVP-334 (Bauturbo A15): allgemeiner Finanzformat-Import — zusätzlich OFX
 * (SGML+XML), QIF, QXF sowie PAIN.001/008 (Zahlungsaufträge als angekündigte
 * Umsätze). Alle Formate münden in dasselbe interne Schema; Dedup-/
 * Idempotenzregeln (Datei-Hash, Umsatz-Fingerprint) bleiben identisch.
 * QIF nennt keine Währung, QXF nur manchmal — dann EUR (dokumentierte Vereinfachung).
 *
 * Läuft mit php-financial-formats 1.28 und ab 2.6: Installationen mit dem
 * Zusatzmodul wählen den Stand in ihrer `composer.local.json` selbst.
 *
 * Toolkit-Folgepaket 2 (v1.6.2): Sammelbuchungen — trägt eine CAMT-Buchung
 * mehrere TxDtls ({@see \CommonToolkit\FinancialFormats\Entities\ISO20022\Camt\TransactionDetail}),
 * wird je Detail eine {@see NormalizedTransactionDetail} mitgeführt (Betrag
 * signiert, EndToEndId, Mandat, Gegenpartei, Zweck, Rückgabegrund). Buchungen
 * mit genau EINEM TxDtls bleiben byte-identisch zum Bestand (die
 * Einzelwert-Accessors des Toolkits liefern unverändert das erste TxDtls).
 */
final class BankStatementParser {
    /** Fallback-Währung für Formate ohne Währungsangabe (QIF/QXF). */
    private const string FALLBACK_CURRENCY = 'EUR';

    /**
     * Inhaltsbasierte Formaterkennung (nie anhand der Dateiendung) über das
     * financial-formats-Toolkit: ISO-20022-Dateien nach Namespace bzw.
     * Wurzelelement — bisher galt jedes `<Document` als CAMT.053, auch
     * camt.052/054. Ohne eindeutiges Merkmal gilt MT940 (Fallback wie bisher).
     *
     * @throws BankImportException Für ISO-20022-Nachrichten, die der Import nicht verarbeitet.
     */
    public static function detectFormat(string $content): BankStatementFormat {
        FinancialFormatsSupport::ensureAvailable();

        return match (BankFormatDetector::detect($content)) {
            BankFormat::OFX => BankStatementFormat::Ofx,
            BankFormat::QXF => BankStatementFormat::Qxf,
            BankFormat::QIF => BankStatementFormat::Qif,
            BankFormat::CAMT, BankFormat::PAIN => self::isoFormat($content),
            BankFormat::MT940 => BankStatementFormat::Mt940,
            null => self::isMt942($content) ? BankStatementFormat::Mt942 : BankStatementFormat::Mt940,
        };
    }

    /**
     * MT942 (Zwischenmeldung, MVP-1275) trägt keinen Anfangssaldo, der Detektor
     * des Toolkits erkennt es deshalb nicht. Erkannt wird es am Lesen durch den
     * Toolkit-Parser; scheitert das, bleibt der bisherige MT940-Rückfall.
     */
    private static function isMt942(string $content): bool {
        try {
            foreach (Mt942DocumentParser::parseMultiple($content) as $document) {
                return $document instanceof Mt942Document;
            }
        } catch (Throwable) {
        }

        return false;
    }

    /**
     * @throws BankImportException
     */
    private static function isoFormat(string $content): BankStatementFormat {
        $type = BankFormatDetector::detectIsoType($content);

        return match ($type) {
            CamtType::CAMT053 => BankStatementFormat::Camt053,
            CamtType::CAMT052 => BankStatementFormat::Camt052,
            CamtType::CAMT054 => BankStatementFormat::Camt054,
            PainType::PAIN_001 => BankStatementFormat::Pain001,
            PainType::PAIN_008 => BankStatementFormat::Pain008,
            default => throw new BankImportException(
                'unsupportedFormat',
                (string) __('bank.import.error.unsupported_format', ['format' => strtoupper($type->value ?? 'XML')]),
                ['format' => $type?->value],
            ),
        };
    }

    /**
     * Parst eine Bankdatei in einen oder mehrere Auszüge (Multi-Statement-Datei).
     *
     * @return list<NormalizedStatement>
     *
     * @throws BankImportException
     */
    public function parse(string $content, BankStatementFormat $format): array {
        FinancialFormatsSupport::ensureAvailable();

        try {
            return match ($format) {
                BankStatementFormat::Camt053 => $this->parseCamt($content),
                BankStatementFormat::Camt052, BankStatementFormat::Camt054 => $this->parseCamtNotification($content, $format),
                BankStatementFormat::Mt940 => $this->parseMt940($content),
                BankStatementFormat::Mt942 => $this->parseMt942($content),
                BankStatementFormat::Ofx => $this->parseOfx($content),
                BankStatementFormat::Qif => $this->parseQif($content),
                BankStatementFormat::Qxf => $this->parseQxf($content),
                BankStatementFormat::Pain001 => $this->parsePain001($content),
                BankStatementFormat::Pain008 => $this->parsePain008($content),
            };
        } catch (BankImportException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new BankImportException('parseFailed', $e->getMessage(), ['format' => $format->value]);
        }
    }

    /**
     * @return list<NormalizedStatement>
     */
    private function parseCamt(string $content): array {
        /** @var list<Camt053Document> $documents */
        $documents = CamtParser::parseCamt053All($content);
        $statements = [];

        foreach ($documents as $document) {
            $opening = $document->getOpeningBalance();
            $closing = $document->getClosingBalance();
            $transactions = [];
            $line = 0;

            foreach ($document->getEntries() as $entry) {
                /** @var Camt053Transaction $entry */
                $reference = $entry->getReference();
                $purpose = $entry->getPurpose();
                $refs = ReferenceExtractor::extract($purpose, $reference->getEndToEndId());

                $transactions[] = new NormalizedTransaction(
                    lineIndex: $line++,
                    bookingDate: $this->dateString($entry->getBookingDate()),
                    valutaDate: $this->nullableDateString($entry->getValutaDate()),
                    amount: round($entry->getAmount()->toFloat(), 2),
                    direction: TransactionDirection::fromCreditDebit($entry->getCreditDebit()),
                    currency: $entry->getCurrency()->value,
                    endToEndId: $reference->getEndToEndId(),
                    mandateRef: $reference->getMandateId(),
                    counterpartyName: $entry->getCounterpartyName(),
                    counterpartyIban: $entry->getCounterpartyIban(),
                    purpose: $purpose,
                    extractedRefs: $refs,
                    // Eine Rückgabe ohne genannten Grund (RtrInf ohne Rsn) bliebe sonst unerkannt.
                    isReversal: $entry->isReversal() || ($entry->isReturn() && $entry->getReturnReasonCode() === null),
                    returnReason: $entry->getReturnReasonCode(),
                    details: $this->camtTransactionDetails($entry),
                    creditorIdentifier: $this->creditorIdentifier($reference->getCreditorId()),
                );
            }

            $statements[] = new NormalizedStatement(
                format: BankStatementFormat::Camt053,
                accountIban: $document->getAccountIban() !== '' ? $document->getAccountIban() : null,
                openingBalance: $opening !== null ? round($opening->getSignedAmount()->toFloat(), 2) : null,
                closingBalance: $closing !== null ? round($closing->getSignedAmount()->toFloat(), 2) : null,
                periodFrom: $opening !== null ? $this->dateString($opening->getDate()) : null,
                periodTo: $closing !== null ? $this->dateString($closing->getDate()) : null,
                transactions: $transactions,
            );
        }

        if ($statements === []) {
            throw new BankImportException('emptyStatement', (string) __('bank.import.error.empty'), []);
        }

        return $statements;
    }

    /**
     * CAMT.052 (Tagesauszug) und CAMT.054 (Umsatzmeldung, MVP-1274): vorläufige
     * Umsätze ohne verbindliche Salden; den Zeitraum setzt der Import aus den
     * Buchungstagen. Den Zweck trägt CAMT.052 oft nur in RmtInf.
     *
     * @return list<NormalizedStatement>
     */
    private function parseCamtNotification(string $content, BankStatementFormat $format): array {
        $documents = $format === BankStatementFormat::Camt052
            ? CamtParser::parseCamt052All($content)
            : CamtParser::parseCamt054All($content);
        $statements = [];

        foreach ($documents as $document) {
            $transactions = [];
            $line = 0;

            foreach ($document->getEntries() as $entry) {
                /** @var Camt052Transaction|Camt054Transaction $entry */
                if ($entry instanceof Camt054Transaction) {
                    $endToEnd = $this->nullableRef($entry->getEndToEndId());
                    $mandate = $this->nullableRef($entry->getFirstTransactionDetail()?->getMandateId());
                    $creditor = $this->creditorIdentifier($entry->getFirstTransactionDetail()?->getCreditorId());
                    $purpose = $entry->getRemittanceInfo();
                } else {
                    $endToEnd = $this->nullableRef($entry->getReference()?->getEndToEndId());
                    $mandate = $this->nullableRef($entry->getReference()?->getMandateId());
                    $creditor = $this->creditorIdentifier($entry->getReference()?->getCreditorId());
                    $purpose = $entry->getPurpose() ?: $entry->getRemittanceInfo();
                }

                $transactions[] = new NormalizedTransaction(
                    lineIndex: $line++,
                    bookingDate: $this->dateString($entry->getBookingDate()),
                    valutaDate: $this->nullableDateString($entry->getValutaDate()),
                    amount: round($entry->getAmount()->toFloat(), 2),
                    direction: TransactionDirection::fromCreditDebit($entry->getCreditDebit()),
                    currency: $entry->getCurrency()->value,
                    endToEndId: $endToEnd,
                    mandateRef: $mandate,
                    counterpartyName: $entry->getCounterpartyName(),
                    counterpartyIban: $entry->getCounterpartyIban(),
                    purpose: $purpose,
                    extractedRefs: ReferenceExtractor::extract($purpose, $endToEnd),
                    // Eine Rückgabe ohne genannten Grund (RtrInf ohne Rsn) bliebe sonst unerkannt.
                    isReversal: $entry->isReversal() || ($entry->isReturn() && $entry->getReturnReasonCode() === null),
                    returnReason: $entry->getReturnReasonCode(),
                    creditorIdentifier: $creditor,
                );
            }

            $statements[] = new NormalizedStatement(
                format: $format,
                accountIban: $document->getAccountIban() !== '' ? $document->getAccountIban() : null,
                openingBalance: null,
                closingBalance: null,
                periodFrom: null,
                periodTo: null,
                transactions: $transactions,
            );
        }

        return $this->requireStatements($statements);
    }

    /**
     * @return list<NormalizedStatement>
     */
    private function parseMt940(string $content): array {
        $statements = [];

        /** @var iterable<Mt940Document> $documents */
        $documents = Mt940DocumentParser::parseMultiple($content);

        foreach ($documents as $document) {
            $opening = $document->getOpeningBalance();
            $closing = $document->getClosingBalance();
            $transactions = [];
            $line = 0;

            foreach ($document->getTransactions() as $tx) {
                /** @var Mt940Transaction $tx */
                $transactions[] = $this->mt9xxTransaction($line++, $tx);
            }

            $statements[] = new NormalizedStatement(
                format: BankStatementFormat::Mt940,
                accountIban: $document->getAccountId() !== '' ? $document->getAccountId() : null,
                openingBalance: round($opening->getSignedAmount()->toFloat(), 2),
                closingBalance: round($closing->getSignedAmount()->toFloat(), 2),
                periodFrom: $this->dateString($opening->getDate()),
                periodTo: $this->dateString($closing->getDate()),
                transactions: $transactions,
            );
        }

        if ($statements === []) {
            throw new BankImportException('emptyStatement', (string) __('bank.import.error.empty'), []);
        }

        return $statements;
    }

    /**
     * MT942 (Zwischenmeldung, MVP-1275): vorläufige Umsätze ohne Salden wie
     * CAMT.052; den Zeitraum setzt der Import aus den Buchungstagen.
     *
     * @return list<NormalizedStatement>
     */
    private function parseMt942(string $content): array {
        $statements = [];

        foreach (Mt942DocumentParser::parseMultiple($content) as $document) {
            /** @var Mt942Document $document */
            $transactions = [];
            $line = 0;
            foreach ($document->getTransactions() as $tx) {
                /** @var Mt942Transaction $tx */
                $transactions[] = $this->mt9xxTransaction($line++, $tx);
            }

            $statements[] = new NormalizedStatement(
                format: BankStatementFormat::Mt942,
                accountIban: $document->getAccountId() !== '' ? $document->getAccountId() : null,
                openingBalance: null,
                closingBalance: null,
                periodFrom: null,
                periodTo: null,
                transactions: $transactions,
            );
        }

        return $this->requireStatements($statements);
    }

    /** Buchung aus :61:/:86: — MT940 und MT942 teilen die Feldauswertung im Toolkit. */
    private function mt9xxTransaction(int $line, Mt940Transaction|Mt942Transaction $tx): NormalizedTransaction {
        $purposeObject = $tx->getPurposeObject();
        $purposeRaw = $tx->getPurposeRaw();
        $endToEnd = $purposeObject?->getEndToEndReference();

        return new NormalizedTransaction(
            lineIndex: $line,
            bookingDate: $this->dateString($tx->getBookingDate()),
            valutaDate: $this->nullableDateString($tx->getValutaDate()),
            amount: round($tx->getAmount()->toFloat(), 2),
            direction: TransactionDirection::fromCreditDebit($tx->getCreditDebit()),
            currency: $tx->getCurrency()->value,
            endToEndId: $endToEnd,
            mandateRef: $purposeObject?->getMandateReference(),
            counterpartyName: $this->mt940Counterparty($tx, $purposeObject),
            counterpartyIban: $purposeObject?->getBeneficiaryAccount(),
            purpose: $purposeRaw,
            extractedRefs: ReferenceExtractor::extract($purposeRaw, $endToEnd),
            isReversal: $tx->isReversal(),
            returnReason: $purposeObject?->getReturnReason(),
            creditorIdentifier: $this->creditorIdentifier($purposeObject?->getCreditorId()),
        );
    }

    /**
     * OFX 1.x (SGML) / 2.x (XML): je Statement ein Auszug. OFX liefert nur den
     * Schlusssaldo (LEDGERBAL) — die Saldenkette bleibt „unvollständig".
     * Korrektur-Transaktionen (CORRECTACTION) werden als Reversal markiert.
     *
     * @return list<NormalizedStatement>
     */
    private function parseOfx(string $content): array {
        $document = OfxDocumentParser::parse($content);
        $statements = [];

        foreach ($document->getStatements() as $statement) {
            /** @var OfxStatement $statement */
            $transactions = [];
            $line = 0;

            foreach ($statement->getTransactions() as $tx) {
                /** @var OfxTransaction $tx */
                $purpose = trim((string) $tx->getFullDescription());
                $refs = ReferenceExtractor::extract($purpose, $tx->getReferenceNumber(), $tx->getCheckNumber());

                $transactions[] = new NormalizedTransaction(
                    lineIndex: $line++,
                    bookingDate: $this->dateString($tx->getPostedDate()),
                    valutaDate: null,
                    amount: round($tx->getAbsoluteAmount()->toFloat(), 2),
                    direction: TransactionDirection::fromCreditDebit($tx->getCreditDebit()),
                    currency: $tx->getCurrency() ?? $statement->getCurrency(),
                    endToEndId: $tx->getReferenceNumber(),
                    mandateRef: null,
                    counterpartyName: $tx->getName() ?: $tx->getPayee()?->getName(),
                    counterpartyIban: null,
                    purpose: $purpose !== '' ? $purpose : null,
                    extractedRefs: $refs,
                    isReversal: $tx->isCorrection(),
                );
            }

            $ledger = $statement->getLedgerBalance();

            $statements[] = new NormalizedStatement(
                format: BankStatementFormat::Ofx,
                accountIban: null, // OFX führt Kontonummern, keine IBAN.
                openingBalance: null,
                closingBalance: $ledger !== null ? round($ledger->getAmount()->toFloat(), 2) : null,
                periodFrom: $this->dateString($statement->getStartDate()),
                periodTo: $this->dateString($statement->getEndDate()),
                transactions: $transactions,
            );
        }

        return $this->requireStatements($statements);
    }

    /**
     * QIF: ein Auszug je Konto der Datei, keine Salden. Das Format nennt keine
     * Währung; der Leser verlangt sie seit php-financial-formats 2.0 vom
     * Aufrufer. Konten trennt er ab 2.6, davor bleibt es ein Auszug je Datei.
     *
     * @return list<NormalizedStatement>
     */
    private function parseQif(string $content): array {
        $document = QifDocumentParser::parse($content, null, CurrencyCode::from(self::FALLBACK_CURRENCY));
        /** @var list<QifDocument> $accounts */
        $accounts = $document instanceof QifDocument && method_exists($document, 'getAccountDocuments') ? $document->getAccountDocuments() : [$document];
        $statements = [];

        foreach ($accounts as $account) {
            $transactions = [];
            $line = 0;

            foreach ($account->getTransactions() as $tx) {
                /** @var QifTransaction $tx */
                $transactions[] = $this->quickenTransaction(
                    $line++,
                    $this->dateString($tx->getDate()),
                    round($tx->getAbsoluteAmount()->toFloat(), 2),
                    TransactionDirection::fromCreditDebit($tx->getCreditDebit()),
                    $tx->getPayee(),
                    $tx->getMemo(),
                    $tx->getCheckNumber(),
                    null,
                );
            }

            // Ein Depotkonto führt nur Wertpapierbuchungen — kein Bankauszug.
            if ($transactions === [] && count($accounts) > 1) {
                continue;
            }

            $statements[] = new NormalizedStatement(
                format: BankStatementFormat::Qif,
                accountIban: null,
                openingBalance: null,
                closingBalance: null,
                periodFrom: null,
                periodTo: null,
                transactions: $transactions,
            );
        }

        return $this->requireStatements($statements);
    }

    /**
     * QXF (XML-Schwester von QIF): alle Konten der Datei in einem Auszug. Nennt
     * ein Konto keine Währung (CURRENCY), gilt {@see self::FALLBACK_CURRENCY}.
     *
     * @return list<NormalizedStatement>
     */
    private function parseQxf(string $content): array {
        $document = QxfDocumentParser::parse($content, CurrencyCode::from(self::FALLBACK_CURRENCY));
        $transactions = [];
        $line = 0;

        foreach ($document->getAllTransactions() as $tx) {
            /** @var QxfTransaction $tx */
            $transactions[] = $this->quickenTransaction(
                $line++,
                $this->dateString($tx->getDate()),
                round($tx->getAbsoluteAmount()->toFloat(), 2),
                TransactionDirection::fromCreditDebit($tx->getCreditDebit()),
                $tx->getPayee(),
                $tx->getMemo(),
                $tx->getCheckNumber(),
                $tx->getReferenceNumber(),
                $tx->getAmount()->getCurrency()->value,
            );
        }

        return $this->requireStatements([new NormalizedStatement(
            format: BankStatementFormat::Qxf,
            accountIban: null,
            openingBalance: null,
            closingBalance: null,
            periodFrom: null,
            periodTo: null,
            transactions: $transactions,
        )]);
    }

    /**
     * PAIN.001 (Überweisungsaufträge): eigene ausgehende Zahlungen als
     * angekündigte Debit-Umsätze (Buchungsdatum = gewünschtes Ausführungsdatum,
     * keine Salden). Gegenpartei = Zahlungsempfänger (Creditor).
     *
     * @return list<NormalizedStatement>
     */
    private function parsePain001(string $content): array {
        /** @var Pain001Document $document */
        $document = PainParser::fromXml001($content);
        $transactions = [];
        $line = 0;
        $accountIban = null;

        foreach ($document->getPaymentInstructions() as $instruction) {
            $accountIban ??= $instruction->getDebtorAccount()->getIban();
            $bookingDate = $this->dateString($instruction->getRequestedExecutionDate());

            foreach ($instruction->getTransactions() as $tx) {
                $remittance = $tx->getRemittanceInformation();
                $purpose = trim((string) $remittance?->getUnstructuredString());
                $endToEnd = $this->nullableRef($tx->getPaymentId()->getEndToEndId());
                $refs = ReferenceExtractor::extract($purpose, $endToEnd, $remittance?->getCreditorReference());

                $transactions[] = new NormalizedTransaction(
                    lineIndex: $line++,
                    bookingDate: $bookingDate,
                    valutaDate: null,
                    amount: round($tx->getAmount()->toFloat(), 2),
                    direction: TransactionDirection::Debit,
                    currency: $tx->getCurrency()->value,
                    endToEndId: $endToEnd,
                    mandateRef: null,
                    counterpartyName: $tx->getCreditor()->getName(),
                    counterpartyIban: $tx->getCreditorAccount()?->getIban(),
                    purpose: $purpose !== '' ? $purpose : null,
                    extractedRefs: $refs,
                    isReversal: false,
                );
            }
        }

        return $this->requireStatements([new NormalizedStatement(
            format: BankStatementFormat::Pain001,
            accountIban: $accountIban,
            openingBalance: null,
            closingBalance: null,
            periodFrom: null,
            periodTo: null,
            transactions: $transactions,
        )]);
    }

    /**
     * PAIN.008 (Lastschriftaufträge): eigene Einzüge als angekündigte
     * Credit-Umsätze (Buchungsdatum = gewünschtes Fälligkeitsdatum, keine
     * Salden). Gegenpartei = Zahlungspflichtiger (Debtor), inkl. Mandat.
     *
     * @return list<NormalizedStatement>
     */
    private function parsePain008(string $content): array {
        /** @var Pain008Document $document */
        $document = PainParser::fromXml008($content);
        $transactions = [];
        $line = 0;
        $accountIban = null;

        foreach ($document->getPaymentInstructions() as $instruction) {
            $accountIban ??= $instruction->getCreditorAccount()->getIban();
            $bookingDate = $this->dateString($instruction->getRequestedCollectionDate());

            foreach ($instruction->getTransactions() as $tx) {
                $remittance = $tx->getRemittanceInformation();
                $purpose = trim((string) $remittance?->getUnstructuredString());
                $endToEnd = $this->nullableRef($tx->getPaymentId()->getEndToEndId());
                $refs = ReferenceExtractor::extract($purpose, $endToEnd, $remittance?->getCreditorReference());

                $transactions[] = new NormalizedTransaction(
                    lineIndex: $line++,
                    bookingDate: $bookingDate,
                    valutaDate: null,
                    amount: round($tx->getAmount()->toFloat(), 2),
                    direction: TransactionDirection::Credit,
                    currency: $tx->getCurrency()->value,
                    endToEndId: $endToEnd,
                    mandateRef: $this->nullableRef($tx->getMandateInfo()->getMandateId()),
                    counterpartyName: $tx->getDebtor()->getName(),
                    counterpartyIban: $tx->getDebtorAccount()->getIban(),
                    purpose: $purpose !== '' ? $purpose : null,
                    extractedRefs: $refs,
                    isReversal: false,
                );
            }
        }

        return $this->requireStatements([new NormalizedStatement(
            format: BankStatementFormat::Pain008,
            accountIban: $accountIban,
            openingBalance: null,
            closingBalance: null,
            periodFrom: null,
            periodTo: null,
            transactions: $transactions,
        )]);
    }

    /**
     * Gemeinsames Mapping der Quicken-Formate (QIF/QXF) — keine Währung im
     * Format, daher {@see self::FALLBACK_CURRENCY}.
     */
    private function quickenTransaction(
        int $line,
        string $bookingDate,
        float $amount,
        TransactionDirection $direction,
        ?string $payee,
        ?string $memo,
        ?string $checkNumber,
        ?string $referenceNumber,
        string $currency = self::FALLBACK_CURRENCY,
    ): NormalizedTransaction {
        $purpose = trim((string) $memo);
        $refs = ReferenceExtractor::extract($purpose, $payee, $checkNumber, $referenceNumber);

        return new NormalizedTransaction(
            lineIndex: $line,
            bookingDate: $bookingDate,
            valutaDate: null,
            amount: $amount,
            direction: $direction,
            currency: $currency,
            endToEndId: $this->nullableRef($referenceNumber),
            mandateRef: null,
            counterpartyName: $payee,
            counterpartyIban: null,
            purpose: $purpose !== '' ? $purpose : null,
            extractedRefs: $refs,
            isReversal: false,
        );
    }

    /**
     * Einzeltransaktionen einer CAMT-Sammelbuchung (Toolkit-Folgepaket 2):
     * NUR wenn die Buchung mehrere TxDtls trägt, wird die Detail-Liste
     * mitgeführt — bei genau einem TxDtls bleibt das Verhalten byte-identisch
     * zum Bestand (Einzelwert-Accessors decken das erste TxDtls bereits ab).
     * Nennt die Bank keine Einzelbeträge (bei Sammlern zulässig), bleibt es
     * ebenfalls bei der einen Buchung: ohne Beträge gibt es nichts aufzuteilen.
     *
     * @return list<NormalizedTransactionDetail>
     */
    private function camtTransactionDetails(Camt053Transaction $entry): array {
        if (! $entry->hasMultipleTransactionDetails()) {
            return [];
        }

        $details = [];
        foreach ($entry->getTransactionDetails() as $detail) {
            $amount = $detail->getSignedAmount();
            if ($amount === null) {
                return [];
            }
            $details[] = new NormalizedTransactionDetail(
                signedAmount: round($amount->toFloat(), 2),
                endToEndId: $this->nullableRef($detail->getEndToEndId()),
                mandateRef: $this->nullableRef($detail->getMandateId()),
                counterpartyName: $detail->getCounterpartyName(),
                counterpartyIban: $detail->getCounterpartyIban(),
                purpose: $detail->getRemittanceInfo(),
                returnReason: $detail->getReturnReasonCode(),
                isReturn: $detail->isReturn(),
                creditorIdentifier: $this->creditorIdentifier($detail->getCreditorId()),
            );
        }

        return $details;
    }

    /**
     * @param  list<NormalizedStatement>  $statements
     * @return list<NormalizedStatement>
     *
     * @throws BankImportException wenn kein Auszug bzw. kein Umsatz vorhanden ist.
     */
    private function requireStatements(array $statements): array {
        $hasTransactions = false;
        foreach ($statements as $statement) {
            if ($statement->transactions !== []) {
                $hasTransactions = true;
                break;
            }
        }

        if ($statements === [] || ! $hasTransactions) {
            throw new BankImportException('emptyStatement', (string) __('bank.import.error.empty'), []);
        }

        return $statements;
    }

    /**
     * Gläubiger-ID nur, wenn sie eine ist (Feature 207): Der Parser liefert
     * ersatzweise die strukturierte Gläubigerreferenz (RF…) — die wäre ein
     * falsches Merkmal für die Kontierungshilfe.
     */
    private function creditorIdentifier(?string $value): ?string {
        return CreditorIdentifier::tryFrom($this->nullableRef($value))?->getValue();
    }

    private function nullableRef(?string $value): ?string {
        $value = trim((string) $value);

        // "NOTPROVIDED" ist der ISO-20022-Platzhalter für „keine Referenz".
        return $value !== '' && strcasecmp($value, 'NOTPROVIDED') !== 0 ? $value : null;
    }

    /**
     * Gegenparteiname aus dem MT940-Verwendungszweck. Bei Gutschriften ist die
     * Gegenpartei der Zahler (Auftraggeber), bei Lastschriften der Empfänger.
     */
    private function mt940Counterparty(Mt940Transaction|Mt942Transaction $tx, ?Mt940Purpose $purpose): ?string {
        if ($purpose === null) {
            return null;
        }

        $candidates = $tx->isCredit()
            ? [$purpose->getPayerName(), $purpose->getOrderingPartyName()]
            : [$purpose->getBeneficiaryName(), $purpose->getPayerName()];

        foreach ($candidates as $candidate) {
            $name = trim((string) $candidate);
            if ($name !== '') {
                return $name;
            }
        }

        return null;
    }

    private function dateString(DateTimeInterface $date): string {
        return $date->format('Y-m-d');
    }

    private function nullableDateString(?DateTimeInterface $date): ?string {
        return $date?->format('Y-m-d');
    }
}
