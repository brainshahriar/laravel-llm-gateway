<?php

namespace BrainShahriar\LlmGateway\Exceptions;

/**
 * Something the installer must fix in config/llm.php or .env, such as a
 * missing API key or model name. Never retried and never sent to a fallback:
 * it should be loud.
 */
class InvalidConfigurationException extends LlmException {}
