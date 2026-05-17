<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Thrown when CitationValidator rejects all citations and policy is
 * `reject_if_invalid`. The job catches this and refuses the answer
 * cleanly rather than shipping unsupported text.
 */
final class CitationValidationFailedException extends \RuntimeException {}
