<?php
/*
 * Created on   : Thu Dec 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DiaryEntryCardTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\User\Permission;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Blade, DB};
use Tests\Concerns\{BuildsPolicyActors, WithOrganization};
use Tests\TestCase;

/** MVP-1968: Die Karte im Auftragsbuch nennt Nummer, Titel und — wer den Auftrag öffnen darf — den Kunden. */
final class DiaryEntryCardTest extends TestCase {
    use BuildsPolicyActors;
    use RefreshDatabase;
    use WithOrganization;

    private User $worker;

    private User $colleague;

    protected function setUp(): void {
        parent::setUp();
        $this->travelTo('2027-07-12 10:00:00');
        $this->setUpOrganization();
        $this->worker = $this->orgUser();
        $this->colleague = $this->orgUser();
    }

    /** @param array<string, mixed> $attributes */
    private function order(User $owner, array $attributes = []): DiaryEntry {
        return DiaryEntry::factory()->for($owner)->create($attributes + [
            'organization_id' => $this->organization->id, 'start_at' => now(), 'end_at' => now()->addHour(), 'title' => 'Pumpe tauschen', 'content' => 'Dichtung mitbringen',
            'customer_id' => Customer::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Alpha & Söhne'])->id,
        ]);
    }

    public function test_the_card_names_number_title_and_customer(): void {
        $entry = $this->order($this->worker);

        $this->actingAs($this->worker)->get(route('diary.index'))->assertOk()
            ->assertSee('#' . $entry->id)->assertSee('Pumpe tauschen')->assertSee('Dichtung mitbringen')->assertSee('Alpha & Söhne');
        // Ohne Titel steht nur die Nummer.
        $entry->update(['title' => null]);
        $this->get(route('diary.index'))->assertOk()->assertSee('#' . $entry->id)->assertDontSee('Pumpe tauschen');
    }

    public function test_the_customer_of_a_colleagues_order_stays_hidden(): void {
        $this->order($this->colleague);

        $this->actingAs($this->worker)->get(route('diary.index'))->assertOk()->assertSee('Pumpe tauschen')->assertDontSee('Alpha & Söhne');

        $viewer = $this->orgUser();
        $this->grantPermissions($viewer, [Permission::DiaryViewAny]);
        $this->actingAs($viewer)->get(route('diary.index'))->assertOk()->assertSee('Alpha & Söhne');
    }

    public function test_the_named_reviewer_may_open_the_order_from_the_list(): void {
        $entry = $this->order($this->colleague, ['reviewer_user_id' => $this->worker->id]);

        $this->actingAs($this->worker)->get(route('diary.index'))->assertOk()->assertSee(route('diary.show', $entry), false)->assertSee('Alpha & Söhne');
    }

    public function test_hits_are_marked_in_the_text_not_in_its_markup(): void {
        $render = fn (string $text, string $needle): string => trim(Blade::render('<x-highlight :text="$text" :needle="$needle" />', compact('text', 'needle')));

        $this->assertSame('<mark class="bg-warning/40 px-0.5 rounded">Pumpe</mark> &lt;b&gt; tauschen', $render('Pumpe <b> tauschen', 'pumpe'));
        $this->assertSame('Alpha &amp; Söhne', $render('Alpha & Söhne', 'amp'));
        $this->assertSame('Alpha <mark class="bg-warning/40 px-0.5 rounded">&amp; S</mark>öhne', $render('Alpha & Söhne', '& s'));
        $this->assertSame('10 % (<mark class="bg-warning/40 px-0.5 rounded">*</mark>)', $render('10 % (*)', '*'));
        $this->assertSame('ohne Suche', $render('ohne Suche', ''));

        $this->order($this->worker);
        $this->actingAs($this->worker)->get(route('diary.index', ['q' => 'tauschen']))->assertOk()->assertSee('Pumpe <mark class="bg-warning/40 px-0.5 rounded">tauschen</mark>', false);
    }

    /** Titel, Nummer und Kunde kosten keine Abfrage je Karte. */
    public function test_more_cards_need_no_more_queries(): void {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->worker)->get(route('diary.index'))->assertOk();
            DB::disableQueryLog();

            return count(array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'], 'customers')));
        };
        $this->order($this->worker);
        $one = $count();
        foreach (range(1, 4) as $i) {
            $this->order($this->worker);
        }

        $this->assertSame($one, $count());
    }
}
