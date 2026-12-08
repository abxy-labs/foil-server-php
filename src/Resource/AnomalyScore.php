<?php

declare(strict_types=1);

namespace Foil\Server\Resource;

final class AnomalyScore
{
    /**
     * @param string $level One of `clean`, `notice`, `elevated` or `high_risk`.
     */
    public function __construct(
        public readonly string $level,
        public readonly int $score,
        public readonly AnomalySide $device,
        public readonly AnomalySide $network,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['level'],
            (int) $data['score'],
            AnomalySide::fromArray((array) $data['device']),
            AnomalySide::fromArray((array) $data['network']),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'level' => $this->level,
            'score' => $this->score,
            'device' => $this->device->toArray(),
            'network' => $this->network->toArray(),
        ];
    }
}
