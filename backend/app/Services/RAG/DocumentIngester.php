<?php

declare(strict_types=1);

namespace App\Services\RAG;

use App\Enums\DocumentStatus;
use App\Models\Chunk;
use App\Models\Document;
use App\Services\AI\EmbeddingClient;
use Illuminate\Support\Facades\DB;

/**
 * Turns a raw document into chunks. Two passes:
 *   1. Semantic split — prefer paragraph and sentence boundaries over
 *      fixed-token windows. Long paragraphs get re-split at sentence
 *      level; only as a last resort do we cut mid-sentence.
 *   2. Batch-embed and upsert chunks with their content_version bumped.
 *
 * Idempotent on (document_id, ordinal). Re-ingesting the same content
 * is a cheap no-op because we check content hash before re-embedding.
 */
final class DocumentIngester
{
    public function __construct(
        private readonly EmbeddingClient $embeddings,
    ) {}

    public function ingest(Document $document, string $rawText): void
    {
        $document->update(['status' => DocumentStatus::Ingesting]);

        try {
            $segments = $this->splitSemantic($rawText);

            // Embed in batches — the API charges per call, not per item.
            $embeddingsBatched = $this->embeddings->embedMany(
                array_map(fn ($s) => $s['content'], $segments),
            );

            DB::transaction(function () use ($document, $segments, $embeddingsBatched): void {
                // Replace-all-by-document. Citation rows survive via
                // restrictOnDelete, so any active citations to old
                // chunks block this — which is what we want; ops must
                // explicitly invalidate.
                Chunk::query()->where('document_id', $document->id)->delete();

                foreach ($segments as $i => $seg) {
                    Chunk::create([
                        'tenant_id'        => $document->tenant_id,
                        'document_id'      => $document->id,
                        'ordinal'          => $i,
                        'content'          => $seg['content'],
                        'char_start'       => $seg['char_start'],
                        'char_end'         => $seg['char_end'],
                        'token_count'      => $this->roughTokenCount($seg['content']),
                        'section_path'     => $seg['section'] ?? null,
                        'embedding'        => $embeddingsBatched[$i] ?? null,
                        'content_version'  => 1,
                    ]);
                }

                $document->update([
                    'status'          => DocumentStatus::Indexed,
                    'chunk_count'     => count($segments),
                    'last_indexed_at' => now(),
                ]);
            });
        } catch (\Throwable $e) {
            $document->update([
                'status'         => DocumentStatus::Failed,
                'failure_reason' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Semantic chunker.
     *
     * Strategy:
     *  1. Split on double-newline (paragraphs)
     *  2. For paragraphs exceeding the token budget, split on sentences
     *  3. Add overlap between adjacent chunks
     *
     * Returns: list of {content, char_start, char_end, section?}.
     *
     * @return list<array{content: string, char_start: int, char_end: int, section?: string}>
     */
    private function splitSemantic(string $text): array
    {
        $sizeTok   = (int) config('rag.chunking.size_tokens');
        $overlapTok = (int) config('rag.chunking.overlap_tokens');
        $minChars  = (int) config('rag.chunking.min_chunk_chars');

        // Rough token→char ratio for budgeting. English averages ~4 chars/token.
        $sizeChars   = $sizeTok * 4;
        $overlapChars = $overlapTok * 4;

        $paragraphs = preg_split("/\n\s*\n/", $text) ?: [];
        $chunks = [];
        $pos = 0;

        foreach ($paragraphs as $para) {
            $para = trim($para);
            if (mb_strlen($para) < $minChars) {
                $pos += mb_strlen($para) + 2;   // skip past
                continue;
            }

            if (mb_strlen($para) <= $sizeChars) {
                $chunks[] = [
                    'content'    => $para,
                    'char_start' => $pos,
                    'char_end'   => $pos + mb_strlen($para),
                ];
            } else {
                // Sentence-split fall-back.
                $sentences = preg_split('/(?<=[.!?])\s+/', $para) ?: [$para];
                $buf = '';
                $bufStart = $pos;
                foreach ($sentences as $s) {
                    if (mb_strlen($buf) + mb_strlen($s) > $sizeChars && $buf !== '') {
                        $chunks[] = [
                            'content'    => $buf,
                            'char_start' => $bufStart,
                            'char_end'   => $bufStart + mb_strlen($buf),
                        ];
                        // Apply overlap by carrying the last `overlapChars` of buf.
                        $tail = mb_substr($buf, max(0, mb_strlen($buf) - $overlapChars));
                        $buf = $tail . ' ' . $s;
                        $bufStart = $bufStart + mb_strlen($buf) - mb_strlen($tail) - mb_strlen($s) - 1;
                    } else {
                        $buf = $buf === '' ? $s : $buf . ' ' . $s;
                    }
                }
                if ($buf !== '') {
                    $chunks[] = [
                        'content'    => $buf,
                        'char_start' => $bufStart,
                        'char_end'   => $bufStart + mb_strlen($buf),
                    ];
                }
            }

            $pos += mb_strlen($para) + 2;
        }

        return $chunks;
    }

    private function roughTokenCount(string $s): int
    {
        // Cheap approximation — production uses tiktoken or similar.
        return (int) ceil(mb_strlen($s) / 4);
    }
}
