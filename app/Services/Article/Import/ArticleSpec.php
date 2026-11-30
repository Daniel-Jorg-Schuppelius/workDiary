<?php
/*
 * Created on   : Tue Jun 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ArticleSpec.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Article\Import;

use App\Enums\Article\{ArticleStatus, ArticleType};
use App\Enums\Import\{ImportEntity, ImportErrorCode};
use App\Enums\Invoicing\PlaceOfSupplyKind;
use App\Models\Article\Article;
use App\Models\Integration\ExternalReferenceAlias;
use App\Models\Platform\Organization;
use App\Services\Import\{ImportOutcome, InboxFirstSpec, ValidationIssue};
use App\Services\Import\Specs\AbstractEntitySpec;
use App\Services\Import\Specs\Concerns\DedupsAndStages;
use App\Services\Integration\Profiles\ArticleMatchProfile;
use App\Services\Numbering\NumberAuthority;
use CommonToolkit\Enums\CurrencyCode;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * CSV-Spezifikation für den Artikelstamm-Import (Basis-Artikel; Varianten/
 * Einheiten bleiben außen vor).
 *
 * Fachliche Schlüssel zur Idempotenz: `number` (Artikelnummer) und `gtin`, beide
 * je Mandant eindeutig. Reimport mit abweichender Nummer dedupliziert über den
 * gemeinsamen {@see EntityMatcher} (number/gtin), erzeugt also keine Dublette.
 */
class ArticleSpec extends AbstractEntitySpec implements InboxFirstSpec {
    use DedupsAndStages {
        applyMatch as private fillMatch;
    }

    /** Führt eine Warenwirtschaft die Artikelnummern (MVP-1855), bleiben Nummer und GTIN des Treffers stehen. */
    private bool $numbersLocked = false;

    /** @var list<string> Spalten der laufenden Zeile, deren abweichender Wert deshalb nicht übernommen wurde. */
    private array $keptNumberFields = [];

    public function entity(): ImportEntity {
        return ImportEntity::Articles;
    }

    public function columns(): array {
        return [
            'number',
            'gtin',
            'name',
            'description',
            'type',
            'base_unit',
            'tax_class',
            // Leistungsort einer Leistung (MVP-1688): general, catalog, property; leer = Vorgabe der Organisation.
            'place_of_supply_kind',
            'status',
            'stockable',
            'purchasable',
            'sellable',
            'manufacturable',
            'default_purchase_price',
            'default_sale_price',
            'currency',
            'external_id',
        ];
    }

    public function requiredColumns(): array {
        return ['name'];
    }

    public function headerAliases(): array {
        return [
            'artikelnummer' => 'number',
            'fremd-id' => 'external_id',
            'fremdid' => 'external_id',
            'externe-id' => 'external_id',
            'quell-id' => 'external_id',
            'nummer' => 'number',
            'ean' => 'gtin',
            'artikel' => 'name',
            'bezeichnung' => 'name',
            'beschreibung' => 'description',
            'typ' => 'type',
            'einheit' => 'base_unit',
            'basiseinheit' => 'base_unit',
            'steuerklasse' => 'tax_class',
            'leistungsort' => 'place_of_supply_kind',
            'lagerführung' => 'stockable',
            'lagerfuehrung' => 'stockable',
            'einkaufspreis' => 'default_purchase_price',
            'verkaufspreis' => 'default_sale_price',
            'währung' => 'currency',
            'waehrung' => 'currency',
        ];
    }

    public function normalize(array $row): array {
        $out = [];
        foreach ($this->columns() as $col) {
            $raw = $row[$col] ?? null;
            $out[$col] = match ($col) {
                'stockable', 'purchasable', 'sellable', 'manufacturable' => $raw === null || $raw === '' ? null : (bool) StringHelper::parseBool($raw),
                'default_purchase_price', 'default_sale_price' => $this->decimal($this->trimmedString($raw)),
                'currency' => $this->upperOrNull($this->trimmedString($raw)),
                'type', 'status', 'place_of_supply_kind' => $this->lowerOrNull($this->trimmedString($raw)),
                default => $this->trimmedString($raw),
            };
        }

        return $out;
    }

    public function validateRow(array $row, Organization $organization): array {
        $issues = [];

        if (($row['name'] ?? null) === null) {
            $issues[] = $this->requiredIssue('name');
        } elseif (mb_strlen((string) $row['name']) > 255) {
            $issues[] = $this->tooLongIssue('name', 255);
        }

        if (! empty($row['type']) && ArticleType::tryFrom((string) $row['type']) === null) {
            $issues[] = $this->formatIssue('type', (string) __('import.error.format.enum'));
        }
        if (! empty($row['status']) && ArticleStatus::tryFrom((string) $row['status']) === null) {
            $issues[] = $this->formatIssue('status', (string) __('import.error.format.enum'));
        }
        if (! empty($row['place_of_supply_kind']) && PlaceOfSupplyKind::tryFrom((string) $row['place_of_supply_kind']) === null) {
            $issues[] = $this->formatIssue('place_of_supply_kind', (string) __('import.error.format.enum'));
        }

        foreach (['number' => 64, 'gtin' => 14, 'base_unit' => 20] as $f => $max) {
            if (! empty($row[$f]) && mb_strlen((string) $row[$f]) > $max) {
                $issues[] = $this->tooLongIssue($f, $max);
            }
        }

        if (! empty($row['currency']) && CurrencyCode::tryFrom((string) $row['currency']) === null) {
            $issues[] = $this->formatIssue('currency', (string) __('import.error.format.currency'));
        }

        return $issues;
    }

    public function upsert(array $row, Organization $organization): array {
        return $this->run($row, $organization, false);
    }

    public function upsertOrStage(array $row, Organization $organization): array {
        return $this->run($row, $organization, true);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{0: ImportOutcome, 1: ?ValidationIssue}
     */
    private function run(array $row, Organization $organization, bool $inboxFirst): array {
        $this->numbersLocked = false;
        $this->keptNumberFields = [];
        try {
            $payload = $this->payload($row, $organization);
            $profile = app(ArticleMatchProfile::class);
            $lockedBy = app(NumberAuthority::class)->articleNumbersLockedBy($organization);
            if ($lockedBy !== null) {
                // Neue Artikel bringt der Abgleich des Programms; eine frei gewählte Nummer legte eine Dublette daneben.
                if ($this->carriesNumber($payload) && ! $this->knowsArticle($organization, $payload, $profile)) {
                    return [ImportOutcome::Failed, new ValidationIssue(ImportErrorCode::Blocked, 'number', (string) __('import.error.article_numbers.create', ['program' => $lockedBy]))];
                }
                $this->numbersLocked = true;
            }

            $result = $this->resolveImport($organization, $payload, $profile, $this->entity()->value, $inboxFirst);
            $kept = $this->keptNumberFields();
            if ($kept === []) {
                return $result;
            }

            return [$result[0], new ValidationIssue(ImportErrorCode::Blocked, $kept[0], (string) __('import.error.article_numbers.kept', [
                'program' => $lockedBy,
                'columns' => implode(', ', $kept),
            ]))];
        } catch (Throwable $e) {
            return [ImportOutcome::Failed, new ValidationIssue(ImportErrorCode::Persist, null, $e->getMessage())];
        } finally {
            $this->numbersLocked = false;
        }
    }

    /**
     * Über Nummer und GTIN wird weiter gesucht; geschrieben werden sie bei
     * fremder Nummernhoheit nicht.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function applyMatch(Model $model, array $payload, bool $matchedByNumber): void {
        if ($this->numbersLocked) {
            foreach (['number', 'gtin'] as $field) {
                if (! array_key_exists($field, $payload)) {
                    continue;
                }
                if ((string) $payload[$field] !== (string) $model->getAttribute($field)) {
                    $this->keptNumberFields[] = $field;
                }
                unset($payload[$field]);
            }
        }
        $this->fillMatch($model, $payload, $matchedByNumber);
    }

    /**
     * Von {@see applyMatch()} während des Imports der Zeile gefüllt.
     *
     * @return list<string>
     */
    private function keptNumberFields(): array {
        return $this->keptNumberFields;
    }

    /** @param  array<string, mixed>  $payload */
    private function carriesNumber(array $payload): bool {
        return trim((string) ($payload['number'] ?? '')) !== '' || trim((string) ($payload['gtin'] ?? '')) !== '';
    }

    /**
     * Gibt es den Artikel der Zeile schon — über Fremd-ID, deren Alias, Nummer
     * oder GTIN, wie {@see resolveImport()} ihn findet?
     *
     * @param  array<string, mixed>  $payload
     */
    private function knowsArticle(Organization $organization, array $payload, ArticleMatchProfile $profile): bool {
        $externalId = $this->pullExternalId($payload);
        if ($externalId !== null) {
            $type = $this->entity()->value;
            if ($this->resolveByExternalId($organization, $externalId, $profile->targetType(), $type) instanceof Model
                || ExternalReferenceAlias::resolveModel($organization->id, self::CSV_PLUGIN, $type, $externalId) instanceof Article) {
                return true;
            }
        }

        return $this->dedupMatch($organization, $payload, $profile)[0] instanceof Model;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function payload(array $row, Organization $organization): array {
        $payload = array_filter($row, static fn($v): bool => $v !== null);
        $payload['organization_id'] = $organization->id;
        $payload['currency'] ??= 'EUR';

        return $payload;
    }
}
