<?php
/*
 * Created on   : Mon Jun 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IntegrationResolver.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Integration;

use App\Enums\Integration\{ConflictFieldPolicy, ImportMatchPolicy};
use App\Enums\Integration\IntegrationInboxStatus;
use App\Models\Contracts\ContactDetailsHolder;
use App\Models\Customer\Customer;
use App\Models\Integration\{ExternalReference, ExternalReferenceAlias, IntegrationInboxItem};
use App\Models\Platform\Organization;
use App\Models\Supplier\Supplier;
use App\Services\Integration\Match\{EntityMatcher, MatchProfile};
use App\Services\Stammdaten\{ContactDetailsWriter, ContactPersons};
use BackedEnum;
use CommonToolkit\Enums\HashAlgorithm;
use CommonToolkit\Helper\Data\{CryptoHelper, JsonHelper};
use Illuminate\Database\Eloquent\Model;

/**
 * Der eine Engpass, durch den JEDER Import läuft (CSV-Wizard wie Plugin-Sync).
 * Erzwingt die Inbox-First-Grundregel: ein Remote-Datensatz wird nur dann
 * automatisch verlinkt, wenn er eindeutig zuzuordnen ist; ansonsten entsteht ein
 * Eintrag in der universellen Zuordnungs-Inbox — niemals blind anlegen.
 *
 * Reihenfolge (siehe ../WorkDiary-Architecture/features/053):
 *   1. ExternalReference(external_id) vorhanden → LINK (+ ggf. Conflict-Item)
 *   2. eindeutiger Match → LINK + ExternalReference
 *   3. mehrere/unsichere Kandidaten → AMBIGUOUS-Inbox-Item
 *   4. kein Kandidat & Policy=AutoLinkAndCreate → CREATE + ExternalReference
 *   5. sonst → UNMATCHED-Inbox-Item
 */
class IntegrationResolver {
    public function __construct(
        private readonly EntityMatcher $matcher,
        private readonly ContactDetailsWriter $contactDetails,
    ) {}

    /**
     * @param  string  $pluginId       Quelle: toggl | lexoffice | … | csv-import
     * @param  string  $externalType   client | contact | project | entry | …
     * @param  string|null  $externalId Fremd-ID (null = z. B. CSV ohne stabile ID)
     * @param  array<string, mixed>  $attributes  ins lokale Schema gemappter Wertesatz
     * @param  array<string, mixed>  $rawRemote   Original-Payload (Inbox-Snapshot)
     */
    public function resolve(
        Organization $organization,
        string $pluginId,
        MatchProfile $profile,
        string $externalType,
        ?string $externalId,
        array $attributes,
        array $rawRemote,
        ImportMatchPolicy $policy = ImportMatchPolicy::AutoLinkExactOnly,
        ConflictFieldPolicy $onConflict = ConflictFieldPolicy::ManualReview,
        ?string $source = null,
    ): ResolveOutcome {
        $modelClass = $profile->targetType();
        $morph = (new $modelClass)->getMorphClass();
        $externalId = ($externalId === '' ? null : $externalId);
        $ledFields = $profile->ledFields($organization, $pluginId)['fields'] ?? [];

        // 1. Bereits über ExternalReference verknüpft?
        if ($externalId !== null) {
            $linked = $this->findLinked($organization, $pluginId, $externalType, $morph, $externalId);
            if ($linked instanceof Model) {
                return $this->handleLinked($organization, $profile, $linked, $attributes, $rawRemote,
                    $pluginId, $externalType, $externalId, $morph, $onConflict, $source, $ledFields);
            }
        }

        // 2.–3. Lokalen Match suchen
        $result = $this->matcher->match($organization, $profile, $attributes);

        if ($policy !== ImportMatchPolicy::ManualReview) {
            $exact = $result->uniqueExact();
            if ($exact instanceof Model) {
                $this->writeReference($organization, $pluginId, $externalType, $morph, $externalId, $exact, $rawRemote);

                return ResolveOutcome::linked($exact);
            }
        }

        if ($result->needsHuman() || ($policy === ImportMatchPolicy::ManualReview && ! $result->isEmpty())) {
            return ResolveOutcome::ambiguous($this->stageItem(
                $organization, $pluginId, $source, $profile, $externalType, $externalId,
                $attributes, $rawRemote, IntegrationInboxItem::CASE_AMBIGUOUS, $result->candidates(),
            ));
        }

        // 4. Anlegen nur als bewusstes Opt-in; ein Satz mit fremdgeführten Feldern (Artikelnummer, MVP-1860) geht in die Inbox.
        if ($policy === ImportMatchPolicy::AutoLinkAndCreate && ! $this->carriesAny($attributes, $ledFields)) {
            $created = $profile->create($organization, $attributes);
            $this->writeReference($organization, $pluginId, $externalType, $morph, $externalId, $created, $rawRemote);

            return ResolveOutcome::created($created);
        }

        // 5. Nicht zuordenbar → Inbox
        return ResolveOutcome::staged($this->stageItem(
            $organization, $pluginId, $source, $profile, $externalType, $externalId,
            $attributes, $rawRemote, IntegrationInboxItem::CASE_UNMATCHED, [],
        ));
    }

    private function findLinked(Organization $org, string $pluginId, string $externalType, string $morph, string $externalId): ?Model {
        $ref = ExternalReference::query()
            ->forPlugin($org, $pluginId, $externalType)
            ->where('referenceable_type', $morph)
            ->forExternalId($externalId)
            ->first();

        if ($ref?->referenceable instanceof Model) {
            return $ref->referenceable;
        }

        // Alias-Fallback: per Merge umgeleitete Fremd-ID direkt aufs heutige Ziel.
        $alias = ExternalReferenceAlias::resolveModel($org->id, $pluginId, $externalType, $externalId);

        return $alias instanceof Model && $alias->getMorphClass() === $morph ? $alias : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $rawRemote
     * @param  list<string>  $ledFields
     */
    private function handleLinked(
        Organization $org, MatchProfile $profile, Model $model, array $attributes, array $rawRemote,
        string $pluginId, string $externalType, string $externalId, string $morph,
        ConflictFieldPolicy $onConflict, ?string $source, array $ledFields = [],
    ): ResolveOutcome {
        // Fremdgeführte Felder zählen nicht als Konflikt: übernehmen ließe er sich nie.
        $diff = array_values(array_diff($this->diffFields($model, $attributes), $ledFields));

        if ($diff === []) {
            $this->writeReference($org, $pluginId, $externalType, $morph, $externalId, $model, $rawRemote);

            return ResolveOutcome::linked($model);
        }

        if ($onConflict === ConflictFieldPolicy::RemoteWins) {
            $this->applyRemote($model, $this->onlyKeys($attributes, $diff));
            $this->writeReference($org, $pluginId, $externalType, $morph, $externalId, $model, $rawRemote);

            return ResolveOutcome::linked($model);
        }

        if ($onConflict === ConflictFieldPolicy::LocalWins) {
            $this->writeReference($org, $pluginId, $externalType, $morph, $externalId, $model, $rawRemote);

            return ResolveOutcome::linked($model);
        }

        // ManualReview → conflict-Inbox-Item
        $item = $this->stageItem(
            $org, $pluginId, $source, $profile, $externalType, $externalId,
            $attributes, $rawRemote, IntegrationInboxItem::CASE_CONFLICT, [],
            referenceable: $model,
            localSnapshot: $this->onlyKeys($model->attributesToArray() + $this->shippingFields($model), $diff),
            diffFields: $diff,
        );
        $this->writeReference($org, $pluginId, $externalType, $morph, $externalId, $model, $rawRemote);

        return ResolveOutcome::conflict($item);
    }

    /**
     * Übernimmt den Fremdstand auf den lokalen Datensatz. Kontakt-Inline-Felder
     * (address_…/bank_…) gehen dabei NICHT inline aufs Model, sondern über den
     * {@see ContactDetailsWriter} nach contact_addresses/contact_bank_accounts —
     * F8/Entscheid E6: contact_* ist führend, die Inline-Spalten füllt die
     * Projektion nach ({@see \App\Observers\ContactDetailsProjectionObserver}).
     *
     * @param  array<string, mixed>  $values
     */
    private function applyRemote(Model $model, array $values): void {
        $contactFields = $model instanceof Customer || $model instanceof Supplier
            ? ContactDetailsWriter::pullInline($values)
            : [];

        if ($values !== []) {
            $model->fill($values)->save();
        }

        if ($contactFields !== []) {
            /** @var Customer|Supplier $model */
            $this->contactDetails->writeInline($model, $contactFields);
            $model->refresh(); // Projektion hat die Inline-Spalten frisch gesetzt
        }
    }

    /**
     * Felder, in denen sich der lokale Datensatz vom gemappten Remote-Satz
     * unterscheidet (nur nicht-leere Remote-Werte zählen). Enum-Casts zählen
     * mit ihrem Wert, Listen (contact_persons) als Ganzes. Die Lieferanschrift
     * zählt wie bei der Neuanlage mit (Satellit, MVP-1703).
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function diffFields(Model $model, array $attributes): array {
        $fillable = $model->getFillable();
        $shipping = $this->shippingFields($model);
        $diff = [];
        foreach ($attributes as $field => $value) {
            $isShipping = array_key_exists($field, $shipping);
            if (! $isShipping && ! in_array($field, $fillable, true)) {
                continue;
            }
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            if ($field === 'shipping_country' && is_string($value)) {
                $value = strtoupper(trim($value));
            }
            $local = $isShipping ? $shipping[$field] : $model->getAttribute($field);
            if ($local instanceof BackedEnum) {
                $local = $local->value;
            }
            // Bereiche und Geburtsdatum (MVP-2066/2067) führt nur workDiary; sie sind keine Abweichung.
            if ($field === 'contact_persons' && is_array($local)) {
                $local = array_map(static fn (mixed $entry): mixed => is_array($entry) ? array_diff_key($entry, array_flip(ContactPersons::LOCAL_FIELDS)) : $entry, $local);
            }
            if (is_array($value) || is_array($local)) {
                if ($local != $value) {
                    $diff[] = $field;
                }

                continue;
            }
            if ((string) $local !== (string) $value) {
                $diff[] = $field;
            }
        }

        return $diff;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $fields
     */
    private function carriesAny(array $attributes, array $fields): bool {
        foreach ($fields as $field) {
            if (trim((string) ($attributes[$field] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, ?string> Lieferanschrift unter den Eingabenamen, leer ohne Satelliten. */
    private function shippingFields(Model $model): array {
        return $model instanceof ContactDetailsHolder ? $model->shippingAddressFields() : [];
    }

    /**
     * @param  array<string, mixed>  $rawRemote
     */
    private function writeReference(
        Organization $org, string $pluginId, string $externalType, string $morph,
        ?string $externalId, Model $model, array $rawRemote,
    ): void {
        if ($externalId === null) {
            return; // ohne stabile Fremd-ID keine dauerhafte Bindung
        }

        ExternalReference::query()->updateOrCreate(
            [
                'plugin_id' => $pluginId,
                'external_type' => $externalType,
                'referenceable_type' => $morph,
                'referenceable_id' => $model->getKey(),
            ],
            [
                'organization_id' => $org->id,
                'external_id' => $externalId,
                'payload' => $rawRemote,
                'synced_at' => now(),
            ],
        );
    }

    /**
     * Idempotentes Schreiben eines Inbox-Items. Bereits aufgelöste/verworfene
     * Items werden NICHT reaktiviert (nur Snapshot/Kandidaten aktualisiert).
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $rawRemote
     * @param  list<array{model: Model, confidence: string, reasons: list<string>}>  $candidates
     * @param  array<string, mixed>|null  $localSnapshot
     * @param  list<string>  $diffFields
     */
    private function stageItem(
        Organization $org, string $pluginId, ?string $source, MatchProfile $profile,
        string $externalType, ?string $externalId, array $attributes, array $rawRemote,
        string $caseType, array $candidates,
        ?Model $referenceable = null, ?array $localSnapshot = null, array $diffFields = [],
    ): IntegrationInboxItem {
        $modelClass = $profile->targetType();
        $targetType = (new $modelClass)->getMorphClass();
        $dedupeKey = $externalId !== null
            ? $externalType . ':' . $externalId
            : 'hash:' . CryptoHelper::hash(JsonHelper::encode($attributes), HashAlgorithm::SHA1);

        $display = $profile->display($attributes);
        $mainCandidate = $referenceable ?? ($candidates[0]['model'] ?? null);

        /** @var IntegrationInboxItem $item */
        $item = IntegrationInboxItem::query()->firstOrNew([
            'organization_id' => $org->id,
            'plugin_id' => $pluginId,
            'dedupe_key' => $dedupeKey,
        ]);

        if (! $item->exists) {
            $item->status = IntegrationInboxStatus::Open;
        }

        $item->fill([
            'source' => $source,
            'target_type' => $targetType,
            'external_type' => $externalType,
            'external_id' => $externalId,
            'case_type' => $caseType,
            'referenceable_type' => $mainCandidate?->getMorphClass(),
            'referenceable_id' => $mainCandidate?->getKey(),
            'candidate_ids' => $candidates === [] ? null : IntegrationInboxItem::candidatePayload($candidates),
            'remote_snapshot' => $rawRemote !== [] ? $rawRemote : $attributes,
            'mapped_snapshot' => $attributes,
            'local_snapshot' => $localSnapshot,
            'diff_fields' => $diffFields !== [] ? $diffFields : null,
            'display_title' => $display['title'],
            'display_subtitle' => $display['subtitle'],
        ]);
        $item->save();

        return $item;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function onlyKeys(array $values, array $keys): array {
        return array_intersect_key($values, array_flip($keys));
    }
}
