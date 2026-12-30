<?php

declare(strict_types=1);

namespace Foil\Server\Api;

use Foil\Server\Http\HttpClient;
use Foil\Server\Resource\ApiKey;
use Foil\Server\Resource\IssuedApiKey;
use Foil\Server\Result\ListResult;

final class ApiKeysApi
{
    public function __construct(private readonly HttpClient $http) {}

    /**
     * @param array<int, string>|null $allowed_origins
     * @param array<int, string>|null $scopes
     * @param array<int, string>|null $allowed_ips Secret keys only. Up to 100 IP addresses or CIDR ranges.
     * @param string|null $expires_at Secret keys only. A future RFC 3339 time with a time zone.
     */
    public function create(
        string $organizationId,
        string $name,
        ?string $type = null,
        ?string $environment = null,
        ?array $allowed_origins = null,
        ?array $scopes = null,
        ?string $client_target = null,
        ?array $allowed_ips = null,
        ?string $expires_at = null,
    ): IssuedApiKey {
        $response = $this->http->requestJson(
            'POST',
            '/v1/organizations/' . rawurlencode($organizationId) . '/api-keys',
            [],
            $this->compact([
                'name' => $name,
                'type' => $type,
                'environment' => $environment,
                'client_target' => $client_target,
                'allowed_origins' => $allowed_origins,
                'scopes' => $scopes,
                'allowed_ips' => $allowed_ips,
                'expires_at' => $expires_at,
            ]),
        );

        return IssuedApiKey::fromArray((array) $response['data']);
    }

    public function list(string $organizationId, ?int $limit = null, ?string $cursor = null): ListResult
    {
        $response = $this->http->requestJson(
            'GET',
            '/v1/organizations/' . rawurlencode($organizationId) . '/api-keys',
            [
                'limit' => $limit,
                'cursor' => $cursor,
            ],
        );

        $items = [];
        foreach ((array) $response['data'] as $item) {
            $items[] = ApiKey::fromArray((array) $item);
        }

        $pagination = (array) ($response['pagination'] ?? []);

        return new ListResult(
            $items,
            (int) $pagination['limit'],
            (bool) $pagination['has_more'],
            isset($pagination['next_cursor']) ? (string) $pagination['next_cursor'] : null,
        );
    }

    /**
     * Arguments left null are unchanged. Pass `allowed_ips: []` to let a secret key work from any
     * address, and use clearExpiresAt() to remove its expiry.
     *
     * @param array<int, string>|null $allowed_origins
     * @param array<int, string>|null $scopes
     * @param array<int, string>|null $allowed_ips
     */
    public function update(
        string $organizationId,
        string $keyId,
        ?string $name = null,
        ?array $allowed_origins = null,
        ?array $scopes = null,
        ?array $allowed_ips = null,
        ?string $expires_at = null,
    ): ApiKey {
        $response = $this->http->requestJson(
            'PATCH',
            '/v1/organizations/' . rawurlencode($organizationId) . '/api-keys/' . rawurlencode($keyId),
            [],
            $this->compact([
                'name' => $name,
                'allowed_origins' => $allowed_origins,
                'scopes' => $scopes,
                'allowed_ips' => $allowed_ips,
                'expires_at' => $expires_at,
            ]),
        );
        return ApiKey::fromArray((array) $response['data']);
    }

    public function clearExpiresAt(string $organizationId, string $keyId): ApiKey
    {
        $response = $this->http->requestJson(
            'PATCH',
            '/v1/organizations/' . rawurlencode($organizationId) . '/api-keys/' . rawurlencode($keyId),
            [],
            ['expires_at' => null],
        );
        return ApiKey::fromArray((array) $response['data']);
    }

    public function revoke(string $organizationId, string $keyId): ApiKey
    {
        $response = $this->http->requestJson(
            'DELETE',
            '/v1/organizations/' . rawurlencode($organizationId) . '/api-keys/' . rawurlencode($keyId),
        );
        return ApiKey::fromArray((array) $response['data']);
    }

    public function rotate(string $organizationId, string $keyId): IssuedApiKey
    {
        $response = $this->http->requestJson(
            'POST',
            '/v1/organizations/' . rawurlencode($organizationId) . '/api-keys/' . rawurlencode($keyId) . '/rotations',
        );

        return IssuedApiKey::fromArray((array) $response['data']);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function compact(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => $value !== null);
    }
}
