<?php

declare(strict_types=1);

use App\Enums\DocumentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('source_id')->constrained()->cascadeOnDelete();

            // External identifiers — same doc reappears under the same
            // (source_id, external_ref) on re-ingestion. Plus a content
            // hash so we skip re-indexing when content hasn't changed.
            $table->string('external_ref', 256);          // e.g. Drive fileId, Notion pageId
            $table->string('content_hash', 64);

            $table->string('title');
            $table->string('mime_type', 64);
            $table->string('canonical_url')->nullable();  // for click-through citations

            $table->string('status', 16)->default(DocumentStatus::Pending->value);
            $table->unsignedInteger('chunk_count')->default(0);

            // Provenance / freshness — `last_updated_at` is from the
            // *source* (e.g. Drive's modifiedTime), not our timestamps.
            // This is what StalenessDetector checks against.
            $table->timestamp('last_updated_at')->nullable();
            $table->timestamp('last_indexed_at')->nullable();

            $table->json('metadata')->nullable();         // author, tags, source path
            $table->text('failure_reason')->nullable();

            $table->timestamps();

            $table->unique(['source_id', 'external_ref']);
            $table->index(['tenant_id', 'status']);
            $table->index('last_updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
