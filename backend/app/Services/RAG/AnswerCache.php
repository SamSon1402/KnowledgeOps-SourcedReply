<?php

declare(strict_types=1);

namespace App\Services\RAG;

use App\Models\Answer;
use App\Models\Citation;
use App\Models\Question;
use Illuminate\Support\Facades\Redis;

/**
 * Optional cheap layer in front of the RAG pipeline. Keyed on
 * (tenant_id, normalised_hash, fingerprint of cited chunks). The
 * fingerprint changes when any cited chunk is re-ingested → cache miss
 * → fresh answer. This is the only safe way to cache RAG: by anchoring
 * cache lifetime to the underlying content's lifetime.
 *
 * Stored payload is just the Answer ID; on hit, we re-load the row
 * (with citations). Saves the embed → retrieve → rerank → generate
 * chain entirely.
 */
final class AnswerCache
{
    public function lookup(int $tenantId, Question $question): ?Answer
    {
        if (! config('rag.cache.enabled')) return null;

        $answerId = Redis::get($this->key($tenantId, $question->normalised_hash));
        if (!$answerId) return null;

        $answer = Answer::query()
            ->with('citations.chunk:id,content_version')
            ->find($answerId);

        if ($answer === null) return null;

        // Invalidate if any cited chunk has been re-ingested since.
        foreach ($answer->citations as $cite) {
            if ($cite->chunk_version_at_cite !== $cite->chunk->content_version) {
                $this->forget($tenantId, $question->normalised_hash);
                return null;
            }
        }

        return $answer;
    }

    public function remember(int $tenantId, Question $question, Answer $answer): void
    {
        if (! config('rag.cache.enabled')) return;

        Redis::setex(
            $this->key($tenantId, $question->normalised_hash),
            (int) config('rag.cache.ttl_seconds'),
            $answer->id,
        );
    }

    public function forget(int $tenantId, string $hash): void
    {
        Redis::del($this->key($tenantId, $hash));
    }

    private function key(int $tenantId, string $hash): string
    {
        return "ans:{$tenantId}:{$hash}";
    }
}
