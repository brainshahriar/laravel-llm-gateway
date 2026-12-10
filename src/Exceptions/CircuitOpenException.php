<?php

namespace BrainShahriar\LlmGateway\Exceptions;

/**
 * The provider failed too often recently, so it is not being called at all
 * until its cooldown ends.
 */
class CircuitOpenException extends LlmException
{
    /**
     * @param  int  $secondsRemaining  0 means the cooldown is over and another
     *                                 worker is already sending the one trial request
     */
    public function __construct(
        public readonly string $provider,
        public readonly int $secondsRemaining,
    ) {
        parent::__construct(
            "The circuit for provider [{$provider}] is open after repeated failures. "
            .($secondsRemaining > 0
                ? "It will allow a trial request in {$secondsRemaining} second(s)."
                : 'A trial request is already in progress.')
        );
    }
}
