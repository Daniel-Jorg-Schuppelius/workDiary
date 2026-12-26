<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SharedTextBlockScope.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Invoicing\Scopes;

use Illuminate\Database\Eloquent\{Builder, Model, Scope};

/**
 * Nur gemeinsame Textbausteine: Persönliche Mailvorlagen (MVP-2090) tragen
 * eine Eigentümerin und tauchen in Verwaltung, Export und Belegtexten nicht
 * auf. Wer sie braucht, nimmt den Scope ausdrücklich heraus.
 *
 * @implements Scope<Model>
 */
final class SharedTextBlockScope implements Scope {
    public function apply(Builder $builder, Model $model): void {
        $builder->whereNull($model->qualifyColumn('owner_user_id'));
    }
}
