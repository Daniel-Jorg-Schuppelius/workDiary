<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SingularTextsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Lang;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** MVP-1947: Texte mit einer Zahl, die im Alltag 1 sein kann, haben in jeder Sprache Einzahl und Mehrzahl. */
final class SingularTextsTest extends TestCase {
    private const array KEYS = [
        'accounting.open_items.overdue_days',
        'accounting.reports.quality.drafts',
        'accounting.reports.quality.unbalanced',
        'accounting.reports.quality.blocked_runs',
        'accounting.reports.quality.open_expectations',
        'accounting.reports.quality.open_clearing',
        'accounting.reports.quality.overdue_filings',
        'accounting.reports.unclear.open_items',
        'accounting.closing.check.drafts',
        'accounting.closing.check.unbalanced',
        'accounting.closing.check.earlier_open',
        'accounting.closing.check.depreciation_open',
        'accounting.closing.error.periods_open',
        'accounting.datev_check.blocked',
        'accounting.taxation.changeover.headline',
        'accounting.budget.flash.copied',
        'ai.flash.suggestions_queued',
        'backup.value.days_ago',
        'bank.import.flash.imported',
        'club.fees.flash.run_released',
        'club.fees.flash.collection_created',
        'club.fees.flash.collection_settled',
        'club.fees.flash.payment_recorded',
        'club.fees.flash.credit_applied',
        'club.fees.confirm.release',
        'customer_portal.dashboard.time_entries_hint',
        'diary.follow_up.bulk.submit',
        'inspection_round.opened',
        'inspection_tour.planned',
        'integration.task_import.preview.confirm_question',
        'integration.ownership.matrix.changed_conflicts',
        'knowledge_pages.flash.imported',
        'material.article.linked',
        'patrol.deviation.missed_line',
        'procedure.library.flash.inserted',
        'procedure.import.done',
        'procurement.offer.applied',
        'procurement.confirmation.flash.imported',
        'procurement.confirmation.flash.deviations',
        'protocol.dialog.measurement_count',
        'recall.flash.notified',
        'recruiting.offer.flash.sent',
        'resale.inbox.flash.assigned',
        'resale.license.flash.batch_created',
        'sepa.confirm_release',
        'service_plan.import.apply',
        'time_entry.suggestion.book_all',
        'time_entry.suggestion.booked',
        'work-queue.detail.days_open',
        'inspection_order.flash.taken_over',
        'inspection_order.flash.released',
        ':n Spese genehmigt.|:n Spesen genehmigt.',
        ':n Spese abgelehnt.|:n Spesen abgelehnt.',
        ':count Auftrag erzeugt.|:count Aufträge erzeugt.',
        'Der Monat enthält noch :count offenen Tag und kann nicht eingereicht werden.|Der Monat enthält noch :count offene Tage und kann nicht eingereicht werden.',
        'Der Monat hat :count blockierende Warnung und kann nicht eingereicht werden.|Der Monat hat :count blockierende Warnungen und kann nicht eingereicht werden.',
        ':n Ticket zugewiesen.|:n Tickets zugewiesen.',
        ':n Ticket verschoben.|:n Tickets verschoben.',
        ':count Schicht importiert.|:count Schichten importiert.',
        ':count Urlaubsanspruch angelegt.|:count Urlaubsansprüche angelegt.',
        ':count Fahrt erzeugt.|:count Fahrten erzeugt.',
        ':count Position zugeordnet.|:count Positionen zugeordnet.',
        ':count Position aus den Konditionen übernommen.|:count Positionen aus den Konditionen übernommen.',
        ':n Zeiteintrag :name zugeordnet.|:n Zeiteinträge :name zugeordnet.',
        ':n Zeiteintrag für das Kundenportal veröffentlicht.|:n Zeiteinträge für das Kundenportal veröffentlicht.',
        ':n Zeiteintrag aus dem Kundenportal zurückgezogen.|:n Zeiteinträge aus dem Kundenportal zurückgezogen.',
        ':n Tag verbleibend|:n Tage verbleibend',
        ':n Tag überzogen|:n Tage überzogen',
        ':n Tag frei|:n Tage frei',
        ':count Akzeptanzkriterium ist noch offen.|:count Akzeptanzkriterien sind noch offen.',
        ':count Punkt der Definition of Done ist nicht bestätigt.|:count Punkte der Definition of Done sind nicht bestätigt.',
        ':count Pflicht-Unterlage ist noch offen.|:count Pflicht-Unterlagen sind noch offen.',
        ':count Kontrollpunkt ist noch offen — der Abschluss braucht dann eine Begründung.|:count Kontrollpunkte sind noch offen — der Abschluss braucht dann eine Begründung.',
        ':name hält noch :count Zutrittsmedium (:list) — erst zurücknehmen, dann entfernen.|:name hält noch :count Zutrittsmedien (:list) — erst zurücknehmen, dann entfernen.',
        'Achtung: Die Lizenz läuft in :n Tag ab. Bitte rechtzeitig erneuern.|Achtung: Die Lizenz läuft in :n Tagen ab. Bitte rechtzeitig erneuern.',
        ':n Datensatz ist noch nicht entschieden.|:n Datensätze sind noch nicht entschieden.',
        ':count Regel importiert.|:count Regeln importiert.',
        ':count Datensatz exportiert.|:count Datensätze exportiert.',
    ];

    /** @return array<string, array{0: string}> */
    public static function locales(): array {
        return ['de' => ['de'], 'en' => ['en'], 'fr' => ['fr'], 'es' => ['es'], 'it' => ['it']];
    }

    #[DataProvider('locales')]
    public function test_every_text_has_a_singular_and_a_plural(string $locale): void {
        app()->setLocale($locale);
        // Ohne Rückfall auf die Quellsprache: ein fehlender Eintrag fiele sonst nicht auf.
        app('translator')->setFallback('xx');
        foreach (self::KEYS as $key) {
            $line = (string) __($key);
            $parts = explode('|', $line);
            $this->assertCount(2, $parts, $locale . ': ' . $line);
            preg_match_all('/:[a-z]+/', $parts[0], $one);
            preg_match_all('/:[a-z]+/', $parts[1], $many);
            $this->assertEqualsCanonicalizing($one[0], $many[0], $locale . ': ' . $line);
            $this->assertSame($parts[0], trans_choice($key, 1, ['count' => ':count']), $locale);
            $this->assertSame($parts[1], trans_choice($key, 2, ['count' => ':count']), $locale);
        }
    }

    public function test_one_day_and_one_expense_read_naturally(): void {
        app()->setLocale('de');

        $this->assertSame('1 Tag überfällig', trans_choice('accounting.open_items.overdue_days', 1, ['days' => 1]));
        $this->assertSame('3 Tage überfällig', trans_choice('accounting.open_items.overdue_days', 3, ['days' => 3]));
        $this->assertSame('1 Spese abgelehnt.', trans_choice(':n Spese abgelehnt.|:n Spesen abgelehnt.', 1, ['n' => 1]));
        $this->assertSame('2 Spesen abgelehnt.', trans_choice(':n Spese abgelehnt.|:n Spesen abgelehnt.', 2, ['n' => 2]));
    }
}
