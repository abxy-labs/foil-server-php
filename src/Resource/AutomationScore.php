<?php

declare(strict_types=1);

namespace Foil\Server\Resource;

final class AutomationScore
{
    /**
     * @param string $verdict One of `bot`, `human` or `inconclusive`.
     * @param int $score How strongly the evidence points to automation, from 0 to 100.
     */
    public function __construct(
        public readonly string $verdict,
        public readonly int $score,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['verdict'],
            (int) $data['score'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'verdict' => $this->verdict,
            'score' => $this->score,
        ];
    }
}
