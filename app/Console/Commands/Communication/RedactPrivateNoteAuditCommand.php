<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RedactPrivateNoteAuditCommand.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Console\Commands\Communication;

use App\Enums\Communication\CommunicationVisibility;
use App\Models\Communication\CommunicationNote;
use App\Services\Audit\AuditRedactionService;
use Illuminate\Console\Command;

/**
 * Altbestand (MVP-2087): Bis zur Schwärzung im Modell stand der Text privater
 * Notizen im Audit-Log. Der Lauf schwärzt ihn nachträglich über die
 * Schwärzung mit Nachweis; die Kette wird neu gerechnet und bleibt prüfbar.
 * Einmalig nach dem Deployment, wiederholbar.
 */
class RedactPrivateNoteAuditCommand extends Command {
    private const string REASON = 'Private Notiz (MVP-2087): Text gehört allein der Verfasserin';

    protected $signature = 'communication-notes:redact-private-audit
        {--org= : nur diese Organisation (ID)}
        {--dry-run : nur zählen, nichts schreiben}';

    protected $description = 'Schwärzt Betreff, Text, Ergebnis, Folgeaktion und Löschgrund privater Notizen im Audit-Log (Altbestand)';

    public function handle(AuditRedactionService $redactions): int {
        $ids = array_values(CommunicationNote::query()->withoutGlobalScopes()
            ->where('visibility', CommunicationVisibility::Private->value)
            ->when($this->option('org') !== null, fn ($q) => $q->where('organization_id', (int) $this->option('org')))
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
        if ($ids === []) {
            $this->components->info('Keine privaten Notizen.');

            return self::SUCCESS;
        }

        $result = $redactions->redactMany(
            'audit_logs',
            CommunicationNote::class,
            $ids,
            [...CommunicationNote::PRIVATE_TEXT_FIELDS, 'reason'],
            self::REASON,
            dryRun: (bool) $this->option('dry-run'),
        );

        $this->components->info(sprintf(
            '%s: %d Protokollzeilen zu %d privaten Notizen, Ketten: %s.',
            $this->option('dry-run') ? 'Probelauf' : 'Geschwärzt',
            $result['rows'],
            count($ids),
            $result['chains'] === [] ? '—' : implode(', ', $result['chains']),
        ));

        return self::SUCCESS;
    }
}
