<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : IncomingAssignBadgeTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Navigation;

use App\Enums\Document\DocumentType;
use App\Enums\Invoicing\{IncomingEInvoiceStatus, IncomingInvoiceRecognition};
use App\Models\Document\Document;
use App\Models\Invoicing\IncomingEInvoice;
use App\Models\Platform\User;
use App\Services\Navigation\NavigationRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Zähler „Zuzuordnen“ im Menü (Konsolidierung 2026-11-29, kon-02): je Nutzer
 * mit derselben Sichtbarkeit wie der Reiter — vertrauliche Eingänge zählen nur
 * für den, der sie sehen darf.
 */
final class IncomingAssignBadgeTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private User $admin;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        $this->admin = $this->orgAdmin();
    }

    public function test_badge_counts_confidential_documents_only_for_users_who_may_see_them(): void {
        $accountant = $this->userWithRole('buchhaltung');
        $this->incoming(false);
        $this->incoming(true);

        $this->assertSame(2, $this->badgeFor($this->admin));
        $this->assertSame(1, $this->badgeFor($accountant), 'der vertrauliche Eingang eines anderen zählt nicht mit');
        $this->assertSame(
            IncomingEInvoice::query()->visibleTo($accountant)->awaitingAssignment()->count(),
            $this->badgeFor($accountant),
            'dieselbe Zahl wie der Reiter',
        );
    }

    public function test_badge_is_cached_per_user(): void {
        $accountant = $this->userWithRole('buchhaltung');
        $this->incoming(true);

        $this->assertSame(1, $this->badgeFor($this->admin));
        $this->assertSame(0, $this->badgeFor($accountant), 'kein Treffer aus dem Cache des Admins');
        $this->assertSame(1, Cache::get('nav-badge:incoming-assign:' . $this->organization->id . ':' . $this->admin->id));
        $this->assertSame(0, Cache::get('nav-badge:incoming-assign:' . $this->organization->id . ':' . $accountant->id));
    }

    private function badgeFor(User $user): int {
        $this->actingAs($user);

        return (new \ReflectionMethod(NavigationRegistry::class, 'incomingToAssignCount'))->invoke(app(NavigationRegistry::class));
    }

    private function incoming(bool $confidential): IncomingEInvoice {
        $document = Document::factory()->create([
            'organization_id' => $this->organization->id, 'document_type' => DocumentType::Invoice,
            'created_by_user_id' => $this->admin->id, 'confidential' => $confidential,
        ]);

        return IncomingEInvoice::query()->create([
            'organization_id' => $this->organization->id, 'document_id' => $document->id, 'sha256' => hash('sha256', uniqid('inv', true)),
            'source' => 'mail', 'received_at' => now(), 'status' => IncomingEInvoiceStatus::Received,
            'recognition' => IncomingInvoiceRecognition::Extracted,
            'invoice_number' => 'RE-' . uniqid(), 'seller_name' => 'Irgendwer', 'currency' => 'EUR', 'amount_gross' => '119.00',
            'summary' => [],
        ]);
    }
}
