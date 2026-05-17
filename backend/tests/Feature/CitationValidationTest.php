<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Chunk;
use App\Models\Document;
use App\Models\Question;
use App\Services\RAG\CitationValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Pgvector\Laravel\Vector;
use Tests\TestCase;

/**
 * The single most important test in this codebase. CitationValidator
 * is the line between "answers grounded in real documents" and
 * "confident hallucinations". If this test ever goes red, the
 * production app is unsafe to ship.
 */
final class CitationValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_citation_with_matching_span_is_accepted(): void
    {
        $chunk = $this->makeChunk(content: 'The contract renews on 14 March 2027 unless terminated.');
        $answer = $this->makeAnswer();

        $claimed = [[
            'marker'     => 1,
            'chunk_id'   => $chunk->id,
            'span_start' => 4,
            'span_end'   => 39,
            'quote'      => 'contract renews on 14 March 2027',
        ]];

        $result = app(CitationValidator::class)->validate($answer, $claimed, [$chunk->id => $chunk]);

        $this->assertTrue($result->accepted);
        $this->assertSame([], $result->errors);
        $this->assertDatabaseHas('citations', [
            'answer_id' => $answer->id,
            'validated' => true,
        ]);
    }

    public function test_fabricated_quote_is_rejected_and_marked_invalid(): void
    {
        $chunk = $this->makeChunk(content: 'The contract renews on 14 March 2027 unless terminated.');
        $answer = $this->makeAnswer();

        // Model claimed the chunk says something it doesn't.
        $claimed = [[
            'marker'     => 1,
            'chunk_id'   => $chunk->id,
            'span_start' => 0,
            'span_end'   => 30,
            'quote'      => 'The contract was terminated last year', // fabricated
        ]];

        $result = app(CitationValidator::class)->validate($answer, $claimed, [$chunk->id => $chunk]);

        $this->assertFalse($result->accepted);
        $this->assertNotEmpty($result->errors);
        $this->assertDatabaseHas('citations', [
            'answer_id' => $answer->id,
            'validated' => false,
        ]);
    }

    public function test_citation_pointing_at_chunk_not_in_context_is_rejected(): void
    {
        $shownChunk  = $this->makeChunk(content: 'Visible context chunk.');
        $hiddenChunk = $this->makeChunk(content: 'Chunk that was never shown to the model.');
        $answer = $this->makeAnswer();

        // Model tries to smuggle in a chunk that wasn't in its context.
        $claimed = [[
            'marker'     => 1,
            'chunk_id'   => $hiddenChunk->id,
            'span_start' => 0,
            'span_end'   => 20,
            'quote'      => 'Chunk that was never',
        ]];

        $result = app(CitationValidator::class)->validate($answer, $claimed, [$shownChunk->id => $shownChunk]);

        $this->assertFalse($result->accepted);
        $this->assertStringContainsString('was not in context', $result->errors[0]);
    }

    public function test_minor_whitespace_difference_is_tolerated(): void
    {
        $chunk = $this->makeChunk(content: "The   contract\n\nrenews on 14 March 2027.");
        $answer = $this->makeAnswer();

        $claimed = [[
            'marker'     => 1,
            'chunk_id'   => $chunk->id,
            'span_start' => 0,
            'span_end'   => mb_strlen($chunk->content),
            'quote'      => 'The contract renews on 14 March 2027.',  // collapsed whitespace
        ]];

        $result = app(CitationValidator::class)->validate($answer, $claimed, [$chunk->id => $chunk]);

        $this->assertTrue($result->accepted);
    }

    private function makeChunk(string $content): Chunk
    {
        $doc = Document::factory()->create();
        return Chunk::create([
            'tenant_id'       => $doc->tenant_id,
            'document_id'     => $doc->id,
            'ordinal'         => 0,
            'content'         => $content,
            'char_start'      => 0,
            'char_end'        => mb_strlen($content),
            'content_version' => 1,
            'embedding'       => new Vector(array_fill(0, 1536, 0.0)),
        ]);
    }

    private function makeAnswer(): Answer
    {
        $question = Question::factory()->create();
        return Answer::create([
            'tenant_id'   => $question->tenant_id,
            'question_id' => $question->id,
        ]);
    }
}
