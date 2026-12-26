<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMigrationOrigin.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Migration;

use App\Enums\MailClient\MailMigrationKind;
use App\Models\Integration\ExternalReference;
use App\Models\MailClient\MailMigrationItem;
use App\Models\Platform\User;
use App\Models\Scopes\OrganizationScope;
use App\Support\MorphMap;
use CommonToolkit\Helper\Data\CryptoHelper;
use Illuminate\Database\Eloquent\Model;

/**
 * Herkunft übernommener Objekte (Kontakt, Termin, Notiz) als
 * {@see ExternalReference} mit der Kennung `migration`: am Objekt sichtbar und
 * Grundlage der Dublettenprüfung bei einem zweiten Lauf. Die Kennung trägt die
 * Person, damit zwei Personen dieselbe Datei je für sich übernehmen können.
 */
final class MailMigrationOrigin {
    public const string PLUGIN_ID = 'migration';

    public function record(User $owner, MailMigrationKind $kind, MailMigrationItem $item, Model $record): void {
        ExternalReference::link((int) $item->organization_id, self::PLUGIN_ID, $kind->value, $record, self::key($owner, (string) $item->identity_key));
    }

    /** Das früher aus derselben Kennung übernommene Objekt, solange es besteht. */
    public function existing(User $owner, MailMigrationKind $kind, int $organizationId, string $identity): ?Model {
        $reference = ExternalReference::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('plugin_id', self::PLUGIN_ID)
            ->where('external_type', $kind->value)
            ->where('external_id', self::key($owner, $identity))
            ->first();
        $class = MorphMap::classFor($reference?->referenceable_type);
        if ($reference === null || $class === null || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        // Ohne Organisationsfilter (Lauf im Hintergrund), aber mit Papierkorb: Gelöschtes ist keine Dublette.
        return $class::query()->withoutGlobalScope(OrganizationScope::class)->find($reference->referenceable_id);
    }

    private static function key(User $owner, string $identity): string {
        return (string) CryptoHelper::hash($owner->getKey() . '|' . $identity);
    }
}
