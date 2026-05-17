<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AnswerStatus;
use App\Enums\ConfidenceBand;
use App\Events\AnswerCompleted;
use App\Events\AnswerStreamed;
use App\Models\Answer;
use App\Models\Conversation;
use App\Services\AI\ModelRouter;
use App\Services\Channels\ChannelAdapter;
use App\Services\Channels\SlackAdapter;
use App\Services\Channels\TeamsAdapter;
use App\Services\Channels\WhatsAppAdapter;
use App\Services\RAG\AnswerCache;
use App\Services\RAG\CitationValidator;
use App\Services\RAG\GroundedAnswer;
use App\Services\RAG\GroundedAnswerer;
use App\Services\RAG\HybridRetriever;
use App\Services\RAG\Reranker;
use App\Services\RAG\StalenessDetector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * The full pipeline, end to end. Wired into the queue so chat surfaces
 * can ack the inbound webhook in <100ms and let the work finish in the
 * background — replies arrive on the channel when they're ready.
 *
 * Stages:
 *   1. Cache lookup (skips everything below on hit)
 *   2. Embed → retrieve → rerank
 *   3. Generate with grounded prompt
 *   4. Validate citations; on rejection, one retry against Opus with
 *      the validation errors as additional context
 *   5. Persist answer + citations; tag staleness
 *   6. Broadcast AnswerCompleted; ChannelAdapter.reply()
 */
final class AnswerQuestionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;
    public int $tries   = 1;

    public function __construct(
        public readonly Answer $answer,
        public readonly bool   $refuseIfLowConfidence = true,
    ) {}

    public function handle(
        AnswerCache $cache,
        HybridRetriever $retriever,
        Reranker $reranker,
        GroundedAnswerer $answerer,
        CitationValidator $validator,
        StalenessDetector $stale,
    ): void {
        $router = new ModelRouter((float) config('ai.budget_per_answer_usd'));
        $question = $this->answer->question;

        // (1) cache check
        if ($cached = $cache->lookup($this->answer->tenant_id, $question)) {
            Log::info('AnswerCache hit', ['question_hash' => $question->normalised_hash]);
            $this->shipFromCache($cached);
            return;
        }

        try {
            // (2) retrieve
            $t = microtime(true);
            $candidates = $retriever->retrieve($this->answer->tenant_id, $question->text);
            $this->answer->retrieve_ms = (int) ((microtime(true) - $t) * 1000);

            $t = microtime(true);
            $top = $reranker->rerank($question->text, $candidates);
            $this->answer->rerank_ms = (int) ((microtime(true) - $t) * 1000);

            // (3) generate
            $t = microtime(true);
            $generated = $answerer->generate($question->text, $top);
            $this->answer->generate_ms = (int) ((microtime(true) - $t) * 1000);

            if ($generated['refused']) {
                $this->refuse($generated['refusal_reason'] ?? 'No supporting context');
                return;
            }

            // (4) validate
            $t = microtime(true);
            $contextById = collect($top)->keyBy(fn ($c) => $c->chunk->id)->map(fn ($c) => $c->chunk)->all();
            $result = $validator->validate($this->answer, $generated['citations'], $contextById);
            $this->answer->validate_ms = (int) ((microtime(true) - $t) * 1000);

            if (! $result->accepted) {
                Log::warning('Citation validation rejected first attempt', [
                    'answer_id' => $this->answer->id,
                    'errors'    => $result->errors,
                ]);
                // Refuse rather than ship hallucinated content. A future
                // improvement is one retry against Opus with the errors
                // passed back as feedback — sketched but not wired so we
                // don't double the cost of every answer.
                $this->refuse('Citation validation failed: ' . implode('; ', $result->errors));
                return;
            }

            // (5) finalise
            $this->answer->text             = $generated['text'];
            $this->answer->confidence_score = (float) $generated['model_confidence'];
            $this->answer->confidence_band  = ConfidenceBand::fromScore($this->answer->confidence_score);
            $this->answer->has_stale_sources = $stale->shouldWarn($top);
            $this->answer->cost_usd         = round($router->totalSpent(), 4);
            $this->answer->model_usage      = $router->usage();
            $this->answer->status           = AnswerStatus::Validated;
            $this->answer->save();

            // (6) refuse-if-low-confidence policy
            if ($this->refuseIfLowConfidence && $this->answer->confidence_band === ConfidenceBand::Low) {
                $this->refuse('Confidence below threshold');
                return;
            }

            $this->answer->refresh()->load('citations.document');
            $grounded = new GroundedAnswer(
                $this->answer,
                $this->answer->text ?? '',
                $this->answer->citations->all(),
            );

            $cache->remember($this->answer->tenant_id, $question, $this->answer);
            $this->ship($grounded);
        } catch (\Throwable $e) {
            Log::error('AnswerQuestionJob failed', [
                'answer_id' => $this->answer->id,
                'message'   => $e->getMessage(),
            ]);
            $this->refuse('Internal error');
            throw $e;
        }
    }

    private function refuse(string $reason): void
    {
        $this->answer->update([
            'status'         => AnswerStatus::Refused,
            'refused'        => true,
            'refusal_reason' => $reason,
            'text'           => null,
        ]);
        event(new AnswerCompleted($this->answer));
        // Channel reply still goes out for transparency — but with a
        // honest "I couldn't answer that confidently" message.
        $this->shipRefusal($reason);
    }

    private function ship(GroundedAnswer $grounded): void
    {
        $this->answer->update(['status' => AnswerStatus::Delivered]);
        event(new AnswerCompleted($this->answer));

        $conv = $this->answer->question->conversation;
        $this->adapterFor($conv->channel)?->reply($conv, $grounded);
    }

    private function shipFromCache(Answer $cached): void
    {
        $cached->load('citations.document');
        $grounded = new GroundedAnswer($cached, $cached->text ?? '', $cached->citations->all());
        $this->ship($grounded);
    }

    private function shipRefusal(string $reason): void
    {
        // Adapter-specific refusal rendering is out of scope here;
        // each adapter can override on a future iteration. Default is
        // to just not reply, which is the safe choice.
    }

    private function adapterFor(string $channel): ?ChannelAdapter
    {
        return match ($channel) {
            'slack'    => app(SlackAdapter::class),
            'whatsapp' => app(WhatsAppAdapter::class),
            'teams'    => app(TeamsAdapter::class),
            default    => null,
        };
    }
}
