<?php

declare(strict_types=1);

namespace Foil\Server\Exception;

use RuntimeException;

final class FoilApiError extends RuntimeException
{
    /**
     * @param array<int, array<string, mixed>> $field_errors
     * @param int|null $retry_after Seconds from the response's `Retry-After` header, or null when the header is
     *     absent or not a non-negative integer.
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?string $request_id = null,
        public readonly array $field_errors = [],
        public readonly ?string $docs_url = null,
        public readonly mixed $body = null,
        public readonly ?int $retry_after = null,
    ) {
        parent::__construct($message);
    }

    public function __get(string $name): mixed
    {
        if ($name === 'code') {
            return $this->errorCode;
        }

        trigger_error(sprintf('Undefined property: %s::$%s', self::class, $name), E_USER_NOTICE);

        return null;
    }

    public function __isset(string $name): bool
    {
        return $name === 'code';
    }
}
