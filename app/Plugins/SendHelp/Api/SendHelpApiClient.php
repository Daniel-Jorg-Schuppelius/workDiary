<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpApiClient.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Api;

use APIToolkit\API\Authentication\BearerAuthentication;
use App\Plugins\SendHelp\Exceptions\SendHelpApiException;
use App\Plugins\Support\{GuardsPluginApiResponses, PluginApiClient, PluginApiException, PluginHttpFactory};

/**
 * Client für die Schnittstelle `/api/v1/anbindung` von SendHelpWeb auf dem
 * `php-api-toolkit`-Fundament ({@see PluginApiClient}). Der Schlüssel der
 * Anbindung kommt als Bearer-Token. Tests ersetzen die {@see PluginHttpFactory}
 * durch {@see \Tests\Support\FakePluginHttp}.
 */
class SendHelpApiClient {
    use GuardsPluginApiResponses;

    private const string PATH = '/api/v1/anbindung';

    /** So viele Kennungen nimmt SendHelp bei „übernommen“ in einer Anfrage an. */
    public const int TAKEN_BATCH = 1000;

    private ?PluginApiClient $api = null;

    /**
     * @param  bool  $allowPrivateNetwork  Plugin-Einstellung „Private Adressen erlauben“ (SendHelp im eigenen Netz)
     */
    public function __construct(
        private readonly ?string $apiKey,
        private readonly ?string $baseUrl,
        private readonly bool $allowPrivateNetwork = false,
    ) {}

    public function isConfigured(): bool {
        return $this->apiKey !== null && trim($this->apiKey) !== ''
            && $this->baseUrl !== null && trim($this->baseUrl) !== '';
    }

    /** Erreichbarkeit und Schlüssel prüfen: die Liste der Betreuer ist klein und immer da. */
    public function probe(): void {
        $this->assertOk($this->api()->getResponse($this->url('/betreuer')), self::PATH . '/betreuer');
    }

    /**
     * Zeiten, die sich seit einem Stand geändert haben, die älteste Änderung
     * zuerst. Gelöschte kommen mit `geloescht: true` und nur ihrer Kennung.
     *
     * @return array{stand: int, weitere: bool, zeiten: list<array<string, mixed>>}
     */
    public function getTimes(int $since): array {
        $response = $this->api()->getResponse($this->url('/zeiten'), ['seit' => $since]);
        $this->assertOk($response, self::PATH . '/zeiten');

        $body = (array) $response->json();
        /** @var list<array<string, mixed>> $rows */
        $rows = array_values(array_filter((array) ($body['zeiten'] ?? []), 'is_array'));

        return [
            'stand' => is_numeric($body['stand'] ?? null) ? (int) $body['stand'] : $since,
            'weitere' => (bool) ($body['weitere'] ?? false),
            'zeiten' => $rows,
        ];
    }

    /**
     * Meldet SendHelp, welche Zeiten hier angekommen sind. Dort steht dann
     * „Übernommen“; gesperrt wird damit nichts.
     *
     * @param  list<string>  $ids  Kennungen der Zeiten
     */
    public function markTaken(array $ids): void {
        foreach (array_chunk($ids, self::TAKEN_BATCH) as $chunk) {
            $this->assertOk($this->api()->postJson($this->url('/zeiten/uebernommen'), ['kennungen' => $chunk]), self::PATH . '/zeiten/uebernommen');
        }
    }

    /**
     * Alle Kunden, wie SendHelp sie gerade führt.
     *
     * @return list<array<string, mixed>>
     */
    public function getCustomers(): array {
        $response = $this->api()->getResponse($this->url('/kunden'));
        $this->assertOk($response, self::PATH . '/kunden');

        /** @var list<array<string, mixed>> */
        return array_values(array_filter((array) $response->json(), 'is_array'));
    }

    /**
     * Setzt die Stammdaten eines Kunden. SendHelp ersetzt sie vollständig: Was
     * fehlt, wird dort geleert; nur dessen eigene Notiz bleibt.
     *
     * @param  array{name: string, fremdId: string, ansprechpartner: ?string, telefon: ?string, mail: ?string, anschrift: ?string, projekt: ?string, personen?: list<array{name: string, telefon: ?string, mail: ?string}>}  $data
     */
    public function updateCustomer(int $id, array $data): void {
        $this->assertOk($this->api()->putJson($this->url('/kunden/' . $id), $data), self::PATH . '/kunden/' . $id);
    }

    /**
     * Die Betreuer von SendHelp, nach ihrer E-Mail-Adresse — dieselbe, unter der
     * die Zeiten hier ihren Benutzer finden.
     *
     * @return array<string, int> E-Mail-Adresse in Kleinbuchstaben → Nummer in SendHelp
     */
    public function getSupporters(): array {
        $response = $this->api()->getResponse($this->url('/betreuer'));
        $this->assertOk($response, self::PATH . '/betreuer');

        $supporters = [];
        foreach ((array) $response->json() as $row) {
            $mail = is_array($row) && is_string($row['mail'] ?? null) ? mb_strtolower(trim($row['mail'])) : '';
            if ($mail !== '' && is_numeric($row['id'] ?? null)) {
                $supporters[$mail] = (int) $row['id'];
            }
        }

        return $supporters;
    }

    /**
     * Verweise auf Meldungen, die sich seit einem Stand geändert haben: Kunde,
     * Eingang, Dringlichkeit, Stand und Adresse. Den Text einer Meldung gibt
     * SendHelp über diese Schnittstelle nicht heraus.
     *
     * @return array{stand: int, weitere: bool, meldungen: list<array<string, mixed>>}
     */
    public function getReports(int $since): array {
        $response = $this->api()->getResponse($this->url('/meldungen'), ['seit' => $since]);
        $this->assertOk($response, self::PATH . '/meldungen');

        $body = (array) $response->json();
        /** @var list<array<string, mixed>> $rows */
        $rows = array_values(array_filter((array) ($body['meldungen'] ?? []), 'is_array'));

        return [
            'stand' => is_numeric($body['stand'] ?? null) ? (int) $body['stand'] : $since,
            'weitere' => (bool) ($body['weitere'] ?? false),
            'meldungen' => $rows,
        ];
    }

    /**
     * Termine aus SendHelp, die sich seit einem Stand geändert haben. Jeder
     * Termin einer Reihe kommt einzeln, abgesagte mit `geloescht: true`.
     *
     * @return array{stand: int, weitere: bool, termine: list<array<string, mixed>>}
     */
    public function getAppointments(int $since): array {
        $response = $this->api()->getResponse($this->url('/termine'), ['seit' => $since]);
        $this->assertOk($response, self::PATH . '/termine');

        $body = (array) $response->json();
        /** @var list<array<string, mixed>> $rows */
        $rows = array_values(array_filter((array) ($body['termine'] ?? []), 'is_array'));

        return [
            'stand' => is_numeric($body['stand'] ?? null) ? (int) $body['stand'] : $since,
            'weitere' => (bool) ($body['weitere'] ?? false),
            'termine' => $rows,
        ];
    }

    /**
     * Legt einen Termin dieses Programms in SendHelp an oder ersetzt ihn.
     *
     * @param  array{betreuerId: ?int, kundeId: ?int, beginn: string, minuten: int, titel: string, adresse: ?string}  $data
     */
    public function putForeignAppointment(string $id, array $data): void {
        $path = '/fremdtermine/' . rawurlencode($id);
        $this->assertOk($this->api()->putJson($this->url($path), $data), self::PATH . $path);
    }

    /** Nimmt ihn wieder weg. Schon weg (404) ist auch recht. */
    public function deleteForeignAppointment(string $id): void {
        $path = '/fremdtermine/' . rawurlencode($id);
        $response = $this->api()->deleteResponse($this->url($path));
        if ($response->status() !== 404) {
            $this->assertOk($response, self::PATH . $path);
        }
    }

    private function url(string $path): string {
        return rtrim((string) $this->baseUrl, '/') . self::PATH . $path;
    }

    // --- Fehlerbehandlung (GuardsPluginApiResponses) ----------------------

    /** @return class-string<PluginApiException> */
    protected function apiExceptionClass(): string {
        return SendHelpApiException::class;
    }

    protected function apiLabel(): string {
        return 'SendHelp';
    }

    private function api(): PluginApiClient {
        if ($this->api === null) {
            // Ausdrücklich statt aus dem Org-Kontext (der Scheduler läuft ohne); `null` lässt der Factory die Betreiber-Liste.
            $this->api = app(PluginHttpFactory::class)->client('sendhelp', rtrim((string) $this->baseUrl, '/'), allowPrivateNetwork: $this->allowPrivateNetwork ?: null);
            $this->api->setAuthentication(new BearerAuthentication((string) $this->apiKey));
        }

        return $this->api;
    }
}
