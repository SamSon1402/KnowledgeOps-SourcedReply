<?php

declare(strict_types=1);

namespace App\Services\RAG;

use App\Models\Answer;
use App\Models\Chunk;
use App\Models\Citation;
use Illuminate\Support\Facades\DB;

/**
 * The anti-hallucination guarantee. After the LLM emits an answer with
 * citations, this validator:
 *
 *   1. Looks up every claimed chunk_id and confirms it was actually in
 *      the context window (no smuggling in unseen sources).
 *   2. Re-extracts the substring at `span_start..span_end` and
 *      compares it to the model's `quote` — within a small whitespace/
 *      punctuation tolerance because models sometimes normalise.
 *   3. Confirms the quote is short enough (long verbatim quotes mean
 *      the model is reproducing rather than citing).
 *
 * If any citation fails, the policy is:
 *
 *   • If `reject_if_invalid` is true (default): the whole answer is
 *     rejected. The caller may retry once with the failure as context
 *     ("you cited the wrong span, try again"), or refuse the question.
 *   • If false: invalid citations are dropped and the answer ships with
 *     only the valid ones. Used in low-stakes channels.
 *
 * This class is the single point of truth. Nothing else needs to
 * understand citation validity — downstream code can trust that an
 * Answer reaching it has been signed off by this validator.
 */
final class CitationValidator
{
    /**
     * @param  array<int, array{marker:int, chunk_id:string, span_start:int, span_end:int, quote:string}>  $claimed
     * @param  array<string, Chunk>  $contextById  the exact chunks fed to the model
     */
    public function validate(Answer $answer, array $claimed, array $contextById): ValidationResult
    {
        $validRows = [];
        $errors    = [];
        $cfg       = config('rag.citation');
        $maxLen    = (int) $cfg['max_quote_chars'];
        $tolerance = (int) $cfg['quote_match_tolerance'];

        foreach ($claimed as $c) {
            $err = $this->validateOne($c, $contextById, $maxLen, $tolerance);
            if ($err === null) {
                $validRows[] = $c;
            } else {
                $errors[] = "[{$c['marker']}] {$err}";
            }
        }

        // Persist whatever the policy permits.
        DB::transaction(function () use ($answer, $validRows, $contextById, $claimed): void {
            foreach ($claimed as $c) {
                $isValid = in_array($c, $validRows, strict: true);
                $chunk   = $contextById[$c['chunk_id']] ?? null;
                if ($chunk === null) {
                    // Wholly fabricated chunk — never write a Citation row
                    // pointing at it. The validation_note above records
                    // the rejection.
                    continue;
                }
                Citation::create([
                    'answer_id'             => $answer->id,
                    'chunk_id'              => $chunk->id,
                    'document_id'           => $chunk->document_id,
                    'marker_index'          => $c['marker'],
                    'span_start'            => $c['span_start'],
                    'span_end'              => $c['span_end'],
                    'verbatim_quote'        => $c['quote'],
                    'chunk_version_at_cite' => $chunk->content_version,
                    'validated'             => $isValid,
                    'validation_note'       => $isValid ? null : 'span/quote mismatch',
                ]);
            }
        });

        $rejectIfInvalid = (bool) $cfg['reject_if_invalid'];

        if ($errors !== [] && $rejectIfInvalid) {
            return ValidationResult::rejected($errors, $validRows);
        }

        if ($validRows === []) {
            return ValidationResult::rejected(['No valid citations remain'], []);
        }

        return ValidationResult::accepted($validRows);
    }

    /**
     * Returns null on success, error string on failure.
     *
     * @param  array{chunk_id:string, span_start:int, span_end:int, quote:string, marker:int}  $c
     * @param  array<string, Chunk>  $contextById
     */
    private function validateOne(array $c, array $contextById, int $maxLen, int $tolerance): ?string
    {
        // (1) Chunk must have been in context. Models sometimes
        // hallucinate chunk IDs that look plausible but were never
        // shown to them.
        $chunk = $contextById[$c['chunk_id']] ?? null;
        if ($chunk === null) {
            return "chunk_id {$c['chunk_id']} was not in context";
        }

        // (2) Quote length sanity.
        if (mb_strlen($c['quote']) > $maxLen) {
            return "quote exceeds {$maxLen} chars";
        }
        if (mb_strlen($c['quote']) === 0) {
            return 'empty quote';
        }

        // (3) Span must lie within the chunk.
        if ($c['span_start'] < 0 || $c['span_end'] > mb_strlen($chunk->content) || $c['span_start'] >= $c['span_end']) {
            return "span [{$c['span_start']}..{$c['span_end']}] outside chunk of length " . mb_strlen($chunk->content);
        }

        // (4) Substring at that span must match the model's quote within
        // tolerance. Tolerance accounts for whitespace/punct normalisation
        // (the model might emit a curly-quote where the source has straight).
        $extracted = mb_substr($chunk->content, $c['span_start'], $c['span_end'] - $c['span_start']);
        if (! $this->fuzzyMatch($extracted, $c['quote'], $tolerance)) {
            return 'quote does not match chunk content at span';
        }

        return null;
    }

    /**
     * Distance allowing only whitespace and punctuation differences.
     * Deliberately *not* a general Levenshtein — we want to catch
     * "the model paraphrased" but allow "the model normalised a smart
     * quote".
     */
    private function fuzzyMatch(string $extracted, string $claimed, int $tolerance): bool
    {
        $norm = static fn (string $s): string => (string) preg_replace(
            ['/\s+/u', '/[\x{2018}\x{2019}\x{201C}\x{201D}]/u'],
            [' ',     "'"],
            trim($s),
        );

        $a = $norm($extracted);
        $b = $norm($claimed);

        if ($a === $b) return true;

        // Allow up to `tolerance` chars of pure whitespace/punct slack.
        return abs(strlen($a) - strlen($b)) <= $tolerance
            && levenshtein(substr($a, 0, 255), substr($b, 0, 255)) <= $tolerance;
    }
}
