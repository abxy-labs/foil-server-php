<?php

declare(strict_types=1);

namespace Foil\Server\Resource;

final class SessionEvaluationDecision
{
    /**
     * @param string|null $phase `snapshot`, `behavioral` or null.
     * @param bool $is_provisional True while Foil may still update the decision as more of the session arrives.
     */
    public function __construct(
        public readonly string $event_id,
        public readonly ?string $phase,
        public readonly bool $is_provisional,
        public readonly AutomationScore $automation,
        public readonly AnomalyScore $anomaly,
        public readonly string $evaluated_at,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['event_id'],
            isset($data['phase']) ? (string) $data['phase'] : null,
            (bool) $data['is_provisional'],
            AutomationScore::fromArray((array) $data['automation']),
            AnomalyScore::fromArray((array) $data['anomaly']),
            (string) $data['evaluated_at'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'event_id' => $this->event_id,
            'phase' => $this->phase,
            'is_provisional' => $this->is_provisional,
            'automation' => $this->automation->toArray(),
            'anomaly' => $this->anomaly->toArray(),
            'evaluated_at' => $this->evaluated_at,
        ];
    }
}
