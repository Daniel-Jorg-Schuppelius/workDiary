<?php
/*
 * Created on   : Wed Jul 15 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NavigationGoldenTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Feature\Navigation;

use App\Models\Platform\{Organization, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Golden-Snapshot der sichtbaren Navigation (Feature 081, MVP-372).
 *
 * Friert die gerenderte Navigation (Sidebar-Sektionen + alle Nav-Links in
 * Header und Sidebar) je Persona (Plan × Rolle) als Fixture ein. Der Umbau
 * auf die NavigationRegistry darf die Sichtbarkeit für unkonfigurierte
 * Bestands-Organisationen NICHT verändern — jede Abweichung schlägt hier auf.
 *
 * Erstlauf ohne Fixture: schreibt tests/Fixtures/navigation-golden.json
 * (self-recording) und besteht. Danach wird strikt verglichen. Zum bewussten
 * Neu-Aufnehmen (z. B. neuer Menüpunkt) Fixture löschen und Test 1× laufen
 * lassen — die Änderung ist dann im Diff der Fixture reviewbar.
 *
 * Baseline (2026-07-15): nach dem NavigationRegistry-Umbau (MVP-372)
 * aufgenommen. Die einzigen bewussten Deltas gegenüber der hart codierten
 * Vor-Version sind (a) die neuen Feature-081-Einträge „Menü anpassen“
 * (`me.navigation.customize`), „Alle Funktionen“ (`me.functions`) und
 * „Funktionsumfang“ (`admin.scope`, nur Org-Admin) sowie (b) die
 * Vereinheitlichung des System-Menü-Gatings über NavGate — dadurch wird
 * z. B. `admin.surcharge-rules` im free-Plan korrekt versteckt (die Route
 * hängt an `module.lohn`), statt nur inline nach Recht geprüft zu werden.
 *
 * Neu aufgenommen 2026-09-20 (`MVP-820`, Zuschnitt A der Analyse
 * „Wissen & Doku"). Delta in `enterprise_admin/sidebar`: `/collections`,
 * `/documents`, `/ideas` und `/knowledge` verschwinden als eigene Menüpunkte —
 * sie hängen jetzt als Typansichten an der Leiste `<x-knowledge-tabs>` unter
 * dem Einstieg `/wissen`. Neu erscheint `/form-submissions`, weil der bis
 * dahin zweideutige Eintrag „Dokumente & Formulare" (Ziel wechselte je nach
 * Recht) in zwei klare Einträge zerfällt. `/safety-events` bleibt erreichbar,
 * steht aber in der Sektion Arbeitsschutz statt unter „Wissen & Doku".
 *
 * Neu aufgenommen 2026-10-10 (`MVP-1110`, Rechnungseingang): einziges Delta
 * ist `/finanzen/eingangsrechnungen` in der Sidebar von `enterprise_admin`
 * (Gruppe Abrechnung, nur mit Abrechnungsrecht).
 * Neu aufgenommen 2026-10-12 (`MVP-1130`): einziges Delta ist
 * `/admin/number-formats` im Header-Systemmenü der Org-Admin-Personas.
 *
 * Neu aufgenommen 2026-10-17 (Prüfung unerreichbarer Seiten): nur Zugänge,
 * keine Streichungen. Im Header-Systemmenü der Org-Admin-Personas kommen
 * `/admin/mail`, `/admin/chat`, `/admin/cti`, `/admin/terminals`,
 * `/admin/privacy`, `/admin/datenfuehrerschaft` und `/admin/support/report`
 * hinzu, bei `enterprise_admin` zusätzlich `/admin/sso` (module.sso) und in
 * der Sidebar `/cash-registers` (Kassenwart-Recht); `/calendar` erscheint in
 * der Sektion Tagesgeschäft neben der Wochenansicht.
 *
 * Neu aufgenommen 2026-09-24 (`MVP-868`, eigene Felder je Organisation):
 * einziges Delta ist `/admin/custom-fields` im Header-Systemmenü der
 * Org-Admin-Personas.
 *
 * Neu aufgenommen 2026-09-25 (`MVP-901`, Protokollvorlagen): einziges Delta
 * ist `/protocol-templates` im Header-Systemmenü der Org-Admin-Personas.
 *
 * Neu aufgenommen 2026-09-28 (Feature 158 aufgeteilt): Sidebar und Kopfnavigation
 * führen `/lexware/uebergabe` statt `/lexware/tarif`; das Tarifprofil steht im
 * Header-Systemmenü (`enterprise_admin`, Recht Finanzkonfiguration).
 *
 * Angepasst 2026-09-29 (`MVP-1037`, Menübeiträge aus Plugins): Lexoffice-
 * (`/lexoffice-articles`, `/lexware/uebergabe`) und Fernwartungs-Einträge
 * (`/admin/remote-support/pending`) erscheinen nur noch bei aktivem Plugin
 * bzw. aktiver Lexware-Ergänzung — in den Personas ist keines aktiv. Das
 * Tarifprofil (`/lexware/tarif`) bleibt als Einstieg sichtbar.
 *
 * Angepasst 2026-10-05 (Konsolidierungs-Audit `k3-20`): einziges Delta ist
 * `/finanzen/steuerregeln` im Header-Systemmenü (`enterprise_admin`, Recht
 * Finanzkonfiguration) — die Seite gab es, aber keinen Link dorthin.
 * Angepasst 2026-10-08 (Phase 135): `enterprise_user/sidebar` verliert
 * `/reports/audit-activity` und `/reports/billing` — beide Seiten antworteten
 * ihr mit 403; das Menü prüft jetzt wie die Controller.
 * Angepasst 2026-10-09 (`MVP-1101`): `enterprise_admin/sidebar` erhält
 * `/reports/data-quality` — die Seite hatte keinen Menüeintrag.
 * Angepasst 2026-10-09 (`MVP-1101`, E12): `free_admin/sidebar` verliert
 * `/reports/arbzg-compliance` und `/reports/economics` — beide Routen hängen
 * am Modul Team-Auswertungen und antworten im Free-Tarif 423; das Menü prüft
 * jetzt je Eintrag das Modul der Route statt ganzer Gruppen.
 * Angepasst 2026-10-09 (Phase 137): Die Fokus-Sitzung aus `withSession()`
 * wirkte in die folgenden Personas nach, deren „sidebar“ zeigte deshalb die
 * Finanz-Fokus-Sicht. Die Sitzung wird je Persona geleert und der Snapshot
 * neu aufgenommen; dadurch erscheinen die volle Seitenleiste und die mit E12
 * sichtbar gewordenen Einträge (Zeitkonten, Auslastung, Fuhrpark …).
 * Angepasst 2026-10-23 (Feature 179, MVP-1362): einziges Delta ist
 * `/arbeitsvorrat` in den drei Seitenleisten — der zentrale Arbeitsvorrat
 * steht nach „Heute“ im Tagesgeschäft.
 * Angepasst 2026-10-23 (Feature 183, MVP-1378): einziges Delta ist
 * `/aktivitaet` im Header-Systemmenü der vier Admin-Personas — neben dem
 * Audit-Log, mit demselben Recht.
 * Angepasst 2026-10-26 (Branchenprofil Vermieter): einziges Delta ist
 * `/verleih/wohnungen` in `enterprise_admin/sidebar` — „Wohnungen & Belegung“
 * im Verleih, am Modul Verleih.
 * Neu aufgenommen 2026-11-12 (Feature 199 und 200): nur Zugänge —
 * `/leistungsplan` im Tagesgeschäft (`enterprise_admin`, `free_admin`; Recht
 * „Leistungsplan ansehen“) und `/aufnahmen` (`enterprise_admin`,
 * `enterprise_user`).
 * Angepasst 2026-11-12 (Feature 197): einziges Delta ist `/kundenfristen` im
 * Tagesgeschäft nach dem Leistungsplan (`enterprise_admin`, `free_admin`; Recht
 * „Kundenfristen ansehen“) — die Übersicht hatte keinen Menüeintrag.
 * Angepasst 2026-12-02 (`MVP-1934`): einziges Delta ist
 * `/finanzen/zahlungsabgleich` in `enterprise_admin/sidebar` — auf den Seiten
 * „Bankauszug“ und „Bankkonten“ leuchtete „Faktura-Übergabe“, weil der
 * Zahlungsabgleich keinen eigenen Eintrag hatte.
 * Neu aufgenommen 2026-12-10 (Phase 200, kurze Sidebar): lange Bereiche
 * zeigen in der Sidebar Links statt aller Einträge; „Verwaltung“ und „System“
 * verlassen die Kopfzeile. Damit kein Eintrag aus dem Blick gerät, friert der
 * Snapshot zusätzlich die Einstellungsseite (`settings`), die Berichtsübersicht
 * (`reports`) und jede Bereichsseite (`area_*`) ein.
 * Neu aufgenommen 2026-12-14 (Feature 186, `MVP-2007`): einziges Delta sind
 * `/admin/textbausteine` und `/admin/invoice-mail-templates` auf der
 * Einstellungsseite der Admin-Personas (Abrechnungsrecht).
 * Neu aufgenommen 2026-12-17 (Feature 209, `MVP-2034`): einziges Delta ist
 * `/mail` („E-Mail“) in der Sidebar von `enterprise_admin` und
 * `enterprise_user` — Modul `module.mailclient`, Recht `mailclient.use`.
 * Angepasst 2026-12-19 (Phase 206, Feature 210, `MVP-2048`): einziges Delta
 * ist `/diary/routinen` („Routinen“) im Tagesgeschäft von `enterprise_admin`
 * und `free_admin` — Recht `order.routines.manage`. Der Stapel „Zu vergeben“
 * (Feature 212) erscheint nur mit Schalter der Organisation, im Snapshot nicht.
 * Angepasst 2026-12-21 (Phase 206, Feature 191, `MVP-2078`): einziges Delta ist
 * `/wissen/fachquellen` („Fachquellen“) auf der Einstellungsseite von
 * `enterprise_admin` — Recht `knowledge.sources.manage`.
 */
class NavigationGoldenTest extends TestCase {
    use RefreshDatabase;

    private const string FIXTURE = 'tests/Fixtures/navigation-golden.json';

    public function test_navigation_matches_golden_snapshot(): void {
        $snapshot = [];

        // $this->be() je Persona überschreibt den aktiven Nutzer; ein
        // explizites logout() ist nicht nötig.
        foreach ($this->personas() as $name => [, $user]) {
            // Die Fokus-Sitzung der Vorgänger-Persona darf nicht nachwirken.
            $this->flushSession();
            $this->be($user);
            // Frischer Resolver-Zustand je Persona (FeatureFlagResolver cached pro Request).
            app(\App\Services\Licensing\FeatureFlagResolver::class)->flush();

            $response = $this->get(route('dashboard'));
            $response->assertOk();
            $html = $response->getContent();

            // Feature 082: aktiver Arbeitsbereich „finance" schränkt die
            // Sidebar-Sektionen rein kosmetisch ein — je Persona eingefroren,
            // damit Änderungen an der Fokus-Filterung sichtbar werden.
            $focusHtml = $this->withSession([\App\Services\Navigation\NavFocusService::SESSION_KEY => 'finance'])
                ->get(route('dashboard'))->getContent();

            $snapshot[$name] = [
                'sections' => $this->sectionKeys($html),
                'sidebar' => $this->hrefs($this->between($html, '<aside id="app-sidebar"', '</aside>')),
                'header' => $this->hrefs($this->between($html, '<header id="app-header"', '</header>')),
                'sections_focus_finance' => $this->sectionKeys($this->between($focusHtml, '<aside id="app-sidebar"', '</aside>')),
            ];

            // Phase 200: Verwaltung und System stehen auf der Einstellungsseite,
            // lange Bereiche auf Bereichsseiten und in der Berichtsübersicht.
            $settings = $this->get(route('settings.hub'));
            $snapshot[$name]['settings'] = $settings->status() === 200
                ? $this->hrefs($this->between((string) $settings->getContent(), 'data-nav-directory', '</main>'))
                : [];
            $snapshot[$name]['reports'] = $this->hrefs($this->between((string) $this->get(route('reports.index'))->getContent(), '<main', '</main>'));
            foreach (['sales-crm', 'sales-inventory', 'sales-procurement', 'sales-manufacturing', 'sales-billing', 'sales-payments', 'sales-accounting', 'isms-governance', 'isms-operations', 'isms-audit', 'plan'] as $area) {
                $areaResponse = $this->get(route('nav.area', $area));
                $snapshot[$name]['area_' . $area] = $areaResponse->status() === 200
                    ? $this->hrefs($this->between((string) $areaResponse->getContent(), '<main', '</main>'))
                    : [];
            }

            // Feature 165: kompakte Personas frieren zusätzlich jeden kompakten
            // Arbeitsbereich ein (Sidebar-Links inklusive „Neu …"-Menü).
            if (str_starts_with($name, 'start_') || str_starts_with($name, 'team_')) {
                foreach (['compact_day', 'compact_orders', 'compact_billing', 'compact_team'] as $compact) {
                    $compactHtml = $this->withSession([\App\Services\Navigation\NavFocusService::SESSION_KEY => $compact])
                        ->get(route('dashboard'))->getContent();
                    $snapshot[$name]['sidebar_focus_' . $compact] = $this->hrefs($this->between($compactHtml, '<aside id="app-sidebar"', '</aside>'));
                }
            }
        }

        $path = base_path(self::FIXTURE);
        if (! is_file($path)) {
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0775, true);
            }
            file_put_contents($path, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
            $this->assertFileExists($path);

            return;
        }

        /** @var array<string, array<string, list<string>>> $golden */
        $golden = json_decode((string) file_get_contents($path), true);

        // Neue Personas werden additiv eingefroren; bestehende bleiben unangetastet.
        $missing = array_diff_key($snapshot, $golden);
        if ($missing !== []) {
            file_put_contents($path, json_encode(array_merge($golden, $missing), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
            $golden = array_merge($golden, $missing);
        }

        foreach ($snapshot as $persona => $areas) {
            foreach ($areas as $area => $values) {
                $this->assertSame(
                    $golden[$persona][$area] ?? [],
                    $values,
                    "Navigation weicht vom Golden-Snapshot ab: Persona '{$persona}', Bereich '{$area}'.",
                );
            }
        }
    }

    /**
     * @return array<string, array{0: Organization, 1: User}>
     */
    private function personas(): array {
        $enterprise = Organization::factory()->create(['name' => 'Golden Enterprise']);
        $free = Organization::factory()->free()->create(['name' => 'Golden Free']);

        // Feature 165: Organisationen mit Einstiegsbündel „Start" bzw. „Team"
        // (Modus „bewusst begrenzt", nur gewählte Module aktiv).
        $start = Organization::factory()->create(['name' => 'Golden Start']);
        $startAdmin = User::factory()->admin()->create(['organization_id' => $start->id]);
        $startUser = User::factory()->user()->create(['organization_id' => $start->id]);
        $team = Organization::factory()->create(['name' => 'Golden Team']);
        $teamAdmin = User::factory()->admin()->create(['organization_id' => $team->id]);
        $scope = app(\App\Services\Licensing\ModuleScopeService::class);
        app()->instance('currentOrganization', $start);
        $scope->applyPreset($start, 'start', $startAdmin);
        app()->instance('currentOrganization', $team);
        $scope->applyBundle($team, $scope->bundleFor($team, 'team', ['team'], true), $teamAdmin, 'package', 'team');
        app()->forgetInstance('currentOrganization');

        return [
            'enterprise_admin' => [$enterprise, User::factory()->admin()->create(['organization_id' => $enterprise->id])],
            'enterprise_user' => [$enterprise, User::factory()->user()->create(['organization_id' => $enterprise->id])],
            'free_admin' => [$free, User::factory()->admin()->create(['organization_id' => $free->id])],
            'start_admin' => [$start, $startAdmin],
            'start_user' => [$start, $startUser],
            'team_admin' => [$team, $teamAdmin],
        ];
    }

    /** @return list<string> */
    private function sectionKeys(string $html): array {
        preg_match_all('/data-sidebar-section-key="([^"]+)"/', $html, $m);

        return array_values(array_unique($m[1]));
    }

    private function between(string $html, string $start, string $end): string {
        $from = strpos($html, $start);
        if ($from === false) {
            return '';
        }
        $to = strpos($html, $end, $from);

        return $to === false ? substr($html, $from) : substr($html, $from, $to - $from);
    }

    /**
     * Alle Link-Ziele eines HTML-Ausschnitts, normalisiert auf den Pfad:
     * Host + Query entfernt, numerische Segmente (IDs variieren mit der
     * Testreihenfolge) durch {n}, Sqids durch {sqid} ersetzt. Sortiert + dedupliziert.
     *
     * @return list<string>
     */
    private function hrefs(string $html): array {
        preg_match_all('/href="([^"]+)"/', $html, $m);

        $paths = [];
        foreach ($m[1] as $href) {
            if ($href === '#' || str_starts_with($href, 'javascript:')) {
                continue;
            }
            $path = (string) (parse_url(html_entity_decode($href), PHP_URL_PATH) ?? '');
            if ($path === '') {
                continue;
            }
            $path = (string) preg_replace('#/\d+(?=/|$)#', '/{n}', $path);
            // Sqids (≥ 10 Zeichen, gemischt) variieren wie IDs; Slugs sind kleingeschrieben.
            $paths[] = (string) preg_replace('#/(?=[A-Za-z0-9]*[A-Z0-9])(?=[A-Za-z0-9]*[a-z])[A-Za-z0-9]{10,}(?=/|$)#', '/{sqid}', $path);
        }

        $paths = array_values(array_unique($paths));
        sort($paths);

        return $paths;
    }
}
