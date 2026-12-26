<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LearningPackageReasonTextsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Lang;

use ELearningToolkit\Cmi5\Cmi5Exception;
use ELearningToolkit\Package\PackageException;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;
use Tests\TestCase;

/**
 * Das php-elearning-toolkit meldet nur einen maschinellen Grund. Bringt ein neuer
 * Stand einen weiteren mit, stünde ohne Text der Schlüssel in der Meldung.
 */
final class LearningPackageReasonTextsTest extends TestCase {
    /** @param  list<class-string>  $sources */
    #[TestWith(['scorm', [PackageException::class]])]
    #[TestWith(['cmi5', [PackageException::class, Cmi5Exception::class]])]
    public function test_every_reason_has_a_text_in_every_language(string $group, array $sources): void {
        foreach ($sources as $source) {
            foreach ((new ReflectionClass($source))->getConstants() as $reason) {
                foreach (['de', 'en', 'fr', 'es', 'it'] as $locale) {
                    $key = 'learning.errors.' . $group . '.' . $reason;
                    $this->assertTrue(trans()->hasForLocale($key, $locale), $locale . ': ' . $key);
                }
            }
        }
    }
}
