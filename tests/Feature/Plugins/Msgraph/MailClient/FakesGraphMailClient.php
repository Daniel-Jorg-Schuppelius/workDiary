<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : FakesGraphMailClient.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Feature\Plugins\Msgraph\MailClient;

use App\Enums\MailClient\MailAccountStatus;
use App\Models\MailClient\MailAccount;
use App\Models\Platform\User;
use App\Plugins\Msgraph\Api\MsgraphMailboxOAuth;
use App\Plugins\PluginManager;
use App\Plugins\Support\PluginSettingsMemo;
use App\Services\Licensing\ModuleExtensions;
use Carbon\Carbon;
use Closure;
use GuzzleHttp\{Client as GuzzleClient, HandlerStack};
use GuzzleHttp\Psr7\Response as Psr7Response;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Tests\Concerns\{WithOrganization, WithPluginSecrets};
use Tests\Support\FakePluginHttp;

/**
 * Gemeinsame Bausteine der Graph-Mailclient-Tests: Plugin eingeschaltet und
 * konfiguriert, Konten mit Token, eine Graph-Attrappe mit Routen nach
 * Methode und Teil-URL und ein gezählter Token-Endpunkt.
 */
trait FakesGraphMailClient {
    use WithOrganization;
    use WithPluginSecrets;

    /** @var list<array{method: string, url: string, headers: array<array<string>>, body: string}> */
    protected array $graphRequests = [];

    protected int $tokenCalls = 0;

    protected function setUpGraphMailClient(): void {
        Carbon::setTestNow('2026-12-17 10:00:00');
        $this->setUpOrganization();
        $this->pluginSecret('msgraph', ['client_id' => 'test-client', 'client_secret' => 'test-secret']);
        $this->flushPluginState();
        // Nie gegen den echten Token-Endpunkt: ohne erwartete Antwort bricht jeder Aufruf ab.
        $this->fakeTokenEndpoint([]);
    }

    protected function flushPluginState(): void {
        app(PluginSettingsMemo::class)->flush();
        app(PluginManager::class)->flushRuntimeCaches();
        app(ModuleExtensions::class)->flush();
    }

    /** @param  array<string, mixed>  $attributes */
    protected function graphAccount(User $user, array $attributes = [], bool $shared = false): MailAccount {
        $factory = $shared ? MailAccount::factory()->sharedBy($user) : MailAccount::factory()->personalOf($user);

        return $factory->create($attributes + [
            'provider' => 'msgraph',
            'status' => MailAccountStatus::Active,
            'email_address' => $shared ? 'team@example.test' : 'anna@example.test',
            'oauth_access_token' => 'access-1',
            'oauth_refresh_token' => 'refresh-1',
            // Das Toolkit prüft den Ablauf gegen die echte Uhr, nicht gegen Carbon::setTestNow().
            'oauth_expires_at' => Carbon::parse('2030-01-01 00:00:00'),
            'oauth_user_id' => $user->id,
        ]);
    }

    /**
     * Graph-Attrappe: die erste Route mit passender Methode und Teil-URL
     * (URL-dekodiert) antwortet; eine Anfrage ohne Route bricht den Test ab.
     *
     * @param  list<array{0: string, 1: string, 2: array<mixed>|Psr7Response|Closure(RequestInterface): Psr7Response}>  $routes
     * @param  array<string, mixed>  $extraStubs  weitere Hosts (Upload-Session)
     */
    protected function fakeGraph(array $routes, array $extraStubs = []): FakePluginHttp {
        return FakePluginHttp::fake($extraStubs + ['graph.microsoft.com/*' => function (RequestInterface $request) use ($routes): Psr7Response {
            $url = urldecode((string) $request->getUri());
            $this->graphRequests[] = ['method' => $request->getMethod(), 'url' => $url, 'headers' => $request->getHeaders(), 'body' => (string) $request->getBody()];
            foreach ($routes as [$method, $needle, $answer]) {
                if ($request->getMethod() !== $method || ! str_contains($url, $needle)) {
                    continue;
                }
                if ($answer instanceof Closure) {
                    return $answer($request);
                }
                if ($answer instanceof Psr7Response) {
                    $answer->getBody()->rewind();

                    return $answer;
                }

                return FakePluginHttp::response($answer);
            }

            throw new RuntimeException('Graph-Attrappe ohne Route: ' . $request->getMethod() . ' ' . $url);
        }]);
    }

    /**
     * Antwort auf `$batch`: je Teilanfrage die erste passende Teil-URL;
     * `null` = 404, eine Zahl = Status ohne Inhalt.
     *
     * @param  array<string, array<mixed>|int|null>  $answers
     */
    protected static function graphBatch(array $answers): Closure {
        return static function (RequestInterface $request) use ($answers): Psr7Response {
            $payload = json_decode((string) $request->getBody(), true);
            $responses = [];
            foreach ($payload['requests'] ?? [] as $part) {
                $url = urldecode((string) $part['url']);
                $status = 404;
                $body = ['error' => ['code' => 'ErrorItemNotFound']];
                foreach ($answers as $needle => $answer) {
                    if (str_contains($url, (string) $needle)) {
                        [$status, $body] = is_array($answer) ? [200, $answer] : ($answer === null ? [404, $body] : [$answer, ['error' => ['code' => 'Status' . $answer]]]);
                        break;
                    }
                }
                $responses[] = ['id' => $part['id'], 'status' => $status, 'body' => $body];
            }

            return FakePluginHttp::response(['responses' => $responses]);
        };
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected static function graphMessage(string $id, array $overrides = []): array {
        return $overrides + [
            'id' => $id,
            'internetMessageId' => '<' . $id . '@example.test>',
            'conversationId' => 'conv-' . $id,
            'subject' => 'Betreff ' . $id,
            'from' => ['emailAddress' => ['name' => 'Berta Beispiel', 'address' => 'berta@example.test']],
            'toRecipients' => [['emailAddress' => ['name' => 'Anna Beispiel', 'address' => 'anna@example.test']]],
            'ccRecipients' => [],
            'bccRecipients' => [],
            'replyTo' => [],
            'sentDateTime' => '2026-12-16T09:00:00Z',
            'receivedDateTime' => '2026-12-16T09:01:00Z',
            'bodyPreview' => 'Vorschau ' . $id,
            'isRead' => false,
            'flag' => ['flagStatus' => 'notFlagged'],
            'hasAttachments' => false,
        ];
    }

    /**
     * Token-Endpunkt des Postfach-Grants; jede Antwort genau einmal, ein
     * weiterer Aufruf bricht ab.
     *
     * @param  list<Psr7Response>  $responses
     */
    protected function fakeTokenEndpoint(array $responses): void {
        $queue = $responses;
        $handler = function (RequestInterface $request) use (&$queue): \GuzzleHttp\Promise\PromiseInterface {
            $this->tokenCalls++;
            $next = array_shift($queue);
            if ($next === null) {
                throw new RuntimeException('Token-Endpunkt öfter gerufen als erwartet.');
            }

            return \GuzzleHttp\Promise\Create::promiseFor($next);
        };
        app()->instance(MsgraphMailboxOAuth::class, new MsgraphMailboxOAuth(new GuzzleClient(['handler' => HandlerStack::create($handler)])));
    }

    /** @param  array<string, mixed>  $payload */
    protected static function tokenResponse(array $payload, int $status = 200): Psr7Response {
        return new Psr7Response($status, ['Content-Type' => 'application/json'], (string) json_encode($payload));
    }

    /** @return list<array{method: string, url: string, headers: array<array<string>>, body: string}> */
    protected function graphRequestsMatching(string $method, string $needle): array {
        return array_values(array_filter($this->graphRequests, static fn (array $r): bool => $r['method'] === $method && str_contains($r['url'], $needle)));
    }
}
