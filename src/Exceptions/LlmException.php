<?php

namespace BrainShahriar\LlmGateway\Exceptions;

use RuntimeException;

/**
 * Base class for every exception this package throws, so callers can catch
 * them all with one catch block.
 */
class LlmException extends RuntimeException {}
