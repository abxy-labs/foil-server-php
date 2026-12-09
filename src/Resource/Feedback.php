<?php

declare(strict_types=1);

namespace Foil\Server\Resource;

final class Feedback
{
    public function __construct(
        public readonly string $object,
        public readonly string $id,
        public readonly string $channel,
        public readonly string $created_at,
        public readonly ?string $retracted_at,
        public readonly array $target,
        public readonly ?string $batch_id,
        public readonly ?array $label,
        public readonly ?array $detection_feedback,
        public readonly ?array $source,
        public readonly ?string $confidence,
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
            (array) $data['target'],
            $data['batch_id'] ?? null,
            $data['label'] ?? null,
            $data['detection_feedback'] ?? null,
            $data['source'] ?? null,
            $data['confidence'] ?? null,
            $data['note'] ?? null,
            $data['external_id'] ?? null,
        );
    }
}
