<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WebInquiryFormFactory.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Database\Factories\Sales;

use App\Enums\Fields\FieldType;
use App\Models\Platform\Organization;
use App\Models\Sales\WebInquiryForm;
use App\Services\Fields\{FieldDefinition, FieldSchema};
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Aktives Anfrageformular mit einem eigenen Feld; Texte erfunden.
 *
 * @extends Factory<WebInquiryForm>
 */
class WebInquiryFormFactory extends Factory {
    protected $model = WebInquiryForm::class;

    /** @return array<string, mixed> */
    public function definition(): array {
        return [
            'organization_id' => Organization::factory(),
            'name' => 'Kontaktformular (Test)',
            'public_key' => Str::lower(Str::random(32)),
            'fields' => new FieldSchema([
                new FieldDefinition('budget', FieldType::Choice, 'Budget', options: ['small', 'large']),
            ]),
            'privacy_notice' => 'Wir verarbeiten Ihre Angaben nur zur Beantwortung der Anfrage.',
            'embed_origins' => null,
            'is_active' => true,
        ];
    }
}
