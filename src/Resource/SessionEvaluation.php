<?php

declare(strict_types=1);

namespace Foil\Server\Resource;

/**
 * The result of evaluating a session: the Session plus whether the result you waited for is ready.
 */
final class SessionEvaluation extends Session
{
    /**
     * @param string $status `ready` when the result you waited for is in the response, `pending` when the
     *     wait ended first. Call evaluate again to keep waiting.
     * @param mixed ...$session The Session constructor arguments, positional or named.
     */
    public function __construct(
        public readonly string $status,
        mixed ...$session,
    ) {
        parent::__construct(...$session);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self((string) $data['status'], ...self::constructorArguments($data));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['status' => $this->status] + parent::toArray();
    }
}
