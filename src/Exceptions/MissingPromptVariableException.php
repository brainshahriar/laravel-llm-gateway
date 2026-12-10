<?php

namespace BrainShahriar\LlmGateway\Exceptions;

/**
 * A prompt template uses {{ placeholders }} that were not given values.
 */
class MissingPromptVariableException extends LlmException
{
    /**
     * @param  list<string>  $missing
     */
    public function __construct(public readonly array $missing)
    {
        parent::__construct(
            'Missing prompt variable(s): '.implode(', ', $missing).'. Pass them with ->with([...]).'
        );
    }
}
