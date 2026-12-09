<?php

declare(strict_types=1);

namespace Foil\Server\Resource;

final class AnomalyReason
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['key'],
            (string) $data['label'],
        );
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
        ];
    }
}
