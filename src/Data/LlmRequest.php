<?php

namespace BrainShahriar\LlmGateway\Data;

use InvalidArgumentException;

/**
 * An immutable description of one call to a model. The with*() methods
 * return a new instance and never change this one.
 */
final readonly class LlmRequest
{
    /**
     * @param  list<Message>  $messages
     * @param  string|null  $model  null means "use the provider's configured model"
     * @param  float|null  $temperature  null means "use the provider's default"
     * @param  array<string, mixed>|null  $jsonSchema  set by asJson()
     * @param  array<string, mixed>  $metadata  free-form, carried into the log row
     */
    public function __construct(
        public array $messages,
        public ?string $model = null,
        public ?float $temperature = null,
        public ?int $maxTokens = null,
        public ?array $jsonSchema = null,
        public array $metadata = [],
    ) {
        if (! array_is_list($messages)) {
            throw new InvalidArgumentException('Messages must be a list.');
        }

        foreach ($messages as $message) {
            if (! $message instanceof Message) {
                throw new InvalidArgumentException('Every message must be a '.Message::class.' instance.');
            }
        }
    }

    /**
     * Replace the messages.
     */
    public function withMessages(Message ...$messages): self
    {
        return new self(array_values($messages), $this->model, $this->temperature, $this->maxTokens, $this->jsonSchema, $this->metadata);
    }

    /**
     * Keep the current messages and add more at the end.
     */
    public function withAppendedMessages(Message ...$messages): self
    {
        return $this->withMessages(...$this->messages, ...$messages);
    }

    public function withModel(?string $model): self
    {
        return new self($this->messages, $model, $this->temperature, $this->maxTokens, $this->jsonSchema, $this->metadata);
    }

    /**
     * @param  array<string, mixed>|null  $schema
     */
    public function withJsonSchema(?array $schema): self
    {
        return new self($this->messages, $this->model, $this->temperature, $this->maxTokens, $schema, $this->metadata);
    }

    /**
     * Merge keys into the metadata.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function withMetadata(array $metadata): self
    {
        return new self($this->messages, $this->model, $this->temperature, $this->maxTokens, $this->jsonSchema, array_merge($this->metadata, $metadata));
    }
}
