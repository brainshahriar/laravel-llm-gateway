<?php

namespace BrainShahriar\LlmGateway\Contracts;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use Generator;

/**
 * Every driver and every decorator implements this. A driver speaks HTTP to
 * one vendor; decorators (retry, circuit breaker, fallback, logging) wrap a
 * driver and add one behaviour each.
 */
interface LlmProvider
{
    /**
     * The configured provider name, e.g. 'openai'.
     */
    public function name(): string;

    /**
     * Send the request and wait for the whole answer.
     */
    public function generate(LlmRequest $request): LlmResponse;

    /**
     * Send the request and yield the answer in text chunks as it arrives.
     *
     * When the stream finishes, the generator returns an LlmResponse with
     * the full content and token usage if the provider reported it, or
     * null if it did not.
     *
     * @return Generator<int, string, mixed, LlmResponse|null>
     */
    public function stream(LlmRequest $request): Generator;
}
