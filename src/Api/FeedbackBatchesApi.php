<?php

declare(strict_types=1);

namespace Foil\Server\Api;

use Foil\Server\Http\HttpClient;
use Foil\Server\Resource\FeedbackBatch;
use Foil\Server\Result\ListResult;

final class FeedbackBatchesApi
{
    public function __construct(private readonly HttpClient $http) {}

    /** @param array<string, mixed> $body */
    public function create(array $body): FeedbackBatch
    {
        $response = $this->http->requestJson('POST', '/v1/feedback/batches', body: $body);
        return FeedbackBatch::fromArray($response['data']);
    }

    public function get(string $id): FeedbackBatch
    {
        $response = $this->http->requestJson('GET', '/v1/feedback/batches/' . rawurlencode($id));
        return FeedbackBatch::fromArray($response['data']);
    }

    public function retract(string $id): FeedbackBatch
    {
        $response = $this->http->requestJson('DELETE', '/v1/feedback/batches/' . rawurlencode($id));
        return FeedbackBatch::fromArray($response['data']);
    }

    /** @param array<string, mixed> $body */
    public function append(string $id, array $body): FeedbackBatch
    {
        $response = $this->http->requestJson('POST', '/v1/feedback/batches/' . rawurlencode($id) . '/items', body: $body);
        return FeedbackBatch::fromArray($response['data']);
    }

    public function list(
        ?int $limit = null,
        ?string $cursor = null,
        ?string $since = null,
        ?string $until = null,
        ?bool $includeRetracted = null,
    ): ListResult {
        $response = $this->http->requestJson('GET', '/v1/feedback/batches', [
            'limit' => $limit,
            'cursor' => $cursor,
            'since' => $since,
            'until' => $until,
            'include_retracted' => ($includeRetracted === null ? null : ($includeRetracted ? 'true' : 'false')),
        ]);
        $pagination = $response['pagination'];
        return new ListResult(
            array_map([FeedbackBatch::class, 'fromArray'], $response['data']),
            (int) $pagination['limit'],
            (bool) $pagination['has_more'],
            $pagination['next_cursor'] ?? null,
        );
    }
}
