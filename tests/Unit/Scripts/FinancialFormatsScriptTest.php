<?php
/*
 * Created on   : Sat Dec 26 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FinancialFormatsScriptTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace Tests\Unit\Scripts;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * scripts/lib/financial-formats.sh: Das private Finanzmodul steht nicht in der
 * composer.lock. Deploy und CI installieren es deshalb in dem Stand aus
 * scripts/financial-formats.pin und brechen ab, bevor ein anderer Commit nach
 * vendor/ kommt.
 */
class FinancialFormatsScriptTest extends TestCase {
    private const string PACKAGE = 'daniel-jorg-schuppelius/php-financial-formats';

    private const string REFERENCE = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const string UPDATE = 'update ' . self::PACKAGE . ' --with ' . self::PACKAGE . ':7.9.1 --no-install --no-interaction';

    private string $dir;

    protected function setUp(): void {
        parent::setUp();

        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Die Betriebs-Skripte sind Bash-Skripte.');
        }

        $this->dir = sys_get_temp_dir() . '/wd-finpin-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/bin', 0700, true);
        file_put_contents($this->dir . '/pin', "# Kommentar\nversion=7.9.1\nreference=" . self::REFERENCE . "\n");
        file_put_contents($this->dir . '/composer.lock', '{"packages":[]}');
    }

    protected function tearDown(): void {
        if (isset($this->dir) && is_dir($this->dir)) {
            (new Process(['rm', '-rf', $this->dir]))->run();
        }

        parent::tearDown();
    }

    public function test_ohne_composer_local_json_nur_aus_der_lock(): void {
        $run = $this->install($this->lock(self::REFERENCE));

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame(['install --no-dev'], $this->calls());
    }

    public function test_composer_local_json_ohne_das_modul_aendert_nichts(): void {
        file_put_contents($this->dir . '/composer.local.json', '{"require":{"beispiel/paket":"^1.0"}}');

        $run = $this->install($this->lock(self::REFERENCE));

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame(['install --no-dev'], $this->calls());
    }

    public function test_modul_kommt_in_der_gepinnten_version(): void {
        $this->bindModule();
        $this->installMergePlugin();

        $run = $this->install($this->lock(self::REFERENCE));

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertSame([self::UPDATE, 'install --no-dev'], $this->calls());
    }

    public function test_fehlendes_merge_plugin_wird_zuerst_ohne_plugins_installiert(): void {
        $this->bindModule();

        $this->install($this->lock(self::REFERENCE));

        $this->assertSame(['install --no-plugins --no-scripts --no-dev', self::UPDATE, 'install --no-dev'], $this->calls());
    }

    public function test_verschobenes_tag_wird_nicht_installiert(): void {
        $this->bindModule();
        $this->installMergePlugin();

        $run = $this->install($this->lock(str_repeat('b', 40)));

        $this->assertSame(1, $run->getExitCode());
        $this->assertStringContainsString('erwartet ist ' . self::REFERENCE, $run->getErrorOutput());
        $this->assertSame([self::UPDATE], $this->calls());
    }

    public function test_nicht_aufgeloestes_modul_bricht_ab(): void {
        // Composer endet hier mit Exit 0 und dem Hinweis „is not locked“.
        $this->bindModule();
        $this->installMergePlugin();

        $run = $this->install('{"packages":[]}');

        $this->assertSame(1, $run->getExitCode());
        $this->assertStringContainsString('nicht aufgelöst', $run->getErrorOutput());
        $this->assertSame([self::UPDATE], $this->calls());
    }

    public function test_eingecheckter_pin_nennt_version_und_commit(): void {
        $pin = (string) file_get_contents(dirname(__DIR__, 3) . '/scripts/financial-formats.pin');

        $this->assertMatchesRegularExpression('/^version=\d+\.\d+\.\d+$/m', $pin);
        $this->assertMatchesRegularExpression('/^reference=[0-9a-f]{40}$/m', $pin);
    }

    private function bindModule(): void {
        file_put_contents($this->dir . '/composer.local.json', '{"require":{"' . self::PACKAGE . '":"^7.6"}}');
    }

    private function installMergePlugin(): void {
        mkdir($this->dir . '/vendor/wikimedia/composer-merge-plugin', 0700, true);
        file_put_contents($this->dir . '/vendor/wikimedia/composer-merge-plugin/composer.json', '{}');
    }

    private function lock(string $reference): string {
        return (string) json_encode(['packages' => [['name' => self::PACKAGE, 'source' => ['reference' => $reference]]]]);
    }

    /** @return list<string> Aufrufe von Composer in ihrer Reihenfolge */
    private function calls(): array {
        return file($this->dir . '/calls', FILE_IGNORE_NEW_LINES) ?: [];
    }

    /** Installiert mit einer Composer-Attrappe, die beim `update` die übergebene Lock schreibt. */
    private function install(string $lockAfterUpdate): Process {
        file_put_contents($this->dir . '/lock-after-update', $lockAfterUpdate);
        file_put_contents($this->dir . '/bin/composer', "#!/bin/sh\necho \"\$*\" >> calls\nif [ \"\$1\" = update ]; then cp lock-after-update composer.lock; fi\n");
        chmod($this->dir . '/bin/composer', 0700);

        $lib = dirname(__DIR__, 3) . '/scripts/lib';
        $process = new Process(
            ['bash', '-c', 'set -euo pipefail; source "$LIB/php-bin.sh"; source "$LIB/financial-formats.sh"; install_app_dependencies --no-dev'],
            $this->dir,
            [
                'PATH' => $this->dir . '/bin:' . getenv('PATH'),
                'LIB' => $lib,
                'PHP_BIN' => PHP_BINARY,
                'FINANCIAL_FORMATS_PIN_FILE' => $this->dir . '/pin',
            ],
        );
        $process->run();

        return $process;
    }
}
