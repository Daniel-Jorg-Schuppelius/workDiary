<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingInvoiceRequirements.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\Requirements;

use App\Enums\Document\DocumentTextFailure;
use App\Enums\Invoicing\IncomingInvoiceRecognition;
use App\Exceptions\DocumentTextUnavailableException;
use App\Jobs\Invoicing\CheckIncomingInvoiceRequirementsJob;
use App\Models\Document\DocumentVersionText;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Platform\Organization;
use App\Services\Document\DocumentTextExtractor;
use App\Services\Invoicing\EInvoice\XRechnungGenerator;
use App\Services\Invoicing\InvoicePdfImportService;

/**
 * Prüfliste der Pflichtangaben am Rechnungseingang (Feature 208, MVP-2079).
 *
 * Beim Eingang aus dem Text, den die Erkennung ohnehin gelesen hat; fehlt er
 * oder gilt die Liste für eine frühere Dokumentfassung, in der
 * Medien-Warteschlange aus dem Text des DMS ({@see DocumentTextExtractor},
 * mit dessen Grenzen für Größe und OCR-Seiten). Gespeichert in
 * `incoming_einvoices.requirements_check`; die Anzeige braucht keine OCR.
 * Ein Hinweis, nie eine Sperre.
 */
final class IncomingInvoiceRequirements {
    /** Übergabe von der Erkennung an die Ablage; landet nie in `summary`. */
    public const string SUMMARY_KEY = 'requirements_check';

    public const int VERSION = 1;

    public const string CHECKED = 'checked';

    public const string PENDING = 'pending';

    public const string NO_TEXT = 'no_text';

    public const string FAILED = 'failed';

    public const string SOURCE_INTAKE = 'intake';

    public const string SOURCE_DOCUMENT = 'document';

    public function __construct(
        private readonly XRechnungGenerator $seller,
        private readonly InvoicePdfImportService $import,
        private readonly DocumentTextExtractor $extractor,
    ) {}

    /**
     * @param  array<string, mixed>  $fields  {@see fieldsOf()}
     * @return array<string, mixed>
     */
    public function fromText(?Organization $organization, string $text, array $fields, string $source): array {
        if (trim($text) === '') {
            return self::state(self::NO_TEXT, $source);
        }

        return [
            ...self::state(self::CHECKED, $source),
            ...InvoiceRequirementsCheck::analyze($text, $fields, $this->seller->sellerDataFor($organization)),
        ];
    }

    /**
     * Felder aus einem Ergebnis von {@see InvoicePdfImportService::extract()} bzw. `analyzeText()`.
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    public static function fieldsOf(array $result): array {
        return [
            'number' => $result['number'] ?? null,
            'issued_on' => $result['issued_on'] ?? null,
            'net' => $result['net'] ?? null,
            'tax' => $result['tax'] ?? null,
            'gross' => $result['gross'] ?? null,
            'tax_rate' => $result['tax_rate'] ?? null,
            'currency' => $result['currency'] ?? null,
            'tax_breakdown' => array_values((array) ($result['tax_breakdown'] ?? [])),
            'lines' => count((array) ($result['lines'] ?? [])),
            'number_hint' => $result['number_hint'] ?? null,
            'ai' => array_map('strval', array_keys((array) ($result['ai']['fields'] ?? []))),
        ];
    }

    /** PDF oder Bild ohne strukturierte Daten — eine E-Rechnung prüft die Validierung. */
    public static function applies(IncomingEInvoice $incoming): bool {
        if ($incoming->recognition === IncomingInvoiceRecognition::Structured || $incoming->isSplitBundle()) {
            return false;
        }
        $mime = mb_strtolower((string) $incoming->document?->currentVersion?->mime);

        return str_contains($mime, 'pdf') || str_starts_with($mime, 'image/');
    }

    /** Gilt die gespeicherte Liste für eine frühere Fassung des Dokuments? */
    public static function isStale(IncomingEInvoice $incoming): bool {
        $check = (array) $incoming->requirements_check;
        $current = $incoming->document?->current_version_id;

        return $check !== [] && $current !== null && (int) ($check['document_version_id'] ?? 0) !== (int) $current;
    }

    /** Neue Dokumentfassung: Liste neu erstellen lassen (einmal je Fassung). */
    public function refreshIfStale(IncomingEInvoice $incoming): void {
        if (self::isStale($incoming) && self::applies($incoming)) {
            $this->queue($incoming);
        }
    }

    public function queue(IncomingEInvoice $incoming): void {
        $this->store($incoming, self::state(self::PENDING, self::SOURCE_DOCUMENT), $incoming->document?->current_version_id);
        CheckIncomingInvoiceRequirementsJob::dispatch((int) $incoming->id, (int) $incoming->organization_id);
    }

    /** Lauf in der Medien-Warteschlange: Text des DMS, sonst neu lesen. */
    public function run(IncomingEInvoice $incoming): void {
        $version = $incoming->document?->currentVersion;
        if ($version === null || ! self::applies($incoming)) {
            $this->store($incoming, self::state(self::FAILED, self::SOURCE_DOCUMENT), $version?->id);

            return;
        }
        $stored = DocumentVersionText::query()->where('document_version_id', $version->id)->first();
        try {
            if ($stored?->failure_reason !== null && ! $stored->failure_reason->retryable()) {
                throw new DocumentTextUnavailableException($stored->failure_reason);
            }
            $text = $stored !== null && trim((string) $stored->text) !== '' ? (string) $stored->text : $this->extractor->extract($version);
        } catch (DocumentTextUnavailableException $e) {
            $this->store($incoming, self::state(self::failureState($e->reason), self::SOURCE_DOCUMENT), (int) $version->id);

            return;
        }

        $fields = self::fieldsOf($this->import->analyzeText($text));
        $this->store($incoming, $this->fromText($incoming->organization, $text, $fields, self::SOURCE_DOCUMENT), (int) $version->id);
    }

    public function markFailed(IncomingEInvoice $incoming): void {
        $this->store($incoming, self::state(self::FAILED, self::SOURCE_DOCUMENT), $incoming->document?->current_version_id);
    }

    /** @param  array<string, mixed>  $check */
    private function store(IncomingEInvoice $incoming, array $check, ?int $versionId): void {
        $incoming->forceFill(['requirements_check' => [...$check, 'document_version_id' => $versionId]])->saveQuietly();
    }

    /** Grenzen und Fehlschläge wie im DMS; ein leeres Ergebnis heißt „kein Text“. */
    private static function failureState(DocumentTextFailure $failure): string {
        return match ($failure) {
            DocumentTextFailure::Empty => self::NO_TEXT,
            DocumentTextFailure::VersionMissing => self::FAILED,
            default => $failure->value,
        };
    }

    /** @return array{version: int, state: string, source: string, checked_at: string} */
    private static function state(string $state, string $source): array {
        return ['version' => self::VERSION, 'state' => $state, 'source' => $source, 'checked_at' => now()->toIso8601String()];
    }
}
