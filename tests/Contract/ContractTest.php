<?php

declare(strict_types=1);

namespace Foil\Server\Tests\Contract;

use PHPUnit\Framework\TestCase;

final class ContractTest extends TestCase
{
    private function withoutExamples(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map($this->withoutExamples(...), $value);
        }

        $result = [];
        foreach ($value as $key => $item) {
            if ($key === 'example') {
                continue;
            }
            $result[$key] = $this->withoutExamples($item);
        }

        return $result;
    }

    private function readSpec(): array
    {
        return json_decode(
            (string) file_get_contents(dirname(__DIR__, 2) . '/spec/openapi.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }

    public function testOnlySupportedPublicPathsAreExposed(): void
    {
        $spec = $this->readSpec();
        $paths = array_keys($spec['paths']);
        sort($paths);

        self::assertSame(
            [
                '/v1/feedback',
                '/v1/feedback/batches',
                '/v1/feedback/batches/{batchId}',
                '/v1/feedback/batches/{batchId}/items',
                '/v1/feedback/{feedbackId}',
                '/v1/fingerprints',
                '/v1/fingerprints/{visitorId}',
                '/v1/organizations',
                '/v1/organizations/{organizationId}',
                '/v1/organizations/{organizationId}/api-keys',
                '/v1/organizations/{organizationId}/api-keys/{keyId}',
                '/v1/organizations/{organizationId}/api-keys/{keyId}/rotations',
                '/v1/organizations/{organizationId}/events',
                '/v1/organizations/{organizationId}/events/{eventId}',
                '/v1/organizations/{organizationId}/webhooks/endpoints',
                '/v1/organizations/{organizationId}/webhooks/endpoints/{endpointId}',
                '/v1/organizations/{organizationId}/webhooks/endpoints/{endpointId}/rotations',
                '/v1/organizations/{organizationId}/webhooks/endpoints/{endpointId}/test',
                '/v1/sessions',
                '/v1/sessions/{sessionId}',
                '/v1/sessions/{sessionId}/evaluate',
            ],
            $paths,
        );
    }

    public function testCollectEndpointsAreExcluded(): void
    {
        $spec = $this->readSpec();

        foreach (array_keys($spec['paths']) as $path) {
            self::assertFalse(str_starts_with($path, '/v1/collect/'));
        }
    }

    public function testExpectedSuccessFixturesExist(): void
    {
        $fixtures = [
            'api/sessions/list.json',
            'api/sessions/list-split-only.json',
            'api/sessions/detail.json',
            'api/sessions/detail-split-only.json',
            'api/sessions/evaluate-ready.json',
            'api/sessions/evaluate-pending.json',
            'api/fingerprints/list.json',
            'api/fingerprints/detail.json',
            'api/organizations/organization.json',
            'api/organizations/organization-create.json',
            'api/organizations/organization-update.json',
            'api/organizations/api-key-create.json',
            'api/organizations/api-key-list.json',
            'api/organizations/api-key-update.json',
            'api/organizations/api-key-rotate.json',
            'api/organizations/api-key-revoke.json',
        ];

        foreach ($fixtures as $relativePath) {
            self::assertFileExists(dirname(__DIR__, 2) . '/spec/fixtures/' . $relativePath);
        }
    }

    public function testCriticalSchemaConstraintsAreTightened(): void
    {
        $schemas = $this->readSpec()['components']['schemas'];

        self::assertSame('^sid_[0123456789abcdefghjkmnpqrstvwxyz]{26}$', $schemas['SessionId']['pattern']);
        self::assertSame('^vid_[0123456789abcdefghjkmnpqrstvwxyz]{26}$', $schemas['FingerprintId']['pattern']);
        self::assertSame('^org_[0123456789abcdefghjkmnpqrstvwxyz]{26}$', $schemas['OrganizationId']['pattern']);
        self::assertSame('^key_[0123456789abcdefghjkmnpqrstvwxyz]{26}$', $schemas['ApiKeyId']['pattern']);

        self::assertSame(['$ref' => '#/components/schemas/SessionId'], $this->withoutExamples($schemas['SessionSummary']['properties']['id']));
        self::assertSame(
            [
                'type' => ['string', 'null'],
                'maxLength' => 256,
                'description' => 'Customer-supplied identifier for the end user associated with this Foil session. Set with PATCH /v1/sessions/{sessionId}.',
            ],
            $this->withoutExamples($schemas['SessionSummary']['properties']['client_user_id']),
        );
        self::assertSame(
            [
                'type' => ['string', 'null'],
                'maxLength' => 256,
                'description' => 'Customer-supplied identifier for the application or organization on your platform that this Foil session belongs to. Set with PATCH /v1/sessions/{sessionId}.',
            ],
            $this->withoutExamples($schemas['SessionSummary']['properties']['client_application_id']),
        );
        self::assertSame(
            [
                'type' => ['string', 'null'],
                'maxLength' => 256,
                'description' => 'Customer-supplied identifier for the session, checkout or visit in your own system that this Foil session belongs to. Set with PATCH /v1/sessions/{sessionId}.',
            ],
            $this->withoutExamples($schemas['SessionSummary']['properties']['client_session_id']),
        );
        self::assertContains('client_application_id', $schemas['SessionSummary']['required']);
        self::assertContains('client_session_id', $schemas['SessionSummary']['required']);
        self::assertArrayHasKey('client_user_id', $schemas['UpdateSessionRequest']['properties']);
        self::assertArrayHasKey('client_application_id', $schemas['UpdateSessionRequest']['properties']);
        self::assertArrayHasKey('client_session_id', $schemas['UpdateSessionRequest']['properties']);
        self::assertSame(['$ref' => '#/components/schemas/OrganizationStatus'], $this->withoutExamples($schemas['Organization']['properties']['status']));
        self::assertSame(['$ref' => '#/components/schemas/ApiKeyStatus'], $this->withoutExamples($schemas['ApiKey']['properties']['status']));
        self::assertSame(
            '#/components/schemas/KnownPublicErrorCode',
            $schemas['PublicError']['properties']['code']['x-foil-known-values-ref'],
        );
        self::assertSame(['active', 'suspended', 'deleted'], $schemas['OrganizationStatus']['enum']);
        self::assertSame(['active', 'rotating', 'revoked'], $schemas['ApiKeyStatus']['enum']);
        self::assertContains('decision', $schemas['SessionDetail']['required']);
        self::assertContains('client_user_id', $schemas['SessionDetail']['required']);
        self::assertContains('client_application_id', $schemas['SessionDetail']['required']);
        self::assertContains('client_session_id', $schemas['SessionDetail']['required']);
        self::assertContains('highlights', $schemas['SessionDetail']['required']);
        self::assertContains('attribution', $schemas['SessionDetail']['required']);
        self::assertContains('web_bot_auth', $schemas['SessionDetail']['required']);
        self::assertContains('runtime_integrity', $schemas['SessionDetail']['required']);
        self::assertContains('visitor_fingerprint', $schemas['SessionDetail']['required']);
        self::assertContains('connection_fingerprint', $schemas['SessionDetail']['required']);
        self::assertContains('previous_decisions', $schemas['SessionDetail']['required']);
        self::assertContains('request', $schemas['SessionDetail']['required']);
        self::assertContains('browser', $schemas['SessionDetail']['required']);
        self::assertContains('device', $schemas['SessionDetail']['required']);
        self::assertContains('network', $schemas['SessionDetail']['required']);
        self::assertContains('analysis_coverage', $schemas['SessionDetail']['required']);
        self::assertContains('signals_fired', $schemas['SessionDetail']['required']);
        self::assertContains('client_telemetry', $schemas['SessionDetail']['required']);
        self::assertSame(
            ['$ref' => '#/components/schemas/SessionDetailRequest'],
            $this->withoutExamples($schemas['SessionDetail']['properties']['request']),
        );
        self::assertSame(
            ['$ref' => '#/components/schemas/SessionClientTelemetry'],
            $this->withoutExamples($schemas['SessionDetail']['properties']['client_telemetry']),
        );
        self::assertSame(
            ['anyOf' => [['$ref' => '#/components/schemas/SessionAttribution'], ['type' => 'null']]],
            $this->withoutExamples($schemas['SessionDetail']['properties']['attribution']),
        );
        self::assertSame(
            ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/SessionSignalFired']],
            $this->withoutExamples($schemas['SessionDetail']['properties']['signals_fired']),
        );
        self::assertSame('string', $schemas['SessionSignalFired']['properties']['signal']['type']);
        self::assertContains('type', $schemas['ApiKey']['required']);
        self::assertContains('allowed_origins', $schemas['ApiKey']['required']);
        self::assertContains('scopes', $schemas['ApiKey']['required']);
        self::assertContains('key_preview', $schemas['ApiKey']['required']);
        self::assertContains('last_used_at', $schemas['ApiKey']['required']);
        self::assertContains('rate_limit', $schemas['ApiKey']['required']);
        self::assertContains('rotated_at', $schemas['ApiKey']['required']);
        self::assertContains('revoked_at', $schemas['ApiKey']['required']);
        self::assertContains('grace_expires_at', $schemas['ApiKey']['required']);
        self::assertContains('revealed_key', $schemas['IssuedApiKey']['required']);
        self::assertArrayNotHasKey('CollectBatchResponse', $schemas);
    }

    public function testDecisionsCarryNullableAutomationAndAnomalyScores(): void
    {
        $schemas = $this->readSpec()['components']['schemas'];
        $decisions = [
            'Decision' => $schemas['Decision'],
            'SessionDetailDecision' => $schemas['SessionDetailDecision'],
            'SessionResultPersistedPayload.decision' => $schemas['SessionResultPersistedPayload']['properties']['decision'],
        ];

        foreach ($decisions as $name => $schema) {
            foreach (['automation' => 'AutomationScore', 'anomaly' => 'AnomalyScore'] as $field => $ref) {
                self::assertSame(
                    [['$ref' => '#/components/schemas/' . $ref], ['type' => 'null']],
                    $this->withoutExamples($schema['properties'][$field]['anyOf']),
                    $name . '.' . $field,
                );
                self::assertNotContains($field, $schema['required'] ?? [], $name . '.' . $field);
            }
        }

        self::assertSame(
            '#/components/schemas/SessionDetailDecision',
            $schemas['SessionDetail']['properties']['decision']['$ref'],
        );
        self::assertSame(
            '#/components/schemas/SessionDetailDecision',
            $schemas['SessionDetail']['properties']['previous_decisions']['items']['$ref'],
        );
        self::assertSame(
            '#/components/schemas/Decision',
            $schemas['SessionSummary']['properties']['latest_decision']['$ref'],
        );
    }

    public function testLegacyDecisionFieldsAreOptionalAndDeprecated(): void
    {
        $schemas = $this->readSpec()['components']['schemas'];
        $legacy = [
            'Decision' => [$schemas['Decision'], ['verdict', 'risk_score', 'manipulation']],
            'SessionDetailDecision' => [$schemas['SessionDetailDecision'], ['automation_status', 'risk_score']],
            'SessionResultPersistedPayload.decision' => [
                $schemas['SessionResultPersistedPayload']['properties']['decision'],
                ['verdict', 'risk_score', 'score', 'manipulation'],
            ],
        ];

        foreach ($legacy as $name => [$schema, $fields]) {
            foreach ($fields as $field) {
                self::assertNotContains($field, $schema['required'] ?? [], $name . '.' . $field);
                self::assertTrue($schema['properties'][$field]['deprecated'] ?? false, $name . '.' . $field);
            }
        }
    }

    public function testListSessionsAcceptsClientIdFilters(): void
    {
        $parameters = array_column($this->readSpec()['paths']['/v1/sessions']['get']['parameters'], 'name');

        foreach (['limit', 'cursor', 'verdict', 'search', 'client_user_id', 'client_application_id', 'client_session_id'] as $name) {
            self::assertContains($name, $parameters);
        }
    }

    public function testPublicOperationsHaveStableIDsAndTags(): void
    {
        $paths = $this->readSpec()['paths'];

        self::assertSame('listSessions', $paths['/v1/sessions']['get']['operationId']);
        self::assertSame(['Sessions'], $paths['/v1/sessions']['get']['tags']);
        self::assertSame('updateSession', $paths['/v1/sessions/{sessionId}']['patch']['operationId']);
        self::assertSame(['Sessions'], $paths['/v1/sessions/{sessionId}']['patch']['tags']);
        self::assertSame('evaluateSession', $paths['/v1/sessions/{sessionId}/evaluate']['post']['operationId']);
        self::assertSame(['Sessions'], $paths['/v1/sessions/{sessionId}/evaluate']['post']['tags']);
        self::assertSame('getVisitorFingerprint', $paths['/v1/fingerprints/{visitorId}']['get']['operationId']);
        self::assertSame(['Visitor fingerprints'], $paths['/v1/fingerprints/{visitorId}']['get']['tags']);
        self::assertSame('updateOrganization', $paths['/v1/organizations/{organizationId}']['patch']['operationId']);
        self::assertSame(['Organizations'], $paths['/v1/organizations/{organizationId}']['patch']['tags']);
        self::assertSame(
            'updateOrganizationApiKey',
            $paths['/v1/organizations/{organizationId}/api-keys/{keyId}']['patch']['operationId'],
        );
        self::assertSame(['API Keys'], $paths['/v1/organizations/{organizationId}/api-keys/{keyId}']['patch']['tags']);
        self::assertSame(
            'rotateOrganizationApiKey',
            $paths['/v1/organizations/{organizationId}/api-keys/{keyId}/rotations']['post']['operationId'],
        );
        self::assertSame(['API Keys'], $paths['/v1/organizations/{organizationId}/api-keys/{keyId}/rotations']['post']['tags']);
    }
}
