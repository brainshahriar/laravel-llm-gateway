<?php

namespace BrainShahriar\LlmGateway\Testing;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use Generator;

/**
 * The provider FakeLlmManager hands out. It records every request on the
 * manager and answers from the manager's queue of canned responses.
 */
final class FakeProvider implements LlmProvider
{
    public function __construct(
        private FakeLlmManager $manager,
        private string $name,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function generate(LlmRequest $request): LlmResponse
    {
        return $this->manager->respond($request, $this->name);
    }

    /**
     * Yields the canned content in word-sized chunks, like a real stream.
     */
    public function stream(LlmRequest $request): Generator
    {
        $response = $this->manager->respond($request, $this->name);

        foreach (preg_split('/(?<=\s)/u', $response->content, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $chunk) {
            yield $chunk;
        }

        return $response;
    }
}
