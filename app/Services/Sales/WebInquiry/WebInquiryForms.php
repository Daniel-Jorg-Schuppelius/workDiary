<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WebInquiryForms.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Sales\WebInquiry;

use App\Models\Platform\{Organization, User};
use App\Models\Sales\WebInquiryForm;
use App\Services\Fields\FieldSchema;
use CommonToolkit\Helper\Data\{StringHelper, WebLinkHelper};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Anfrageformulare der Website pflegen (Feature 219, MVP-2074). Ein Formular
 * wird nur mit Datenschutzhinweis aktiv; Einbettung nur für die eingetragenen
 * HTTPS-Origins, sonst gar nicht. Die Felder kommen aus dem Feldschema ohne
 * Upload- und Unterschriftstypen; die festen Angaben (Name, E-Mail, Telefon,
 * Firma, Nachricht, Datenschutz) bringt jede Anfrage selbst mit.
 */
final class WebInquiryForms {
    /** Schlüssel der festen Angaben — eigene Felder dürfen sie nicht belegen. */
    public const array RESERVED_KEYS = ['first_name', 'last_name', 'company', 'email', 'phone', 'message', 'privacy_consent'];

    public const int PUBLIC_KEY_LENGTH = 32;

    public const int MAX_FIELDS = 30;

    /**
     * @param  array{name: string, fields?: array<array-key, mixed>, team_id?: int|null, confirmation_text_block_id?: int|null, decline_text_block_id?: int|null, privacy_notice?: string|null, embed_origins?: string|null, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function save(Organization $organization, ?WebInquiryForm $form, array $data, User $actor): WebInquiryForm {
        $schema = $this->schema($data['fields'] ?? []);
        $privacy = StringHelper::trimToNull($data['privacy_notice'] ?? null);
        $active = (bool) ($data['is_active'] ?? false);
        if ($active && $privacy === null) {
            throw ValidationException::withMessages(['is_active' => (string) __('web_inquiry.error.privacy_required')]);
        }
        $origins = self::origins((string) ($data['embed_origins'] ?? ''), strict: true);

        $form ??= new WebInquiryForm([
            'organization_id' => $organization->id,
            'public_key' => Str::lower(Str::random(self::PUBLIC_KEY_LENGTH)),
            'created_by' => $actor->id,
        ]);
        $form->fill([
            'name' => trim($data['name']),
            'fields' => $schema,
            'team_id' => $data['team_id'] ?? null,
            'confirmation_text_block_id' => $data['confirmation_text_block_id'] ?? null,
            'decline_text_block_id' => $data['decline_text_block_id'] ?? null,
            'privacy_notice' => $privacy,
            'embed_origins' => $origins === [] ? null : implode("\n", $origins),
            'is_active' => $active,
            'updated_by' => $actor->id,
        ])->save();

        return $form;
    }

    /**
     * Gültige `https://host[:port]`-Origins; mit `strict` ist ein ungültiger
     * Eintrag ein Fehler (Eingabe), sonst fällt er still weg (Kopfzeile).
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public static function origins(string $raw, bool $strict = false): array {
        $out = [];
        foreach (preg_split('/[\s,]+/', trim($raw)) ?: [] as $part) {
            if ($part === '') {
                continue;
            }
            // Host und Port prüft das Toolkit streng — ein Semikolon beendete sonst die CSP-Direktive.
            $origin = $part === '*' ? null : WebLinkHelper::origin($part, ['https']);
            if ($origin === null) {
                if ($strict) {
                    throw ValidationException::withMessages(['embed_origins' => (string) __('web_inquiry.error.origin_invalid', ['origin' => Str::limit($part, 80)])]);
                }

                continue;
            }
            if (! in_array($origin, $out, true)) {
                $out[] = $origin;
            }
        }

        return $out;
    }

    /**
     * @param  array<array-key, mixed>  $rows
     *
     * @throws ValidationException
     */
    private function schema(array $rows): FieldSchema {
        $rows = array_values(array_filter($rows, static fn (mixed $row): bool => is_array($row) && trim((string) ($row['label'] ?? '')) !== ''));
        if ($rows === []) {
            // Die festen Angaben genügen; eigene Felder sind freiwillig.
            return new FieldSchema([]);
        }
        if (count($rows) > self::MAX_FIELDS) {
            throw ValidationException::withMessages(['fields' => (string) __('web_inquiry.error.too_many_fields', ['max' => self::MAX_FIELDS])]);
        }
        $schema = FieldSchema::fromRows($rows);
        foreach ($schema as $field) {
            if ($field->type->storesAttachment()) {
                throw ValidationException::withMessages(['fields' => (string) __('web_inquiry.error.upload_type', ['label' => $field->label])]);
            }
            if (in_array($field->key, self::RESERVED_KEYS, true)) {
                throw ValidationException::withMessages(['fields' => (string) __('web_inquiry.error.reserved_key', ['key' => $field->key])]);
            }
        }

        return $schema;
    }
}
