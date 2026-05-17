<?php

declare(strict_types=1);

namespace App\Services\RAG;

use App\Models\Answer;
use App\Models\Citation;

/**
 * The validated, source-grounded answer. Constructed only after
 * CitationValidator has signed off — anything reaching a ChannelAdapter
 * via this type is guaranteed to have verified citations.
 *
 * Carries both the model's text (with [n] markers) and the Citation
 * rows so each adapter can render them in its native format without
 * additional DB lookups.
 */
final readonly class GroundedAnswer
{
    /**
     * @param  array<int, Citation>  $citations  ordered by marker_index
     */
    public function __construct(
        public Answer  $answer,
        public string  $text,
        public array   $citations,
    ) {}

    public function renderedTextWithMarkers(): string
    {
        return $this->text;
    }

    /**
     * Plain-text fallback (used by Slack as the notification preview).
     * Strips the [n] markers; adapters wanting them keep them.
     */
    public function plainText(): string
    {
        return (string) preg_replace('/\s?\[\d+\]/', '', $this->text);
    }

    public function hasStaleSources(): bool
    {
        return $this->answer->has_stale_sources;
    }

    /**
     * @return array<int, Citation>
     */
    public function citations(): array
    {
        return $this->citations;
    }
}
