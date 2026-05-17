<?php

declare(strict_types=1);

use App\Enums\AnswerStatus;
use App\Enums\ConfidenceBand;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('answers', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('question_id')->constrained()->cascadeOnDelete();

            $table->string('status', 24)->default(AnswerStatus::Pending->value);
            $table->text('text')->nullable();                 // final user-visible answer

            $table->string('confidence_band', 8)->default(ConfidenceBand::Low->value);
            $table->decimal('confidence_score', 4, 3)->default(0);   // 0.000..1.000

            // Pipeline timing — lets us see where latency lives.
            $table->unsignedInteger('embed_ms')->default(0);
            $table->unsignedInteger('retrieve_ms')->default(0);
            $table->unsignedInteger('rerank_ms')->default(0);
            $table->unsignedInteger('generate_ms')->default(0);
            $table->unsignedInteger('validate_ms')->default(0);

            $table->decimal('cost_usd', 8, 4)->default(0);
            $table->json('model_usage')->nullable();

            $table->boolean('has_stale_sources')->default(false);
            $table->boolean('refused')->default(false);
            $table->text('refusal_reason')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('answers');
    }
};
