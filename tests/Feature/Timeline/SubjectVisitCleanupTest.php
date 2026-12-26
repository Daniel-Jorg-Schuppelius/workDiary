<?php
/*
 * Created on   : Wed Dec 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SubjectVisitCleanupTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Timeline;

use App\Enums\User\UserRole;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Document\Document;
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Models\Timeline\SubjectVisit;
use App\Support\MorphMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Besuche „Neu seit letztem Öffnen“ gehen mit ihrem Gegenstand (MVP-2104):
 * Auftrag, Kunde und Lieferant räumen beim Löschen ihre Besuche ab, die
 * Datenmigration entfernt vorhandene Waisen.
 */
final class SubjectVisitCleanupTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $viewer;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->viewer = $this->userWithRole(UserRole::Teamleitung->value, attributes: ['name' => 'Anna Beispiel']);
    }

    private function visit(string $type, int $id): SubjectVisit {
        return SubjectVisit::query()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->viewer->id,
            'subject_type' => $type,
            'subject_id' => $id,
            'visited_at' => now(),
        ]);
    }

    private function visitOf(Model $subject): SubjectVisit {
        return $this->visit($subject->getMorphClass(), (int) $subject->getKey());
    }

    public function test_deleting_an_order_customer_or_supplier_removes_only_its_own_visits(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);
        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->viewer->id, 'customer_id' => $customer->id]);
        $other = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->viewer->id]);
        $orderVisit = $this->visitOf($order);
        $otherVisit = $this->visitOf($other);
        $customerVisit = $this->visitOf($customer);
        $supplierVisit = $this->visitOf($supplier);

        $order->delete();
        $this->assertNull(SubjectVisit::query()->find($orderVisit->id));
        $this->assertNotNull(SubjectVisit::query()->find($otherVisit->id));
        $this->assertNotNull(SubjectVisit::query()->find($customerVisit->id));

        $supplier->delete();
        $this->assertNull(SubjectVisit::query()->find($supplierVisit->id));
        $this->assertNotNull(SubjectVisit::query()->find($customerVisit->id));
        $this->assertNotNull(SubjectVisit::query()->find($otherVisit->id));
    }

    public function test_the_data_migration_removes_orphaned_visits_only(): void {
        $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
        $order = DiaryEntry::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->viewer->id]);
        $kept = [$this->visitOf($customer)->id, $this->visitOf($order)->id];
        $orphans = [
            $this->visit(MorphMap::alias(DiaryEntry::class), 990001)->id,
            $this->visit(MorphMap::alias(Customer::class), 990002)->id,
            $this->visit(MorphMap::alias(Supplier::class), 990003)->id,
        ];
        // Andere Gegenstände prüft die Migration nicht.
        $foreignKind = $this->visit(MorphMap::alias(Document::class), 990004)->id;

        (require base_path('database/migrations/2027_05_25_300000_remove_orphaned_subject_visits.php'))->up();

        $remaining = SubjectVisit::query()->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        foreach ($kept as $id) {
            $this->assertContains($id, $remaining);
        }
        foreach ($orphans as $id) {
            $this->assertNotContains($id, $remaining);
        }
        $this->assertContains($foreignKind, $remaining);
    }
}
