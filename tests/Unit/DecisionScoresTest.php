<?php

declare(strict_types=1);

namespace Foil\Server\Tests\Unit;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Foil\Server\Client;
use Foil\Server\Tests\Support\FixtureLoader;
use Foil\Server\Tests\Support\JsonResponse;
use Foil\Server\Tests\Support\TestHttpClient;
use Foil\Server\Webhooks;

/**
 * Decisions on session detail, session list, fingerprint activity and webhook payloads are plain arrays, so the
 * automation and anomaly scores must come through untouched whether they are present, null or absent.
 */
final class DecisionScoresTest extends TestCase
{
    private const SESSION_ID = 'sid_0123456789abcdefghjkmnpqrs';
    private const VISITOR_ID = 'vid_456789abcdefghjkmnpqrstvwx';

    private const AUTOMATION = ['verdict' => 'bot', 'score' => 94];

    private const ANOMALY_WITH_REASONS = [
        'level' => 'elevated',
        'score' => 71,
        'device' => ['level' => 'clean', 'score' => 3, 'reasons' => []],
        'network' => [
            'level' => 'elevated',
            'score' => 71,
            'reasons' => [['key' => 'vpn', 'label' => 'Routed through a VPN']],
        ],
    ];

    private const ANOMALY = [
        'level' => 'notice',
        'score' => 31,
        'device' => ['level' => 'clean', 'score' => 4],
        'network' => ['level' => 'notice', 'score' => 31],
    ];

    public function testSessionDetailCarriesScoresOnCurrentAndPreviousDecisions(): void
    {
        $fixture = FixtureLoader::load('api/sessions/detail.json');
        $fixture['data']['decision']['automation'] = self::AUTOMATION;
        $fixture['data']['decision']['anomaly'] = self::ANOMALY_WITH_REASONS;
        $fixture['data']['previous_decisions'][0]['automation'] = ['verdict' => 'inconclusive', 'score' => 41];
        $fixture['data']['previous_decisions'][0]['anomaly'] = self::ANOMALY;

        $client = $this->clientReturning($fixture);

        foreach ([
            $client->sessions()->get(self::SESSION_ID),
            $client->sessions()->attachClientUser(self::SESSION_ID, 'user_123'),
        ] as $session) {
            self::assertSame(self::AUTOMATION, $session->decision['automation']);
            self::assertSame(self::ANOMALY_WITH_REASONS, $session->decision['anomaly']);
            self::assertSame('vpn', $session->decision['anomaly']['network']['reasons'][0]['key']);
            self::assertSame(['verdict' => 'inconclusive', 'score' => 41], $session->previous_decisions[0]['automation']);
            self::assertSame(self::ANOMALY, $session->previous_decisions[0]['anomaly']);
            self::assertArrayNotHasKey('reasons', $session->previous_decisions[0]['anomaly']['device']);
            self::assertSame($fixture['data']['decision'], $session->toArray()['decision']);
            self::assertSame($fixture['data']['previous_decisions'], $session->toArray()['previous_decisions']);
        }
    }

    public function testSessionDetailAcceptsAbsentAndNullScores(): void
    {
        $absent = FixtureLoader::load('api/sessions/detail.json');
        $session = $this->clientReturning($absent)->sessions()->get(self::SESSION_ID);
        self::assertArrayNotHasKey('automation', $session->decision);
        self::assertArrayNotHasKey('anomaly', $session->decision);
        self::assertNull($session->decision['automation'] ?? null);
        self::assertSame($absent['data']['decision'], $session->decision);

        $null = $absent;
        $null['data']['decision']['automation'] = null;
        $null['data']['decision']['anomaly'] = null;
        $null['data']['previous_decisions'][0]['automation'] = null;
        $null['data']['previous_decisions'][0]['anomaly'] = null;
        $session = $this->clientReturning($null)->sessions()->get(self::SESSION_ID);
        self::assertArrayHasKey('automation', $session->decision);
        self::assertNull($session->decision['automation']);
        self::assertNull($session->decision['anomaly']);
        self::assertNull($session->previous_decisions[0]['automation']);
        self::assertNull($session->previous_decisions[0]['anomaly']);
    }

    public function testSessionListLatestDecisionCarriesScores(): void
    {
        $fixture = FixtureLoader::load('api/sessions/list.json');
        $fixture['data'][0]['latest_decision']['automation'] = self::AUTOMATION;
        $fixture['data'][0]['latest_decision']['anomaly'] = self::ANOMALY;

        $page = $this->clientReturning($fixture)->sessions()->list();
        self::assertSame(self::AUTOMATION, $page->items[0]->latest_decision['automation']);
        self::assertSame(self::ANOMALY, $page->items[0]->latest_decision['anomaly']);
        self::assertSame($fixture['data'][0]['latest_decision'], $page->items[0]->toArray()['latest_decision']);
    }

    public function testSessionListLatestDecisionAcceptsAbsentAndNullScores(): void
    {
        $absent = FixtureLoader::load('api/sessions/list.json');
        $page = $this->clientReturning($absent)->sessions()->list();
        self::assertArrayNotHasKey('automation', $page->items[0]->latest_decision);
        self::assertArrayNotHasKey('anomaly', $page->items[0]->latest_decision);

        $null = $absent;
        $null['data'][0]['latest_decision']['automation'] = null;
        $null['data'][0]['latest_decision']['anomaly'] = null;
        $page = $this->clientReturning($null)->sessions()->list();
        self::assertArrayHasKey('automation', $page->items[0]->latest_decision);
        self::assertNull($page->items[0]->latest_decision['automation']);
        self::assertNull($page->items[0]->latest_decision['anomaly']);
    }

    public function testFingerprintActivityDecisionCarriesScores(): void
    {
        $fixture = FixtureLoader::load('api/fingerprints/detail.json');
        $fixture['data']['activity']['sessions'][0]['decision']['automation'] = self::AUTOMATION;
        $fixture['data']['activity']['sessions'][0]['decision']['anomaly'] = self::ANOMALY;

        $fingerprint = $this->clientReturning($fixture)->fingerprints()->get(self::VISITOR_ID);
        $decision = $fingerprint->activity['sessions'][0]['decision'];
        self::assertSame(self::AUTOMATION, $decision['automation']);
        self::assertSame(self::ANOMALY, $decision['anomaly']);
        self::assertSame($fixture['data']['activity'], $fingerprint->toArray()['activity']);
    }

    public function testFingerprintActivityDecisionAcceptsAbsentAndNullScores(): void
    {
        $absent = FixtureLoader::load('api/fingerprints/detail.json');
        $fingerprint = $this->clientReturning($absent)->fingerprints()->get(self::VISITOR_ID);
        self::assertArrayNotHasKey('automation', $fingerprint->activity['sessions'][0]['decision']);
        self::assertArrayNotHasKey('anomaly', $fingerprint->activity['sessions'][0]['decision']);

        $null = $absent;
        $null['data']['activity']['sessions'][0]['decision']['automation'] = null;
        $null['data']['activity']['sessions'][0]['decision']['anomaly'] = null;
        $fingerprint = $this->clientReturning($null)->fingerprints()->get(self::VISITOR_ID);
        $decision = $fingerprint->activity['sessions'][0]['decision'];
        self::assertArrayHasKey('automation', $decision);
        self::assertNull($decision['automation']);
        self::assertNull($decision['anomaly']);
    }

    public function testWebhookSessionResultDecisionCarriesScores(): void
    {
        $event = $this->sessionResultEvent(['automation' => self::AUTOMATION, 'anomaly' => self::ANOMALY]);
        $fixture = FixtureLoader::load('webhooks/signature.json');
        $rawBody = json_encode($event, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $fixture['timestamp'] . '.' . $rawBody, $fixture['secret']);

        $parsed = Webhooks::verifyAndParseWebhookEvent(
            $fixture['secret'],
            $fixture['timestamp'],
            $rawBody,
            $signature,
            nowSeconds: $fixture['now_seconds'],
        );

        self::assertSame(self::AUTOMATION, $parsed['data']['decision']['automation']);
        self::assertSame(self::ANOMALY, $parsed['data']['decision']['anomaly']);
        self::assertSame($event, $parsed);
    }

    public function testWebhookSessionResultDecisionAcceptsAbsentAndNullScores(): void
    {
        $absent = Webhooks::parseWebhookEvent(json_encode($this->sessionResultEvent([]), JSON_THROW_ON_ERROR));
        self::assertArrayNotHasKey('automation', $absent['data']['decision']);
        self::assertArrayNotHasKey('anomaly', $absent['data']['decision']);
        self::assertSame('bot', $absent['data']['decision']['verdict']);

        $null = Webhooks::parseWebhookEvent(json_encode(
            $this->sessionResultEvent(['automation' => null, 'anomaly' => null]),
            JSON_THROW_ON_ERROR,
        ));
        self::assertArrayHasKey('automation', $null['data']['decision']);
        self::assertNull($null['data']['decision']['automation']);
        self::assertNull($null['data']['decision']['anomaly']);
    }

    private const LEGACY_DECISION_FIELDS = ['verdict', 'risk_score', 'manipulation'];

    private const LEGACY_SESSION_DETAIL_DECISION_FIELDS = ['automation_status', 'risk_score'];

    public function testSplitOnlySessionDetailOmitsLegacyFields(): void
    {
        $fixture = FixtureLoader::load('api/sessions/detail-split-only.json');
        $client = $this->clientReturning($fixture);

        foreach ([
            $client->sessions()->get(self::SESSION_ID),
            $client->sessions()->attachClientUser(self::SESSION_ID, 'user_123'),
        ] as $session) {
            self::assertNotEmpty($session->previous_decisions);
            foreach ([$session->decision, ...$session->previous_decisions] as $decision) {
                foreach (self::LEGACY_SESSION_DETAIL_DECISION_FIELDS as $field) {
                    self::assertArrayNotHasKey($field, $decision);
                }
                self::assertIsArray($decision['automation']);
                self::assertIsArray($decision['anomaly']);
            }
            self::assertSame(['verdict' => 'bot', 'score' => 94], $session->decision['automation']);
            self::assertSame('tampering', $session->decision['anomaly']['device']['reasons'][0]['key']);
            self::assertSame($fixture['data']['decision'], $session->toArray()['decision']);
            self::assertSame($fixture['data']['previous_decisions'], $session->toArray()['previous_decisions']);
        }
    }

    public function testSplitOnlySessionListOmitsLegacyFields(): void
    {
        $fixture = FixtureLoader::load('api/sessions/list-split-only.json');
        $fixture['pagination']['has_more'] = false;
        $client = $this->clientReturning($fixture);

        $decisions = [$client->sessions()->list()->items[0]->latest_decision];
        foreach ($client->sessions()->iterate() as $session) {
            $decisions[] = $session->latest_decision;
        }

        self::assertCount(2, $decisions);
        foreach ($decisions as $decision) {
            foreach (self::LEGACY_DECISION_FIELDS as $field) {
                self::assertArrayNotHasKey($field, $decision);
            }
            self::assertSame(['verdict' => 'human', 'score' => 9], $decision['automation']);
            self::assertSame('clean', $decision['anomaly']['level']);
            self::assertSame($fixture['data'][0]['latest_decision'], $decision);
        }
    }

    public function testSplitOnlyFingerprintActivityOmitsLegacyFields(): void
    {
        $fixture = FixtureLoader::load('api/fingerprints/detail.json');
        foreach ($fixture['data']['activity']['sessions'] as $index => $session) {
            $decision = array_diff_key($session['decision'], array_flip(self::LEGACY_DECISION_FIELDS));
            $fixture['data']['activity']['sessions'][$index]['decision'] = $decision + [
                'automation' => self::AUTOMATION,
                'anomaly' => self::ANOMALY,
            ];
        }

        $fingerprint = $this->clientReturning($fixture)->fingerprints()->get(self::VISITOR_ID);
        self::assertNotEmpty($fingerprint->activity['sessions']);
        foreach ($fingerprint->activity['sessions'] as $session) {
            foreach (self::LEGACY_DECISION_FIELDS as $field) {
                self::assertArrayNotHasKey($field, $session['decision']);
            }
            self::assertSame(self::AUTOMATION, $session['decision']['automation']);
            self::assertSame(self::ANOMALY, $session['decision']['anomaly']);
        }
        self::assertSame($fixture['data']['activity'], $fingerprint->toArray()['activity']);
    }

    public function testSplitOnlyWebhookSessionResultOmitsLegacyFields(): void
    {
        $event = $this->sessionResultEvent(['automation' => self::AUTOMATION, 'anomaly' => self::ANOMALY]);
        $event['data']['decision'] = array_diff_key(
            $event['data']['decision'],
            array_flip(['verdict', 'risk_score', 'score', 'manipulation']),
        );
        $fixture = FixtureLoader::load('webhooks/signature.json');
        $rawBody = json_encode($event, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $fixture['timestamp'] . '.' . $rawBody, $fixture['secret']);

        $parsed = Webhooks::verifyAndParseWebhookEvent(
            $fixture['secret'],
            $fixture['timestamp'],
            $rawBody,
            $signature,
            nowSeconds: $fixture['now_seconds'],
        );

        self::assertSame(['automation' => self::AUTOMATION, 'anomaly' => self::ANOMALY], $parsed['data']['decision']);
        self::assertSame($event, $parsed);
    }

    /**
     * @param array<string, mixed> $scores
     * @return array<string, mixed>
     */
    private function sessionResultEvent(array $scores): array
    {
        return [
            'id' => 'wevt_0123456789abcdef0123456789abcdef',
            'object' => 'webhook_event',
            'type' => 'session.result.persisted',
            'created' => '2026-01-02T00:00:00.000Z',
            'data' => [
                'object' => 'session_result',
                'session' => ['id' => self::SESSION_ID],
                'event' => [
                    'id' => 'evt_23456789abcdefghjkmnpqrstv',
                    'scoring_event_id' => '1842',
                    'phase' => 'behavioral',
                    'is_provisional' => false,
                    'persisted_at' => '2026-03-24T20:00:05.000Z',
                ],
                'decision' => [
                    'verdict' => 'bot',
                    'risk_score' => 94,
                    'score' => 0.94,
                    'manipulation' => ['score' => 18, 'verdict' => 'low'],
                ] + $scores,
                'visitor_fingerprint' => null,
                'device_cluster' => null,
                'request' => null,
                'score_breakdown' => null,
                'signals' => [],
                'attribution' => null,
            ],
        ];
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
}
