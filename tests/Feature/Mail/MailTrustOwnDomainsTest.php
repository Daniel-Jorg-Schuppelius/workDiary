<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustOwnDomainsTest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Models\Integration\IntegrationInboxItem;
use App\Models\Mail\EmailConnection;
use App\Models\Supplier\Supplier;
use App\Services\Mail\{MailHeaders, MailIntakeService, ParsedMessage};
use App\Services\Mail\Trust\OrganizationMailDomains;
use App\Settings\SettingsRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\WithOrganization;
use Tests\TestCase;

/**
 * Weitere eigene Domains der Echtheitsprüfung (Feature 214, MVP-2082): keine
 * Nachahmung mehr für die zweite Endung, fremder Server und fremde IBAN
 * gelten weiter; Freemail und Partei-Domains werden abgewiesen. Erfundene
 * Domains unter `.example` und `.test`, Beispiel-IBAN aus Dokumentationen.
 */
final class MailTrustOwnDomainsTest extends TestCase {
    use RefreshDatabase;
    use WithOrganization;

    private const string OTHER_IBAN = 'DE02120300000000202051';

    private int $sequence = 0;

    protected function setUp(): void {
        parent::setUp();
        Storage::fake('local');
        $this->setUpOrganization();
        OrganizationMailDomains::forget((int) $this->organization->id);
    }

    private function connection(): EmailConnection {
        return EmailConnection::query()->create([
            'organization_id' => $this->organization->id, 'name' => 'Eingang', 'host' => 'imap.firma.example', 'port' => 993,
            'encryption' => 'ssl', 'username' => 'eingang@firma.example', 'password' => 'geheim', 'folder' => 'INBOX',
            'active' => true, 'einvoice_intake' => false, 'authserv_ids' => 'mx.firma.example',
        ]);
    }

    /** @return list<string> Gründe des Urteils */
    private function reasons(EmailConnection $connection, string $from, string $body = 'Guten Tag.', bool $dmarcPass = true): array {
        $domain = substr($from, (int) strrpos($from, '@') + 1);
        $message = new ParsedMessage(
            messageId: '<own-domain-' . (++$this->sequence) . '@x>',
            uid: $this->sequence,
            fromEmail: $from,
            fromName: 'Absender',
            subject: 'Nachricht',
            body: $body,
            receivedAt: Carbon::now(),
            attachments: [],
            headers: MailHeaders::fromPairs([
                ['authentication-results', 'mx.firma.example; dmarc=' . ($dmarcPass ? 'pass' : 'none') . ' header.from=' . $domain],
            ]),
        );
        app(MailIntakeService::class)->intake($this->organization, $connection, $message);
        $item = IntegrationInboxItem::query()->where('external_id', $message->messageId)->sole();

        return array_values((array) ((($item->remote_snapshot ?? [])['trust'] ?? [])['reasons'] ?? []));
    }

    public function test_second_domain_is_no_lookalike_but_server_and_iban_checks_stay(): void {
        $admin = $this->orgAdmin();
        $connection = $this->connection();
        $this->assertContains('lookalike_own_domain', $this->reasons($connection, 'rechnung@firma.test'), 'Ohne Eintrag ahmt firma.test die eigene Domain nach.');

        $this->actingAs($admin)->put(route('admin.mail.own-domains.update'), ['domains' => "firma.test\nhttps://www.firma.test/kontakt"])
            ->assertRedirect()->assertSessionHas('success', __('mail_trust.own_domains.saved'));
        $this->organization->refresh();

        $this->assertSame(['firma.test'], app(SettingsRegistry::class)->effective(OrganizationMailDomains::OWN_DOMAINS_SETTING, $this->organization)->value);
        $this->assertContains('firma.test', app(OrganizationMailDomains::class)->for($this->organization)['own']);
        $this->assertSame([], $this->reasons($connection, 'rechnung@firma.test'));
        $this->assertContains('own_domain_foreign_server', $this->reasons($connection, 'chef@firma.test', dmarcPass: false));
        $this->assertContains('iban_own_domain', $this->reasons($connection, 'chef@firma.test', 'Bitte heute noch ' . self::OTHER_IBAN . ' anweisen.'));

        $this->actingAs($admin)->get(route('admin.mail.own-domains.edit'))->assertOk()
            ->assertSee('firma.test')->assertSee('firma.example');

        $this->actingAs($admin)->put(route('admin.mail.own-domains.update'), ['domains' => ''])->assertSessionHas('success');
        $this->organization->refresh();
        $this->assertNotContains('firma.test', app(OrganizationMailDomains::class)->for($this->organization)['own']);
    }

    public function test_freemail_party_and_invalid_domains_are_rejected(): void {
        $admin = $this->orgAdmin();
        Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Baustoffe Kranich', 'email' => 'rechnung@lieferant.example']);

        $this->actingAs($admin)->from(route('admin.mail.index'))
            ->put(route('admin.mail.own-domains.update'), ['domains' => "gmail.com\nlieferant.example\nkeine-domain"])
            ->assertSessionHasErrors('domains');

        $errors = session('errors')->get('domains');
        $this->assertContains(__('mail_trust.own_domains.error.freemail', ['domain' => 'gmail.com']), $errors);
        $this->assertContains(__('mail_trust.own_domains.error.party', ['domain' => 'lieferant.example']), $errors);
        $this->assertContains(__('mail_trust.own_domains.error.invalid', ['domain' => 'keine-domain']), $errors);
        $this->assertSame([], OrganizationMailDomains::configuredDomains($this->organization->refresh()));
    }

    public function test_shared_tenant_domain_counts_per_tenant(): void {
        // Die Regel liefert DomainHelper::SHARED_TENANT_SUFFIXES (common-toolkit 2.24).
        $this->assertSame('firma.onmicrosoft.com', OrganizationMailDomains::registrableOf('rechnung@Firma.onmicrosoft.com'));
        $this->assertSame('firma.example', OrganizationMailDomains::registrableOf('rechnung@mail.firma.example'));

        // Sicherheitsprüfung Welle 4: Ein eigenes Postfach unter onmicrosoft.com machte jeden fremden Tenant zur eigenen Domain.
        $connection = $this->connection();
        $scanner = $this->connection();
        $scanner->forceFill(['username' => 'scanner@firma.onmicrosoft.com'])->save();
        OrganizationMailDomains::forget((int) $this->organization->id);

        $own = app(OrganizationMailDomains::class)->for($this->organization)['own'];
        $this->assertContains('firma.onmicrosoft.com', $own);
        $this->assertNotContains('onmicrosoft.com', $own);

        $reasons = $this->reasons($connection, 'buchhaltung@lieferant-gmbh.onmicrosoft.com', 'Bitte an ' . self::OTHER_IBAN . ' überweisen.');
        $this->assertContains('iban_first', $reasons, 'Der fremde Tenant ist ein unbekannter Absender.');
        $this->assertNotContains('iban_own_domain', $reasons);

        $admin = $this->orgAdmin();
        $this->actingAs($admin)->from(route('admin.mail.index'))
            ->put(route('admin.mail.own-domains.update'), ['domains' => 'onmicrosoft.com'])
            ->assertSessionHasErrors('domains');
        $this->actingAs($admin)->put(route('admin.mail.own-domains.update'), ['domains' => 'firma.onmicrosoft.com'])->assertSessionHas('success');
        $this->assertSame(['firma.onmicrosoft.com'], OrganizationMailDomains::configuredDomains($this->organization->refresh()));
    }

    public function test_a_derived_domain_that_a_party_uses_is_no_own_domain(): void {
        // MVP-2103: Ein Postfach unter der Domain eines Lieferanten machte sonst dessen Absender zu eigenen.
        $connection = $this->connection();
        Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Baustoffe Kranich', 'email' => 'rechnung@firma.example']);
        OrganizationMailDomains::forget((int) $this->organization->id);

        $domains = app(OrganizationMailDomains::class)->for($this->organization);
        $this->assertNotContains('firma.example', $domains['own']);
        $this->assertSame(['firma.example'], $domains['conflicts']);
        $this->assertNotContains('iban_own_domain', $this->reasons($connection, 'chef@firma.example', 'Bitte heute noch ' . self::OTHER_IBAN . ' anweisen.'));

        $this->actingAs($this->orgAdmin())->get(route('admin.mail.own-domains.edit'))->assertOk()
            ->assertSee('data-own-domain-conflicts', false)
            ->assertSee(__('mail_trust.own_domains.conflicts', ['domains' => 'firma.example']))
            ->assertDontSee(__('mail_trust.own_domains.detected', ['domains' => 'firma.example']));
    }

    public function test_a_configured_domain_that_a_party_uses_later_is_no_own_domain(): void {
        // MVP-2119: Die Prüfung beim Eintragen allein reicht nicht — die Partei kann danach angelegt werden.
        $connection = $this->connection();
        $this->actingAs($this->orgAdmin())->put(route('admin.mail.own-domains.update'), ['domains' => 'firma.test'])->assertSessionHas('success');
        $this->organization->refresh();
        $this->assertContains('firma.test', app(OrganizationMailDomains::class)->for($this->organization)['own']);

        Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Baustoffe Kranich', 'email' => 'rechnung@firma.test']);
        OrganizationMailDomains::forget((int) $this->organization->id);

        $domains = app(OrganizationMailDomains::class)->for($this->organization);
        $this->assertNotContains('firma.test', $domains['own']);
        $this->assertSame(['firma.test'], $domains['conflicts']);
        $this->assertNotContains('iban_own_domain', $this->reasons($connection, 'chef@firma.test', 'Bitte heute noch ' . self::OTHER_IBAN . ' anweisen.'));
        $this->actingAs($this->orgAdmin())->get(route('admin.mail.own-domains.edit'))->assertOk()
            ->assertSee(__('mail_trust.own_domains.conflicts', ['domains' => 'firma.test']));
    }

    public function test_only_organization_admins_maintain_the_list(): void {
        $user = $this->orgUser();

        $this->actingAs($user)->get(route('admin.mail.own-domains.edit'))->assertForbidden();
        $this->actingAs($user)->put(route('admin.mail.own-domains.update'), ['domains' => 'firma.test'])->assertForbidden();
        $this->assertSame([], OrganizationMailDomains::configuredDomains($this->organization->refresh()));
    }
}
