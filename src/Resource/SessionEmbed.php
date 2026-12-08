<?php

declare(strict_types=1);

namespace Foil\Server\Resource;

final class SessionEmbed
{
    /**
     * @param string $frame_type One of `top`, `iframe` or `nested-iframe`.
     * @param string $host_env One of `browser`, `android-webview`, `ios-webview`, `electron`, `tauri`, `pwa`,
     *     `in-app-browser`, `extension` or `unknown`.
     */
    public function __construct(
        public readonly int $frame_depth,
        public readonly string $frame_type,
        public readonly bool $cross_origin_parent,
        public readonly ?string $sandbox_flags,
        public readonly bool $frame_element_accessible,
        public readonly string $host_env,
        public readonly ?string $host_app_hint,
        public readonly ?string $ancestor_origin,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (int) $data['frame_depth'],
            (string) $data['frame_type'],
            (bool) $data['cross_origin_parent'],
            isset($data['sandbox_flags']) ? (string) $data['sandbox_flags'] : null,
            (bool) $data['frame_element_accessible'],
            (string) $data['host_env'],
            isset($data['host_app_hint']) ? (string) $data['host_app_hint'] : null,
            isset($data['ancestor_origin']) ? (string) $data['ancestor_origin'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'frame_depth' => $this->frame_depth,
            'frame_type' => $this->frame_type,
            'cross_origin_parent' => $this->cross_origin_parent,
            'sandbox_flags' => $this->sandbox_flags,
            'frame_element_accessible' => $this->frame_element_accessible,
            'host_env' => $this->host_env,
            'host_app_hint' => $this->host_app_hint,
            'ancestor_origin' => $this->ancestor_origin,
        ];
    }
}
