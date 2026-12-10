<?php

namespace BrainShahriar\LlmGateway\Jobs;

use BrainShahriar\LlmGateway\Data\LlmRequest;
use BrainShahriar\LlmGateway\Data\LlmResponse;
use BrainShahriar\LlmGateway\Events\LlmJobFailed;
use BrainShahriar\LlmGateway\Exceptions\CircuitOpenException;
use BrainShahriar\LlmGateway\Exceptions\ContentFilteredException;
use BrainShahriar\LlmGateway\Exceptions\LlmException;
use BrainShahriar\LlmGateway\Exceptions\ProviderException;
use BrainShahriar\LlmGateway\LlmManager;
use BrainShahriar\LlmGateway\StructuredOutput\StructuredGenerator;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Container\Container;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\ThrottlesExceptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * Generates a response on the queue and hands it to a result handler.
 *
 * The handler is an invokable CLASS NAME plus constructor arguments, never a
 * closure: closures cannot be serialised onto a queue. It is built by the
 * container (so it can also type-hint services) and called as
 * $handler(LlmResponse $response, LlmRequest $request).
 */
class GenerateLlmResponse implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    /**
     * @param  class-string  $handlerClass
     * @param  array<string, mixed>  $handlerArgs  named constructor arguments; must be serialisable
     * @param  array<string, mixed>|null  $schema  set by ->asJson()
     */
    public function __construct(
        public LlmRequest $request,
        public ?string $provider,
        public string $handlerClass,
        public array $handlerArgs = [],
        public ?array $schema = null,
    ) {}

    /**
     * A deadline instead of $tries. With exponential backoff, "$tries = 5"
     * can mean ten seconds or ten minutes; a deadline means what it says.
     */
    public function retryUntil(): DateTimeInterface
    {
        return Carbon::now()->addMinutes((int) Config::get('llm.queue.retry_until_minutes', 10));
    }

    /**
     * Laravel's own circuit breaker for queued jobs: after 10 provider
     * failures, stop running these jobs for 5 minutes. Keyed per provider and
     * shared by every job, and only for provider failures - a schema failure
     * is not a reason to pause everything.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new ThrottlesExceptions(10, 5 * 60))
                ->by('llm-gateway:'.($this->provider ?? 'default'))
                ->when(fn (Throwable $e) => $e instanceof ProviderException || $e instanceof CircuitOpenException)
                ->backoff(1),
        ];
    }

    public function handle(LlmManager $llm): void
    {
        $provider = $llm->driver($this->provider);

        try {
            $response = $this->schema === null
                ? $provider->generate($this->request)
                : (new StructuredGenerator)->generate(
                    $provider,
                    $this->request,
                    $this->schema,
                    (int) Config::get('llm.structured.max_attempts', 3),
                );
        } catch (LlmException $e) {
            // A permanent error (bad request, bad key, blocked content, wrong
            // schema) fails identically on every retry: fail now instead of
            // retrying until the deadline.
            if (! self::worthRetrying($e) && $this->job !== null) {
                $this->fail($e);

                return;
            }

            throw $e;
        }

        $this->callHandler($response);
    }

    public function failed(Throwable $e): void
    {
        Event::dispatch(new LlmJobFailed($this->request, $e, $this->provider));
    }

    public static function worthRetrying(Throwable $e): bool
    {
        if ($e instanceof CircuitOpenException) {
            return true;
        }

        return $e instanceof ProviderException
            && ! $e instanceof ContentFilteredException
            && $e->isRetryable();
    }

    private function callHandler(LlmResponse $response): void
    {
        $handler = Container::getInstance()->make($this->handlerClass, $this->handlerArgs);

        if (! is_callable($handler)) {
            throw new LlmException("Result handler [{$this->handlerClass}] is not invokable.");
        }

        $handler($response, $this->request);
    }
}
