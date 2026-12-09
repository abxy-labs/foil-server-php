<?php

declare(strict_types=1);

namespace Foil\Server\Tests\Unit;

use Closure;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Foil\Server\Client;
use Foil\Server\Exception\FoilApiError;
use Foil\Server\Http\HttpClient;
use Foil\Server\Resource\AnomalyReason;
use Foil\Server\Resource\AnomalySide;
use Foil\Server\Resource\Session;
use Foil\Server\Resource\SessionEvaluation;
use Foil\Server\Tests\Support\FixtureLoader;
use Foil\Server\Tests\Support\JsonResponse;
use Foil\Server\Tests\Support\TestHttpClient;

final class SessionsEvaluateTest extends TestCase
{
    private const SESSION_ID = 'sid_0123456789abcdefghjkmnpqrs';

    public function testSendsOnlyTheGivenOptions(): void
    {
        $fixture = FixtureLoader::load('api/sessions/evaluate-ready.json');
        $bodies = [];
        $factory = new Psr17Factory();
        $httpClient = new TestHttpClient(static function (RequestInterface $request) use ($fixture, &$bodies) {
            self::assertSame('POST', $request->getMethod());
            self::assertSame('/v1/sessions/' . self::SESSION_ID . '/evaluate', $request->getUri()->getPath());
            self::assertSame('', $request->getUri()->getQuery());
            self::assertSame('Bearer sk_live_test', $request->getHeaderLine('Authorization'));
            self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
            $bodies[] = (string) $request->getBody();
            return JsonResponse::create($fixture);
        });

        $client = new Client(
            secretKey: 'sk_live_test',
            httpClient: $httpClient,
            requestFactory: $factory,
            streamFactory: $factory,
        );

        $client->sessions()->evaluate(self::SESSION_ID);
        $client->sessions()->evaluate(
            self::SESSION_ID,
            waitFor: 'fingerprint',
            timeoutMs: 0,
            clientUserId: 'user_123',
            clientApplicationId: 'app_123',
            clientSessionId: 'sess_123',
        );
        $client->sessions()->evaluate(self::SESSION_ID, clientUserId: 'user_123');

        self::assertSame('{}', $bodies[0]);
        self::assertSame(
            [
                'wait_for' => 'fingerprint',
                'timeout_ms' => 0,
                'client_user_id' => 'user_123',
                'client_application_id' => 'app_123',
                'client_session_id' => 'sess_123',
            ],
            json_decode($bodies[1], true, 512, JSON_THROW_ON_ERROR),
        );
        self::assertSame('{"client_user_id":"user_123"}', $bodies[2]);
    }

    public function testUrlEncodesTheSessionId(): void
    {
        $fixture = FixtureLoader::load('api/sessions/evaluate-ready.json');
        $factory = new Psr17Factory();
        $httpClient = new TestHttpClient(static function (RequestInterface $request) use ($fixture) {
            self::assertSame('/v1/sessions/sid%2F..%3Fx/evaluate', $request->getUri()->getPath());
            return JsonResponse::create($fixture);
        });

        $client = new Client(
            secretKey: 'sk_live_test',
            httpClient: $httpClient,
            requestFactory: $factory,
            streamFactory: $factory,
        );

        $client->sessions()->evaluate('sid/..?x');
    }

    public function testParsesAReadyEvaluation(): void
    {
        $fixture = FixtureLoader::load('api/sessions/evaluate-ready.json');
        $evaluation = $this->clientReturning($fixture)->sessions()->evaluate(self::SESSION_ID);

        self::assertInstanceOf(SessionEvaluation::class, $evaluation);
        self::assertInstanceOf(Session::class, $evaluation);
        self::assertSame('ready', $evaluation->status);
        self::assertSame(self::SESSION_ID, $evaluation->session_id);
        self::assertSame('2026-03-24T20:00:00.000Z', $evaluation->created_at);
        self::assertSame('user_123', $evaluation->client_user_id);
        self::assertSame('app_123', $evaluation->client_application_id);
        self::assertSame('sess_123', $evaluation->client_session_id);
        self::assertSame('vid_456789abcdefghjkmnpqrstvwx', $evaluation->visitor_fingerprint['id'] ?? null);

        self::assertNotNull($evaluation->device_cluster);
        self::assertSame('device_cluster', $evaluation->device_cluster->object);
        self::assertSame('dcl_7cyvmdfjs3rzznf8m65v3bv51m', $evaluation->device_cluster->id);
        self::assertSame(88, $evaluation->device_cluster->confidence);
        self::assertSame('fingerprint', $evaluation->device_cluster->matched_by);

        $decision = $evaluation->decision;
        self::assertNotNull($decision);
        self::assertSame('evt_23456789abcdefghjkmnpqrstv', $decision->event_id);
        self::assertSame('behavioral', $decision->phase);
        self::assertFalse($decision->is_provisional);
        self::assertSame('bot', $decision->automation->verdict);
        self::assertSame(94, $decision->automation->score);
        self::assertSame('elevated', $decision->anomaly->level);
        self::assertSame(71, $decision->anomaly->score);
        self::assertSame('elevated', $decision->anomaly->device->level);
        self::assertSame(71, $decision->anomaly->device->score);
        self::assertCount(1, $decision->anomaly->device->reasons);
        self::assertInstanceOf(AnomalyReason::class, $decision->anomaly->device->reasons[0]);
        self::assertSame('tampering', $decision->anomaly->device->reasons[0]->key);
        self::assertSame('Browser or app surfaces were modified', $decision->anomaly->device->reasons[0]->label);
        self::assertSame('clean', $decision->anomaly->network->level);
        self::assertSame([], $decision->anomaly->network->reasons);
        self::assertSame('2026-03-24T20:00:05.000Z', $decision->evaluated_at);

        self::assertSame('verified', $evaluation->web_bot_auth['status'] ?? null);
        self::assertSame('automation', $evaluation->attribution['labels'][0]['value'] ?? null);
        self::assertCount(5, $evaluation->highlights);
        self::assertSame('high_risk', $evaluation->runtime_integrity['tampering'] ?? null);
        self::assertSame('203.0.113.9', $evaluation->network['ip_address'] ?? null);
        self::assertSame('match', $evaluation->connection_fingerprint['user_agent_alignment'] ?? null);
        self::assertSame('https://example.com/signup', $evaluation->request['url'] ?? null);
        self::assertSame('Chromium', $evaluation->browser['name'] ?? null);
        self::assertSame('desktop', $evaluation->device['form_factor'] ?? null);

        self::assertNotNull($evaluation->embed);
        self::assertSame(0, $evaluation->embed->frame_depth);
        self::assertSame('top', $evaluation->embed->frame_type);
        self::assertFalse($evaluation->embed->cross_origin_parent);
        self::assertNull($evaluation->embed->sandbox_flags);
        self::assertTrue($evaluation->embed->frame_element_accessible);
        self::assertSame('browser', $evaluation->embed->host_env);
        self::assertNull($evaluation->embed->host_app_hint);
        self::assertNull($evaluation->embed->ancestor_origin);

        self::assertCount(4, $evaluation->signals_fired);
        self::assertSame('webdriver_detected', $evaluation->signals_fired[0]['signal']);

        self::assertSame($fixture['data'], $evaluation->toArray());
    }

    public function testParsesAPendingEvaluation(): void
    {
        $fixture = FixtureLoader::load('api/sessions/evaluate-pending.json');
        $evaluation = $this->clientReturning($fixture)->sessions()->evaluate(self::SESSION_ID, timeoutMs: 0);

        self::assertSame('pending', $evaluation->status);
        self::assertSame(self::SESSION_ID, $evaluation->session_id);
        self::assertSame('user_123', $evaluation->client_user_id);
        self::assertNull($evaluation->visitor_fingerprint);
        self::assertNull($evaluation->device_cluster);
        self::assertNull($evaluation->decision);
        self::assertNull($evaluation->attribution);
        self::assertNull($evaluation->web_bot_auth);
        self::assertSame([], $evaluation->highlights);
        self::assertNull($evaluation->runtime_integrity);
        self::assertNull($evaluation->network);
        self::assertNull($evaluation->connection_fingerprint);
        self::assertNull($evaluation->request);
        self::assertNull($evaluation->browser);
        self::assertNull($evaluation->device);
        self::assertNull($evaluation->embed);
        self::assertSame([], $evaluation->signals_fired);
        self::assertSame($fixture['data'], $evaluation->toArray());
    }

    public function testSessionParsesWithoutStatus(): void
    {
        $data = FixtureLoader::load('api/sessions/evaluate-ready.json')['data'];
        unset($data['status']);

        $session = Session::fromArray($data);

        self::assertNotInstanceOf(SessionEvaluation::class, $session);
        self::assertSame(self::SESSION_ID, $session->session_id);
        self::assertSame($data, $session->toArray());
    }

    public function testAnomalySideTreatsMissingReasonsAsEmpty(): void
    {
        $side = AnomalySide::fromArray(['level' => 'clean', 'score' => 0]);

        self::assertSame([], $side->reasons);
    }

    public function testExtendedTimeoutKeepsTheLongerOfConfiguredAndRequired(): void
    {
        self::assertNull(HttpClient::extendedTimeoutSeconds(null, 10.0));
        self::assertNull(HttpClient::extendedTimeoutSeconds(0, 10.0));
        self::assertSame(10.0, HttpClient::extendedTimeoutSeconds(3, 10.0));
        self::assertSame(20.0, HttpClient::extendedTimeoutSeconds(3.5, 20.0));
        self::assertSame(30.0, HttpClient::extendedTimeoutSeconds(30, 20.0));
    }

    public function testExtendsTheGuzzleTimeoutForEvaluateOnly(): void
    {
        $detailFixture = FixtureLoader::load('api/sessions/detail.json');
        $evaluateFixture = FixtureLoader::load('api/sessions/evaluate-ready.json');
        $timeouts = [];
        $client = $this->guzzleBackedClient(
            ['timeout' => 3],
            static function (RequestInterface $request, array $options) use ($detailFixture, $evaluateFixture, &$timeouts) {
                $timeouts[] = $options['timeout'] ?? null;
                return JsonResponse::create(str_ends_with($request->getUri()->getPath(), '/evaluate') ? $evaluateFixture : $detailFixture);
            },
        );

        $client->sessions()->evaluate(self::SESSION_ID);
        $client->sessions()->evaluate(self::SESSION_ID, timeoutMs: 15000);
        $client->sessions()->evaluate(self::SESSION_ID, timeoutMs: 0);
        $client->sessions()->get(self::SESSION_ID);

        self::assertSame([15.0, 25.0, 10.0, 3], $timeouts);
    }

    public function testKeepsALongerConfiguredGuzzleTimeout(): void
    {
        $fixture = FixtureLoader::load('api/sessions/evaluate-ready.json');
        $timeouts = [];
        $client = $this->guzzleBackedClient(
            ['timeout' => 30],
            static function (RequestInterface $request, array $options) use ($fixture, &$timeouts) {
                $timeouts[] = $options['timeout'] ?? null;
                return JsonResponse::create($fixture);
            },
        );

        $client->sessions()->evaluate(self::SESSION_ID, timeoutMs: 15000);

        self::assertSame([30.0], $timeouts);
    }

    public function testLeavesAnUnlimitedGuzzleTimeoutUnlimited(): void
    {
        $fixture = FixtureLoader::load('api/sessions/evaluate-ready.json');
        $timeouts = [];
        $client = $this->guzzleBackedClient(
            [],
            static function (RequestInterface $request, array $options) use ($fixture, &$timeouts) {
                $timeouts[] = $options['timeout'] ?? null;
                return JsonResponse::create($fixture);
            },
        );

        $client->sessions()->evaluate(self::SESSION_ID);

        self::assertSame([null], $timeouts);
    }

    public function testRateLimitedEvaluateRaisesFoilApiErrorThroughGuzzle(): void
    {
        $fixture = FixtureLoader::load('errors/rate-limited.json');
        $calls = 0;
        $client = $this->guzzleBackedClient(
            ['timeout' => 3],
            static function (RequestInterface $request, array $options) use ($fixture, &$calls) {
                $calls++;
                return JsonResponse::create($fixture, 429, [
                    'x-request-id' => $fixture['error']['request_id'],
                    'Retry-After' => '2',
                ]);
            },
        );

        try {
            $client->sessions()->evaluate(self::SESSION_ID, clientUserId: 'user_123');
            self::fail('Expected FoilApiError to be thrown.');
        } catch (FoilApiError $error) {
            self::assertSame(429, $error->status);
            self::assertSame('rate_limit.exceeded', $error->code);
            self::assertSame($fixture['error']['request_id'], $error->request_id);
            self::assertSame($fixture['error']['docs_url'], $error->docs_url);
            self::assertSame(2, $error->retry_after);
        }

        self::assertSame(1, $calls);
    }

    public function testRateLimitedEvaluateRaisesFoilApiErrorThroughPsr18Client(): void
    {
        $fixture = FixtureLoader::load('errors/rate-limited.json');
        $calls = 0;
        $factory = new Psr17Factory();
        $httpClient = new TestHttpClient(static function (RequestInterface $request) use ($fixture, &$calls) {
            $calls++;
            return JsonResponse::create($fixture, 429, ['Retry-After' => '2']);
        });

        $client = new Client(
            secretKey: 'sk_live_test',
            httpClient: $httpClient,
            requestFactory: $factory,
            streamFactory: $factory,
        );

        try {
            $client->sessions()->evaluate(self::SESSION_ID);
            self::fail('Expected FoilApiError to be thrown.');
        } catch (FoilApiError $error) {
            self::assertSame(429, $error->status);
            self::assertSame('rate_limit.exceeded', $error->code);
            self::assertSame($fixture['error']['request_id'], $error->request_id);
            self::assertSame(2, $error->retry_after);
        }

        self::assertSame(1, $calls);
    }

    /**
     * @param array<string, mixed> $fixture
     */
    private function clientReturning(array $fixture): Client
    {
        $factory = new Psr17Factory();

        return new Client(
            secretKey: 'sk_live_test',
            httpClient: new TestHttpClient(static fn (RequestInterface $request) => JsonResponse::create($fixture)),
            requestFactory: $factory,
            streamFactory: $factory,
        );
    }

    /**
     * @param array<string, mixed> $config
     * @param Closure(RequestInterface, array<string, mixed>): ResponseInterface $handler
     */
    private function guzzleBackedClient(array $config, Closure $handler): Client
    {
        $factory = new Psr17Factory();
        $stack = HandlerStack::create(
            static fn (RequestInterface $request, array $options) => Create::promiseFor($handler($request, $options)),
        );

        return new Client(
            secretKey: 'sk_live_test',
            httpClient: new GuzzleClient(['handler' => $stack] + $config),
            requestFactory: $factory,
            streamFactory: $factory,
        );
    }
}
