<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LocalTimeInputTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\AssetCompliance\AssetInspectionEvent;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** MVP-1950: Meldet der Dienstleister nur einen Tag, steht keine erfundene Uhrzeit dabei. */
final class LocalTimeInputTest extends TestCase {
    public function test_a_day_without_time_shows_no_time(): void {
        $this->assertSame('03.12.2026', AssetInspectionEvent::performedLabel(Carbon::parse('2026-12-03', 'UTC')));
        $this->assertStringContainsString('14:30', AssetInspectionEvent::performedLabel(Carbon::parse('2026-12-03 13:30:00', 'UTC')));
    }
}
