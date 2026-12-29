<?php
/*
 * Created on   : Fri Dec 25 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ApiExceptionReportTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins;

use APIToolkit\Exceptions\{ApiException, NotFoundException};
use Illuminate\Support\Facades\{Log, Route};
use Tests\TestCase;

/**
 * Ausnahmen der SDKs lassen sich melden: Ihr Protokoll-Trait bringt `__call` mit,
 * vor php-api-toolkit 2.15 hielt Laravel sie für selbstmeldend und brach in `report()` ab.
 */
final class ApiExceptionReportTest extends TestCase {
    public function test_sdk_exception_is_reported_with_its_origin(): void {
        $exception = new NotFoundException('Beleg fehlt', 404);
        Log::spy();

        report($exception);

        Log::shouldHaveReceived('error')->once()->withArgs(static fn (string $message, array $context): bool => $message === 'Beleg fehlt'
            && $context['exception'] === $exception);
    }

    public function test_unhandled_sdk_exception_renders_the_error_page(): void {
        Route::middleware('web')->get('/_test/sdk-exception', static fn () => throw new ApiException('Zeitüberschreitung', 500));

        $this->get('/_test/sdk-exception')->assertStatus(500);
    }
}
