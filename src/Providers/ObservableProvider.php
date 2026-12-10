<?php

namespace BrainShahriar\LlmGateway\Providers;

use BrainShahriar\LlmGateway\Contracts\LlmProvider;
use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Data\TokenUsage;
use BrainShahriar\LlmGateway\Events\LlmRequestCompleted;
use BrainShahriar\LlmGateway\Events\LlmRequestFailed;
use BrainShahriar\LlmGateway\Events\LlmRequestStarted;
use BrainShahriar\LlmGateway\Support\CostCalculator;
use Generator;
use Illuminate\Contracts\Events\Dispatcher;
use Throwable;

/**
 * Decorator: prices the response and fires events. Logging is a listener on
 * those events, so installers can turn our logging off and listen themselves,
 * and no driver ever contains logging code.
 *
 * It is the OUTERMOST decorator, so it sees which provider finally answered
 * (after any fallback) and the total time including retries.
 */
final class ObservableProvider implements LlmProvider
{
    public function __construct(
        private LlmProvider $inner,
        private Dispatcher $events,
        private CostCalculator $costs,
    ) {}

    public function name(): string
    {
        return $this->inner->name();
    }

    public function generate(LlmRequest $request): LlmResponse
    {
        $this->events->dispatch(new LlmRequestStarted($request, $this->name()));
        $startedAt = hrtime(true);

        try {
            $response = $this->inner->generate($request);
        } catch (Throwable $e) {
            $this->events->dispatch(new LlmRequestFailed($request, $e, $this->name(), $this->elapsedMs($startedAt)));

            throw $e;
        }

        $response = $this->priced($response);

        $this->events->dispatch(new LlmRequestCompleted($request, $response, $this->elapsedMs($startedAt)));

        return $response;
    }

    public function stream(LlmRequest $request): Generator
    {
        $this->events->dispatch(new LlmRequestStarted($request, $this->name()));
        $startedAt = hrtime(true);
        $content = '';

        try {
            $stream = $this->inner->stream($request);

            foreach ($stream as $chunk) {
                $content .= $chunk;

                yield $chunk;
            }

            $final = $stream->getReturn();
        } catch (Throwable $e) {
            $this->events->dispatch(new LlmRequestFailed($request, $e, $this->name(), $this->elapsedMs($startedAt)));

            throw $e;
        }

        $response = $this->priced($final instanceof LlmResponse
            ? $final
            : new LlmResponse($content, $request->model ?? 'unknown', $this->name(), TokenUsage::zero()));

        $this->events->dispatch(new LlmRequestCompleted($request, $response, $this->elapsedMs($startedAt)));

        return $response;
    }

    /**
     * Price at call time and store it on the row: if it were computed when
     * the dashboard is read, history would change whenever prices change.
     */
    private function priced(LlmResponse $response): LlmResponse
    {
        return $response->costUsd !== null
            ? $response
            : $response->withCostUsd($this->costs->calculate($response->model, $response->usage));
    }

    private function elapsedMs(int|float $startedAt): float
    {
        return round((hrtime(true) - $startedAt) / 1_000_000, 2);
    }
}
