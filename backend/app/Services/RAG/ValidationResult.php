<?php

declare(strict_types=1);

namespace App\Services\RAG;

/**
 * Outcome of CitationValidator::validate(). Immutable; constructed via
 * the named factories so a caller can't build a state where `accepted`
 * is true but errors are also present.
 */
final readonly class ValidationResult
{
    public function __construct(
        public bool   $accepted,
        /** @var list<string> */
        public array  $errors,
        /** @var list<array<string, mixed>> */
        public array  $validCitations,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $valid
     */
    public static function accepted(array $valid): self
    {
        return new self(true, [], $valid);
    }

    /**
     * @param  list<string>  $errors
     * @param  list<array<string, mixed>>  $stillValid
     */
    public static function rejected(array $errors, array $stillValid): self
    {
        return new self(false, $errors, $stillValid);
    }
}
