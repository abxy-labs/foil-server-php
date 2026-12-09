<?php

declare(strict_types=1);

namespace Foil\Server\Resource;

final class FeedbackBatch
{
    public function __construct(
        public readonly string $object,
        public readonly string $id,
        public readonly string $channel,
        public readonly string $created_at,
        public readonly ?string $retracted_at,
        public readonly int $item_count,
        public readonly int $active_item_count,
        public readonly ?string $title,
        public readonly ?string $note,
        public readonly ?string $external_id,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['object'],
            (string) $data['id'],
            (string) $data['channel'],
            (string) $data['created_at'],
            $data['retracted_at'] ?? null,
            (int) $data['item_count'],
            (int) $data['active_item_count'],
            $data['title'] ?? null,
            $data['note'] ?? null,
            $data['external_id'] ?? null,
        );
    }
}
