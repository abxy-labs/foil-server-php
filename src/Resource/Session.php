<?php

declare(strict_types=1);

namespace Foil\Server\Resource;

/**
 * A Foil session with its automation and anomaly decision. Fields that need a decision are null, or empty
 * lists, until the session has one.
 */
class Session
{
    /**
     * @param array<string, mixed>|null $visitor_fingerprint
     * @param array<string, mixed>|null $attribution
     * @param array<string, mixed>|null $web_bot_auth
     * @param array<int, array<string, mixed>> $highlights
     * @param array<string, mixed>|null $runtime_integrity
     * @param array<string, mixed>|null $network
     * @param array<string, mixed>|null $connection_fingerprint
     * @param array<string, mixed>|null $request
     * @param array<string, mixed>|null $browser
     * @param array<string, mixed>|null $device
     * @param array<int, array<string, mixed>> $signals_fired
     */
    public function __construct(
        public readonly string $session_id,
        public readonly ?string $created_at,
        public readonly ?string $client_user_id,
        public readonly ?string $client_application_id,
        public readonly ?string $client_session_id,
        public readonly ?array $visitor_fingerprint,
        public readonly ?DeviceCluster $device_cluster,
        public readonly ?SessionEvaluationDecision $decision,
        public readonly ?array $attribution,
        public readonly ?array $web_bot_auth,
        public readonly array $highlights,
        public readonly ?array $runtime_integrity,
        public readonly ?array $network,
        public readonly ?array $connection_fingerprint,
        public readonly ?array $request,
        public readonly ?array $browser,
        public readonly ?array $device,
        public readonly ?SessionEmbed $embed,
        public readonly array $signals_fired,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(...self::constructorArguments($data));
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed> Named constructor arguments for a Session.
     */
    protected static function constructorArguments(array $data): array
    {
        return [
            'session_id' => (string) $data['session_id'],
            'created_at' => isset($data['created_at']) ? (string) $data['created_at'] : null,
            'client_user_id' => isset($data['client_user_id']) ? (string) $data['client_user_id'] : null,
            'client_application_id' => isset($data['client_application_id']) ? (string) $data['client_application_id'] : null,
            'client_session_id' => isset($data['client_session_id']) ? (string) $data['client_session_id'] : null,
            'visitor_fingerprint' => self::nullableArray($data, 'visitor_fingerprint'),
            'device_cluster' => isset($data['device_cluster']) && is_array($data['device_cluster'])
                ? DeviceCluster::fromArray($data['device_cluster'])
                : null,
            'decision' => isset($data['decision']) && is_array($data['decision'])
                ? SessionEvaluationDecision::fromArray($data['decision'])
                : null,
            'attribution' => self::nullableArray($data, 'attribution'),
            'web_bot_auth' => self::nullableArray($data, 'web_bot_auth'),
            'highlights' => array_map(static fn (mixed $item): array => (array) $item, array_values((array) ($data['highlights'] ?? []))),
            'runtime_integrity' => self::nullableArray($data, 'runtime_integrity'),
            'network' => self::nullableArray($data, 'network'),
            'connection_fingerprint' => self::nullableArray($data, 'connection_fingerprint'),
            'request' => self::nullableArray($data, 'request'),
            'browser' => self::nullableArray($data, 'browser'),
            'device' => self::nullableArray($data, 'device'),
            'embed' => isset($data['embed']) && is_array($data['embed'])
                ? SessionEmbed::fromArray($data['embed'])
                : null,
            'signals_fired' => array_map(static fn (mixed $item): array => (array) $item, array_values((array) ($data['signals_fired'] ?? []))),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'session_id' => $this->session_id,
            'created_at' => $this->created_at,
            'client_user_id' => $this->client_user_id,
            'client_application_id' => $this->client_application_id,
            'client_session_id' => $this->client_session_id,
            'visitor_fingerprint' => $this->visitor_fingerprint,
            'device_cluster' => $this->device_cluster?->toArray(),
            'decision' => $this->decision?->toArray(),
            'attribution' => $this->attribution,
            'web_bot_auth' => $this->web_bot_auth,
            'highlights' => $this->highlights,
            'runtime_integrity' => $this->runtime_integrity,
            'network' => $this->network,
            'connection_fingerprint' => $this->connection_fingerprint,
            'request' => $this->request,
            'browser' => $this->browser,
            'device' => $this->device,
            'embed' => $this->embed?->toArray(),
            'signals_fired' => $this->signals_fired,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    private static function nullableArray(array $data, string $key): ?array
    {
        return isset($data[$key]) && is_array($data[$key]) ? $data[$key] : null;
    }
}
