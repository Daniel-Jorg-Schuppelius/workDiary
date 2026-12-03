<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : RawIdRouteRuleTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * Gate MVP-1955: Adressen (Oberfläche und API) tragen keine Datensatz-Nummer. Gemessen wird
 * an den registrierten Routen: bindet eine Aktion ein Modell, darf dessen
 * Routenschlüssel nicht der Primärschlüssel sein — das Modell trägt `HasSqid`, einen
 * Slug oder eine eigene öffentliche Kennung.
 */
class RawIdRouteRuleTest extends TestCase {
    /** @var array<class-string, string> Modell → Grund */
    private const array ALLOW_LIST = [
        \Spatie\Permission\Models\Role::class => 'Modell des Pakets, nur für die Rollenverwaltung der Administration.',
    ];

    /** @var array<string, string> Pfad-Präfix → Grund */
    private const array PATH_ALLOW_LIST = [
        'legacy/' => 'Alt-Tabellen (kp_*) mit eigenen Nummern, Bereich wird abgelöst.',
    ];

    public function test_routes_do_not_expose_record_numbers(): void {
        $violations = [];
        $bound = 0;
        foreach (Router::getRoutes() as $route) {
            if (Str::startsWith($route->uri(), array_keys(self::PATH_ALLOW_LIST))) {
                continue;
            }
            foreach ($this->boundModels($route) as $parameter => $class) {
                $bound++;
                $model = new $class;
                if (($route->bindingFieldFor($parameter) ?? $model->getRouteKeyName()) === $model->getKeyName() && ! isset(self::ALLOW_LIST[$class])) {
                    $violations[] = "{$route->uri()}: {{$parameter}} zeigt die Nummer von {$class}";
                }
            }
        }

        $this->assertGreaterThan(1000, $bound, 'Die Regel sieht die Bindungen nicht mehr.');
        $this->assertSame([], $violations, "Adressen mit Datensatz-Nummer (MVP-1955):\n" . implode("\n", $violations)
            . "\nFix: Trait HasSqid am Modell; Verweise übergeben das Modell, nie \$model->id.");
    }

    public function test_every_exception_still_exists(): void {
        $seen = [];
        $prefixes = [];
        foreach (Router::getRoutes() as $route) {
            foreach (array_keys(self::PATH_ALLOW_LIST) as $prefix) {
                $prefixes[$prefix] = ($prefixes[$prefix] ?? false) || str_starts_with($route->uri(), $prefix);
            }
            foreach ($this->boundModels($route) as $class) {
                $seen[$class] = true;
            }
        }

        $this->assertSame([], array_values(array_diff(array_keys(self::ALLOW_LIST), array_keys($seen))), 'Ausnahme ohne Route — streichen.');
        $this->assertNotContains(false, $prefixes, 'Pfad-Ausnahme ohne Route — streichen.');
    }

    /** @return array<string, class-string<Model>> Routenparameter → gebundenes Modell */
    private function boundModels(Route $route): array {
        $models = [];
        foreach ($route->signatureParameters() as $parameter) {
            $type = $parameter->getType();
            $class = $type instanceof ReflectionNamedType ? $type->getName() : '';
            if (! is_subclass_of($class, Model::class)) {
                continue;
            }
            foreach ([$parameter->getName(), Str::snake($parameter->getName())] as $name) {
                if (in_array($name, $route->parameterNames(), true)) {
                    $models[$name] = $class;

                    break;
                }
            }
        }

        return $models;
    }
}
