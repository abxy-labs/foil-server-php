<?php

declare(strict_types=1);

namespace Foil\Server\Resource;

final class AnomalySide
{
    /**
     * @param string $level One of `clean`, `notice`, `elevated` or `high_risk`.
     * @param array<int, AnomalyReason> $reasons
     */
    public function __construct(
        public readonly string $level,
        public readonly int $score,
        public readonly array $reasons,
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
            array_map(
                static fn (mixed $item): AnomalyReason => AnomalyReason::fromArray((array) $item),
                array_values((array) ($data['reasons'] ?? [])),
            ),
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
            'reasons' => array_map(static fn (AnomalyReason $reason): array => $reason->toArray(), $this->reasons),
        ];
    }
}
