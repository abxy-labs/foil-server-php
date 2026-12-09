<?php

declare(strict_types=1);

namespace Foil\Server\Http;

use GuzzleHttp\ClientInterface as GuzzleClientInterface;
use GuzzleHttp\RequestOptions;
use JsonException;
use Psr\Http\Client\ClientInterface as PsrHttpClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Foil\Server\Exception\FoilApiError;

final class HttpClient
{
    private const SDK_CLIENT_HEADER = 'abxy/foil-server';

    public function __construct(
        private readonly ?string $secretKey,
        private readonly string $baseUrl,
        private readonly PsrHttpClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly ?string $userAgent = null,
    ) {
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array<string, mixed>|\stdClass|null $body Pass a \stdClass to send an empty JSON object.
     * @param float|null $minimumTimeoutSeconds Extends the configured HTTP timeout to at least this many
     *     seconds for this request only. Applies when the transport is a Guzzle client.
     * @return array<string, mixed>
     */
    public function requestJson(
        string $method,
        string $path,
        array $query = [],
        array|\stdClass|null $body = null,
        bool $expectContent = true,
        ?float $minimumTimeoutSeconds = null,
    ): array {
        $request = $this->requestFactory->createRequest($method, $this->buildUrl($path, $query))
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Foil-Client', self::SDK_CLIENT_HEADER);

        if ($this->secretKey === null || $this->secretKey === '') {
            throw new \Foil\Server\Exception\FoilConfigurationError(
                'Missing Foil secret key. Pass secretKey explicitly or set FOIL_SECRET_KEY.',
            );
        }
        $request = $request->withHeader('Authorization', 'Bearer ' . $this->secretKey);

        if ($this->userAgent !== null && $this->userAgent !== '') {
            $request = $request->withHeader('User-Agent', $this->userAgent);
        }

        if ($body !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream(json_encode($body, JSON_THROW_ON_ERROR)));
        }

        $response = $this->send($request, $minimumTimeoutSeconds);
        $status = $response->getStatusCode();
        $requestId = $response->getHeaderLine('x-request-id');
        $payloadText = (string) $response->getBody();

        if ($status >= 400) {
            $payload = $this->decodeJsonSafely($payloadText);
            $retryAfter = self::retryAfterSeconds($response->getHeaderLine('Retry-After'));

            if (is_array($payload) && isset($payload['error']) && is_array($payload['error'])) {
                $error = $payload['error'];
                $details = isset($error['details']) && is_array($error['details']) ? $error['details'] : [];
                $fieldErrors = isset($details['fields']) && is_array($details['fields']) ? $details['fields'] : [];

                throw new FoilApiError(
                    $status,
                    (string) ($error['code'] ?? 'request.failed'),
                    (string) ($error['message'] ?? ($payloadText !== '' ? $payloadText : 'Foil request failed.')),
                    $requestId !== '' ? $requestId : (isset($error['request_id']) ? (string) $error['request_id'] : null),
                    $fieldErrors,
                    isset($error['docs_url']) ? (string) $error['docs_url'] : null,
                    $payload,
                    $retryAfter,
                );
            }

            throw new FoilApiError(
                $status,
                'request.failed',
                $payloadText !== '' ? $payloadText : 'Foil request failed.',
                $requestId !== '' ? $requestId : null,
                [],
                null,
                $payload,
                $retryAfter,
            );
        }

        if (!$expectContent || $status === 204 || $payloadText === '') {
            return [];
        }

        try {
            $payload = json_decode($payloadText, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new FoilApiError(
                $status,
                'response.invalid_json',
                'Foil API returned invalid JSON.',
                $requestId !== '' ? $requestId : null,
                [],
                null,
                $payloadText,
            );
        }

        if (!is_array($payload)) {
            throw new FoilApiError(
                $status,
                'response.invalid_json',
                'Foil API returned invalid JSON.',
                $requestId !== '' ? $requestId : null,
                [],
                null,
                $payload,
            );
        }

        return $payload;
    }

    /**
     * Returns the per-request timeout that lets a request run for at least $minimumSeconds, or null to keep the
     * client's own timeout. A null, zero or negative configured timeout means no limit, which already suffices.
     *
     * @internal
     */
    public static function extendedTimeoutSeconds(mixed $configuredSeconds, float $minimumSeconds): ?float
    {
        if (!is_numeric($configuredSeconds) || (float) $configuredSeconds <= 0) {
            return null;
        }

        return max((float) $configuredSeconds, $minimumSeconds);
    }

    /**
     * Parses a `Retry-After` header given in seconds. Returns null when the header is absent, an HTTP date, or
     * anything other than a non-negative integer.
     *
     * @internal
     */
    public static function retryAfterSeconds(string $headerValue): ?int
    {
        $value = trim($headerValue);
        if (preg_match('/^\d+$/', $value) !== 1) {
            return null;
        }

        // FILTER_VALIDATE_INT rejects leading zeros and values past PHP_INT_MAX.
        $seconds = filter_var(ltrim($value, '0') ?: '0', FILTER_VALIDATE_INT);

        return $seconds === false ? null : $seconds;
    }

    private function send(RequestInterface $request, ?float $minimumTimeoutSeconds): ResponseInterface
    {
        if ($minimumTimeoutSeconds === null || !$this->httpClient instanceof GuzzleClientInterface) {
            return $this->httpClient->sendRequest($request);
        }

        $timeout = self::extendedTimeoutSeconds(
            $this->httpClient->getConfig(RequestOptions::TIMEOUT),
            $minimumTimeoutSeconds,
        );
        if ($timeout === null) {
            return $this->httpClient->sendRequest($request);
        }

        // Same options Guzzle's PSR-18 sendRequest() uses, plus the extended timeout.
        return $this->httpClient->send($request, [
            RequestOptions::ALLOW_REDIRECTS => false,
            RequestOptions::HTTP_ERRORS => false,
            RequestOptions::TIMEOUT => $timeout,
        ]);
    }

    /**
     * @param array<string, scalar|null> $query
     */
    private function buildUrl(string $path, array $query): string
    {
        $url = rtrim($this->baseUrl, '/') . $path;
        $compacted = [];
        foreach ($query as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $compacted[$key] = $value;
        }

        if ($compacted === []) {
            return $url;
        }

        return $url . '?' . http_build_query($compacted, '', '&', PHP_QUERY_RFC3986);
    }

    private function decodeJsonSafely(string $payloadText): mixed
    {
        if ($payloadText === '') {
            return null;
        }

        try {
            return json_decode($payloadText, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $payloadText;
        }
    }
}
