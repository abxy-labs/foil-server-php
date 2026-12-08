<?php

declare(strict_types=1);

namespace Foil\Server\Resource;

final class DeviceCluster
{
    /**
     * @param string|null $matched_by `visitor_membership`, `fingerprint`, `new` or null.
     */
    public function __construct(
        public readonly string $object,
        public readonly string $id,
        public readonly int $confidence,
        public readonly ?string $matched_by,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['object'],
            (string) $data['id'],
            (int) $data['confidence'],
            isset($data['matched_by']) ? (string) $data['matched_by'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'object' => $this->object,
            'id' => $this->id,
            'confidence' => $this->confidence,
            'matched_by' => $this->matched_by,
        ];
    }
}
