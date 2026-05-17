<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('citations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('answer_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('chunk_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('document_id')->constrained()->restrictOnDelete();

            // 1-based position in the answer text (e.g. "[1]" → marker_index=1).
            // The frontend renders source pills using this ordinal.
            $table->unsignedSmallInteger('marker_index');

            // The exact character span within the chunk that supports
            // the claim. CitationValidator re-extracts this substring
            // and refuses to deliver the answer if it doesn't match
            // verbatim_quote within tolerance.
            $table->unsignedInteger('span_start');
            $table->unsignedInteger('span_end');
            $table->text('verbatim_quote');

            // chunk.content_version snapshot. If the chunk is later
            // re-ingested with new content, we know this citation is
            // stale (and the cache key invalidates).
            $table->unsignedInteger('chunk_version_at_cite');

            // Validation outcome, recorded for audit. `validated = true`
            // is a precondition for an answer reaching the user.
            $table->boolean('validated')->default(false);
            $table->text('validation_note')->nullable();

            $table->timestamps();

            $table->index(['answer_id', 'marker_index']);
            $table->index('chunk_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('citations');
    }
};
