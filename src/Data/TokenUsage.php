<?php

namespace BrainShahriar\LlmGateway\Data;

final readonly class TokenUsage
{
    public function __construct(
        public int $inputTokens,
        public int $outputTokens,
    ) {}

    public static function zero(): self
    {
        return new self(0, 0);
    }

    public function total(): int
    {
        return $this->inputTokens + $this->outputTokens;
    }

    /**
     * Add two usages together, e.g. across structured-output correction
     * attempts, so the cost reflects every call that was paid for.
     */
    public function plus(self $other): self
    {
        return new self(
            $this->inputTokens + $other->inputTokens,
            $this->outputTokens + $other->outputTokens,
        );
    }
}
