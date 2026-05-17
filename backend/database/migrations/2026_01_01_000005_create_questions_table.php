<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('conversation_id')->constrained()->cascadeOnDelete();

            $table->text('text');
            // Normalised form used for caching (lowercased, whitespace
            // collapsed, common stopwords kept — they matter for
            // retrieval). Stored explicitly so the same normalisation
            // is reproducible.
            $table->string('normalised_hash', 64)->index();

            $table->json('embedding_meta')->nullable();    // model used, dimensions
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
