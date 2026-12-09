<?php

declare(strict_types=1);

namespace Foil\Server\Api;

use Foil\Server\Http\HttpClient;
use Foil\Server\Resource\Feedback;
use Foil\Server\Result\ListResult;

final class FeedbackApi
{
    private readonly FeedbackBatchesApi $batches;

    public function __construct(private readonly HttpClient $http)
    {
        $this->batches = new FeedbackBatchesApi($http);
    }

    public function batches(): FeedbackBatchesApi
    {
        return $this->batches;
    }

    /** @param array<string, mixed> $body */
    public function create(array $body): Feedback
    {
        $response = $this->http->requestJson('POST', '/v1/feedback', body: $body);
        return Feedback::fromArray($response['data']);
    }

    public function get(string $id): Feedback
    {
        $response = $this->http->requestJson('GET', '/v1/feedback/' . rawurlencode($id));
        return Feedback::fromArray($response['data']);
    }

    public function retract(string $id): Feedback
    {
        $response = $this->http->requestJson('DELETE', '/v1/feedback/' . rawurlencode($id));
        return Feedback::fromArray($response['data']);
    }

    public function list(
        ?int $limit = null,
        ?string $cursor = null,
        ?string $since = null,
        ?string $until = null,
        ?bool $includeRetracted = null,
        ?string $sessionId = null,
        ?string $clientUserId = null,
        ?string $clientSessionId = null,
        ?string $visitorId = null,
        ?string $batchId = null,
        ?string $label = null,
        ?string $area = null,
        ?string $assessment = null,
    ): ListResult {
        $response = $this->http->requestJson('GET', '/v1/feedback', [
            'limit' => $limit,
            'cursor' => $cursor,
            'since' => $since,
            'until' => $until,
            'include_retracted' => ($includeRetracted === null ? null : ($includeRetracted ? 'true' : 'false')),
            'session_id' => $sessionId,
            'client_user_id' => $clientUserId,
            'client_session_id' => $clientSessionId,
            'visitor_id' => $visitorId,
            'batch_id' => $batchId,
            'label' => $label,
            'area' => $area,
            'assessment' => $assessment,
        ]);
        $pagination = $response['pagination'];
        return new ListResult(
            array_map([Feedback::class, 'fromArray'], $response['data']),
            (int) $pagination['limit'],
            (bool) $pagination['has_more'],
            $pagination['next_cursor'] ?? null,
        );
    }
}
