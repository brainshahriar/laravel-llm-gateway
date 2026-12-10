<?php

namespace BrainShahriar\LlmGateway\Tests\Fixtures;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;

/**
 * An invokable result handler for queue tests.
 */
final class RecordingHandler
{
    /** @var list<array{ticketId: int|null, content: string}> */
    public static array $calls = [];

    public function __construct(public ?int $ticketId = null) {}

    public function __invoke(LlmResponse $response, LlmRequest $request): void
    {
        self::$calls[] = ['ticketId' => $this->ticketId, 'content' => $response->content];
    }
}
