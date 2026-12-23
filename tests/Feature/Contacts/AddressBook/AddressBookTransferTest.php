<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AddressBookTransferTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Contacts\AddressBook;

use App\Enums\Stammdaten\ContactSalutation;
use App\Models\Contacts\AddressBookContact;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Services\Contacts\AddressBook\Transfer\AddressBookImport;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Import und Export des Adressbuchs (MVP-2086): vCard und CSV aus Outlook
 * oder Google landen nach einer Vorschau mit Dublettenbefund im persönlichen
 * Adressbuch; nichts davon legt Kunden an. Export nur, was sichtbar ist.
 */
final class AddressBookTransferTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string VCARDS = <<<'VCF'
        BEGIN:VCARD
        VERSION:3.0
        N:Alt;Anna;;;
        FN:Anna Alt
        EMAIL;TYPE=work:anna@example.test
        TEL;TYPE=cell:0170 1111
        END:VCARD
        BEGIN:VCARD
        VERSION:4.0
        FN:Gemeinsam GmbH
        ORG:Gemeinsam GmbH
        EMAIL:info@example.test
        END:VCARD
        BEGIN:VCARD
        VERSION:3.0
        N:Neu;Nora;;Frau Dr.;
        FN:Dr. Nora Neu
        ORG:Neu Planung;Technik
        TITLE:Projektleitung
        EMAIL;TYPE=home:nora.privat@example.test
        EMAIL;TYPE=work:nora@example.test
        TEL;TYPE=work,voice:0221 2222
        ADR;TYPE=work:;;Ringstraße 3;Köln;;50667;Deutschland
        NOTE:Kennt die Baustelle
        END:VCARD
        BEGIN:VCARD
        VERSION:2.1
        N:Neu;Nora
        EMAIL;INTERNET:nora@example.test
        END:VCARD
        BEGIN:VCARD
        VERSION:3.0
        FN:
        TEL:0123
        END:VCARD
        VCF;

    protected function setUp(): void {
        parent::setUp();
        $this->setUpOrganization();
        // Bis der Alias in config/morph-map.php steht (morph-map:generate).
        Relation::morphMap(['address_book_contacts' => AddressBookContact::class]);
    }

    /** @return TestResponse<\Symfony\Component\HttpFoundation\Response> */
    private function preview(User $user, string $name, string $content): TestResponse {
        return $this->actingAs($user)->post(route('address-book.import.preview'), [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);
    }

    public function test_vcard_import_shows_duplicates_before_saving_anything(): void {
        $user = $this->orgUser();
        AddressBookContact::factory()->personalOf($user)->create(['email' => 'anna@example.test', 'mobile' => null]);
        AddressBookContact::factory()->shared($this->orgUser())->create(['email' => 'info@example.test']);

        $response = $this->preview($user, 'kontakte.vcf', self::VCARDS)->assertOk()->assertSee(__('address_book.import.preview_title'));

        $preview = $response->viewData('preview');
        $this->assertSame([
            AddressBookImport::DUPLICATE_PERSONAL,
            AddressBookImport::DUPLICATE_SHARED,
            AddressBookImport::NEW,
            AddressBookImport::DUPLICATE_FILE,
            AddressBookImport::INVALID,
        ], array_column($preview, 'status'));
        $this->assertSame(2, AddressBookContact::query()->count());

        $nora = $preview[2]['data'];
        $this->assertSame(ContactSalutation::Ms->value, $nora['contact_salutation']);
        $this->assertSame('Dr.', $nora['contact_title']);
        $this->assertSame('Nora', $nora['contact_first_name']);
        $this->assertSame('Neu Planung', $nora['company']);
        $this->assertSame('Projektleitung', $nora['job_title']);
        $this->assertSame('nora@example.test', $nora['email']);
        $this->assertSame('0221 2222', $nora['phone']);
        $this->assertSame('DE', $nora['country']);
    }

    public function test_confirmed_import_follows_the_decisions(): void {
        $user = $this->orgUser();
        $existing = AddressBookContact::factory()->personalOf($user)->create(['email' => 'anna@example.test', 'mobile' => null]);
        AddressBookContact::factory()->shared($this->orgUser())->create(['email' => 'info@example.test']);
        $response = $this->preview($user, 'kontakte.vcf', self::VCARDS)->assertOk();

        $this->actingAs($user)->post(route('address-book.import.store'), [
            'rows' => $response->viewData('payload'),
            'decisions' => [0 => AddressBookImport::UPDATE, 1 => AddressBookImport::CREATE],
        ])->assertRedirect(route('address-book.index', ['book' => 'personal']))
            ->assertSessionHas('success', __('address_book.import.done', ['created' => 2, 'updated' => 1, 'skipped' => 1, 'changed' => 0, 'invalid' => 1]));

        $this->assertSame('0170 1111', $existing->fresh()?->mobile);
        $nora = AddressBookContact::query()->personalOf($user)->where('email', 'nora@example.test')->sole();
        $this->assertSame('Dr. Nora Neu', $nora->contact_name);
        $this->assertSame(['Ringstraße 3', '50667 Köln'], $nora->postalAddressLines());
        $this->assertSame(1, AddressBookContact::query()->personalOf($user)->where('email', 'info@example.test')->count());
        $this->assertSame(0, Customer::query()->count(), 'Import legt nie Kunden an.');
    }

    public function test_rows_changed_since_the_preview_are_skipped(): void {
        $user = $this->orgUser();
        $existing = AddressBookContact::factory()->personalOf($user)->create(['email' => 'anna@example.test', 'mobile' => '0170 0000']);
        $response = $this->preview($user, 'kontakte.vcf', self::VCARDS)->assertOk();

        $this->actingAs($user)->put(route('address-book.update', $existing), ['email' => 'anna@example.test', 'mobile' => '0170 5555', 'version' => 1])->assertRedirect();

        $this->actingAs($user)->post(route('address-book.import.store'), [
            'rows' => $response->viewData('payload'),
            'decisions' => [0 => AddressBookImport::UPDATE],
        ])->assertSessionHas('success', __('address_book.import.done', ['created' => 2, 'updated' => 0, 'skipped' => 1, 'changed' => 1, 'invalid' => 1]));

        $this->assertSame('0170 5555', $existing->fresh()?->mobile);
    }

    public function test_german_outlook_csv_in_windows_1252(): void {
        $user = $this->orgUser();
        $csv = implode("\r\n", [
            '"Anrede";"Vorname";"Weitere Vornamen";"Nachname";"Firma";"Position";"Straße geschäftlich";"Ort geschäftlich";"Postleitzahl geschäftlich";"Land/Region geschäftlich";"Telefon geschäftlich";"Mobiltelefon";"E-Mail-Adresse";"Notizen"',
            '"Herr Dr.";"Jürgen";"";"Müller";"Müller Bau";"Bauleitung";"Hauptstraße 5";"Köln";"50667";"Deutschland";"0221 123";"0170 999";"Juergen@Example.test";"Rückruf vormittags"',
            '"";"";"";"";"Nur Firma AG";"";"";"";"";"";"";"";"";""',
        ]) . "\r\n";

        $response = $this->preview($user, 'outlook.csv', (string) mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'))->assertOk();
        $preview = $response->viewData('preview');
        $this->assertSame([AddressBookImport::NEW, AddressBookImport::NEW], array_column($preview, 'status'));

        $this->actingAs($user)->post(route('address-book.import.store'), ['rows' => $response->viewData('payload')])->assertRedirect();

        $juergen = AddressBookContact::query()->where('email', 'juergen@example.test')->sole();
        $this->assertSame(ContactSalutation::Mr, $juergen->contact_salutation);
        $this->assertSame('Dr. Jürgen Müller', $juergen->contact_name);
        $this->assertSame('Bauleitung', $juergen->job_title);
        $this->assertSame('Rückruf vormittags', $juergen->note);
        $this->assertSame(['Hauptstraße 5', '50667 Köln'], $juergen->postalAddressLines());
        $this->assertSame('Nur Firma AG', AddressBookContact::query()->whereNull('email')->sole()->displayName());
    }

    public function test_unreadable_or_empty_files_are_rejected(): void {
        $user = $this->orgUser();

        $this->preview($user, 'leer.csv', "\"Vorname\";\"Nachname\"\r\n")->assertSessionHasErrors('file');
        $this->actingAs($user)->post(route('address-book.import.store'), ['rows' => '{"kein":"Import"}'])->assertSessionHasErrors('rows');
        $this->assertSame(0, AddressBookContact::query()->count());
    }

    public function test_export_contains_only_visible_contacts(): void {
        $user = $this->orgUser();
        $colleague = $this->orgUser();
        AddressBookContact::factory()->personalOf($user)->create(['contact_first_name' => 'Eigene', 'contact_last_name' => 'Person', 'email' => 'eigen@example.test', 'company' => '=Formel GmbH']);
        AddressBookContact::factory()->shared($colleague)->create(['email' => 'gemeinsam@example.test']);
        AddressBookContact::factory()->personalOf($colleague)->create(['email' => 'fremd@example.test']);

        $vcf = $this->actingAs($user)->get(route('address-book.export', ['format' => 'vcf']))->assertOk();
        $this->assertStringContainsString('text/vcard', (string) $vcf->headers->get('Content-Type'));
        $body = (string) $vcf->getContent();
        $this->assertStringContainsString('EMAIL;TYPE=work:eigen@example.test', $body);
        $this->assertStringContainsString('gemeinsam@example.test', $body);
        $this->assertStringNotContainsString('fremd@example.test', $body);
        $this->assertStringContainsString('VERSION:3.0', $body);

        $csv = $this->actingAs($user)->get(route('address-book.export', ['format' => 'csv', 'book' => 'personal']))->assertOk()->streamedContent();
        $this->assertStringContainsString('eigen@example.test', $csv);
        $this->assertStringContainsString("'=Formel GmbH", $csv);
        $this->assertStringNotContainsString('gemeinsam@example.test', $csv);
        $this->assertStringNotContainsString('fremd@example.test', $csv);
    }

    public function test_exported_vcard_reads_back_in(): void {
        $user = $this->orgUser();
        AddressBookContact::factory()->personalOf($user)->create(['contact_first_name' => 'Rita', 'contact_last_name' => 'Rund', 'email' => 'rita@example.test', 'job_title' => 'Einkauf']);
        $vcf = (string) $this->actingAs($user)->get(route('address-book.export', ['format' => 'vcf']))->getContent();
        $other = $this->orgUser();

        $preview = $this->preview($other, 'export.vcf', $vcf)->assertOk()->viewData('preview');

        $this->assertSame(AddressBookImport::NEW, $preview[0]['status']);
        $this->assertSame('Rita', $preview[0]['data']['contact_first_name']);
        $this->assertSame('Einkauf', $preview[0]['data']['job_title']);
    }
}
