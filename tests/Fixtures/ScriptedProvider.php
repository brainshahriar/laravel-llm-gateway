<?php

namespace BrainShahriar\LlmGateway\Tests\Fixtures;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Data\TokenUsage;
use Generator;
use Throwable;

/**
 * A provider that follows a script: each call takes the next entry, returning
 * it (string or LlmResponse) or throwing it (Throwable). Counts its calls.
 */
final class ScriptedProvider implements LlmProvider
{
    public int $calls = 0;

    /** @var list<LlmRequest> */
    public array $requests = [];

    /**
     * @param  list<string|LlmResponse|Throwable>  $script
     */
    public function __construct(private string $name = 'scripted', private array $script = []) {}

    public function name(): string
    {
        return $this->name;
    }

    public function generate(LlmRequest $request): LlmResponse
    {
        $this->calls++;
        $this->requests[] = $request;

        $next = array_shift($this->script) ?? 'ok';

        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next instanceof LlmResponse
            ? $next
            : new LlmResponse($next, "{$this->name}-model", $this->name, new TokenUsage(10, 4));
    }

    public function stream(LlmRequest $request): Generator
    {
        $response = $this->generate($request);

        foreach (str_split($response->content, 3) as $chunk) {
            yield $chunk;
        }

        return $response;
    }
}
