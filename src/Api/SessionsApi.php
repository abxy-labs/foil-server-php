<?php

declare(strict_types=1);

namespace Foil\Server\Api;

use Generator;
use Foil\Server\Http\HttpClient;
use Foil\Server\Resource\SessionDetail;
use Foil\Server\Resource\SessionEvaluation;
use Foil\Server\Resource\SessionSummary;
use Foil\Server\Result\ListResult;

final class SessionsApi
{
    private const EVALUATE_DEFAULT_TIMEOUT_MS = 5000;
    private const EVALUATE_TIMEOUT_MARGIN_MS = 10000;

    public function __construct(private readonly HttpClient $http) {}

    public function list(
        ?int $limit = null,
        ?string $cursor = null,
        ?string $verdict = null,
        ?string $search = null,
        ?string $clientUserId = null,
        ?string $clientApplicationId = null,
        ?string $clientSessionId = null,
    ): ListResult {
        $response = $this->http->requestJson('GET', '/v1/sessions', [
            'limit' => $limit,
            'cursor' => $cursor,
            'verdict' => $verdict,
            'search' => $search,
            'client_user_id' => $clientUserId,
            'client_application_id' => $clientApplicationId,
            'client_session_id' => $clientSessionId,
        ]);

        $items = [];
        foreach ((array) $response['data'] as $item) {
            $items[] = SessionSummary::fromArray((array) $item);
        }

        $pagination = (array) ($response['pagination'] ?? []);

        return new ListResult(
            $items,
            (int) $pagination['limit'],
            (bool) $pagination['has_more'],
            isset($pagination['next_cursor']) ? (string) $pagination['next_cursor'] : null,
        );
    }

    public function get(string $sessionId): SessionDetail
    {
        $response = $this->http->requestJson('GET', '/v1/sessions/' . rawurlencode($sessionId));
        return SessionDetail::fromArray((array) $response['data']);
    }

    /**
     * Returns the session with its decision, letting the server wait up to $timeoutMs for it. A `pending`
     * status means the wait ended first; call again to keep waiting.
     *
     * Client identifiers you pass are saved before the wait starts. Omitted identifiers are left unchanged;
     * use the clearClient* methods to clear one. The HTTP timeout of this request is extended to at least
     * the server wait plus 10 seconds when the transport is a Guzzle client. The call is never retried.
     *
     * @param string|null $waitFor `verdict` (server default) or `fingerprint`.
     * @param int|null $timeoutMs How long the server waits, from 0 to 15000 milliseconds (server default 5000).
     */
    public function evaluate(
        string $sessionId,
        ?string $waitFor = null,
        ?int $timeoutMs = null,
        ?string $clientUserId = null,
        ?string $clientApplicationId = null,
        ?string $clientSessionId = null,
    ): SessionEvaluation {
        $body = [];
        if ($waitFor !== null) {
            $body['wait_for'] = $waitFor;
        }
        if ($timeoutMs !== null) {
            $body['timeout_ms'] = $timeoutMs;
        }
        if ($clientUserId !== null) {
            $body['client_user_id'] = $clientUserId;
        }
        if ($clientApplicationId !== null) {
            $body['client_application_id'] = $clientApplicationId;
        }
        if ($clientSessionId !== null) {
            $body['client_session_id'] = $clientSessionId;
        }

        $response = $this->http->requestJson(
            'POST',
            '/v1/sessions/' . rawurlencode($sessionId) . '/evaluate',
            body: $body === [] ? new \stdClass() : $body,
            minimumTimeoutSeconds: (($timeoutMs ?? self::EVALUATE_DEFAULT_TIMEOUT_MS) + self::EVALUATE_TIMEOUT_MARGIN_MS) / 1000,
        );
        return SessionEvaluation::fromArray((array) $response['data']);
    }

    public function attachClientUser(string $sessionId, string $clientUserId): SessionDetail
    {
        $response = $this->http->requestJson(
            'PATCH',
            '/v1/sessions/' . rawurlencode($sessionId),
            body: ['client_user_id' => $clientUserId],
        );
        return SessionDetail::fromArray((array) $response['data']);
    }

    public function clearClientUser(string $sessionId): SessionDetail
    {
        $response = $this->http->requestJson(
            'PATCH',
            '/v1/sessions/' . rawurlencode($sessionId),
            body: ['client_user_id' => null],
        );
        return SessionDetail::fromArray((array) $response['data']);
    }

    public function attachClientApplication(string $sessionId, string $clientApplicationId): SessionDetail
    {
        $response = $this->http->requestJson(
            'PATCH',
            '/v1/sessions/' . rawurlencode($sessionId),
            body: ['client_application_id' => $clientApplicationId],
        );
        return SessionDetail::fromArray((array) $response['data']);
    }

    public function clearClientApplication(string $sessionId): SessionDetail
    {
        $response = $this->http->requestJson(
            'PATCH',
            '/v1/sessions/' . rawurlencode($sessionId),
            body: ['client_application_id' => null],
        );
        return SessionDetail::fromArray((array) $response['data']);
    }

    public function attachClientSession(string $sessionId, string $clientSessionId): SessionDetail
    {
        $response = $this->http->requestJson(
            'PATCH',
            '/v1/sessions/' . rawurlencode($sessionId),
            body: ['client_session_id' => $clientSessionId],
        );
        return SessionDetail::fromArray((array) $response['data']);
    }

    public function clearClientSession(string $sessionId): SessionDetail
    {
        $response = $this->http->requestJson(
            'PATCH',
            '/v1/sessions/' . rawurlencode($sessionId),
            body: ['client_session_id' => null],
        );
        return SessionDetail::fromArray((array) $response['data']);
    }

    /**
     * @return Generator<int, SessionSummary>
     */
    public function iterate(
        ?int $limit = null,
        ?string $verdict = null,
        ?string $search = null,
        ?string $clientUserId = null,
        ?string $clientApplicationId = null,
        ?string $clientSessionId = null,
    ): Generator {
        $cursor = null;

        do {
            $page = $this->list($limit, $cursor, $verdict, $search, $clientUserId, $clientApplicationId, $clientSessionId);
            foreach ($page->items as $item) {
                yield $item;
            }
            $cursor = $page->has_more ? $page->next_cursor : null;
        } while ($cursor !== null);
    }
}
