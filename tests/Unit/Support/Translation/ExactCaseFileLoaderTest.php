<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ExactCaseFileLoaderTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Unit\Support\Translation;

use App\Support\Translation\ExactCaseFileLoader;
use Tests\TestCase;

/**
 * Ein deutscher Text, der wie eine Sprachgruppe heißt, bleibt ein Text — auch
 * auf Dateisystemen, die Groß- und Kleinschreibung nicht unterscheiden.
 */
class ExactCaseFileLoaderTest extends TestCase {
    public function test_the_application_loads_language_groups_by_exact_file_name(): void {
        $this->assertInstanceOf(ExactCaseFileLoader::class, app('translation.loader'));
    }

    public function test_a_text_named_like_a_group_stays_a_text(): void {
        app()->setLocale('de');

        // Alle drei heißen wie eine Datei unter lang/de, nur groß geschrieben.
        foreach (['Chat', 'Mail', 'Dashboard'] as $text) {
            $this->assertFileExists(lang_path('de/' . strtolower($text) . '.php'));
            $this->assertSame($text, __($text));
        }
    }

    public function test_groups_and_plugin_texts_still_resolve(): void {
        app()->setLocale('de');

        $this->assertSame('Team-Messenger', __('chat.title'));
        $this->assertIsArray(__('chat'));
        // Namensraum eines Plugins: dieselbe Ladestrecke mit dem Pfad des Pakets.
        $this->assertNotSame('toggl::enums', __('toggl::enums'));

        app()->setLocale('en');
        $this->assertNotSame('chat.title', __('chat.title'));
    }
}
