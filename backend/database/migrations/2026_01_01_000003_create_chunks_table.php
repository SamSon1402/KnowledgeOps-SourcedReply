<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Schema::create can't express pgvector or tsvector directly, so
        // we build the base structure with the builder and add the
        // vector / tsvector columns + indexes via raw SQL.
        Schema::create('chunks', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('document_id')->constrained()->cascadeOnDelete();

            $table->unsignedSmallInteger('ordinal');         // 0-based position in doc
            $table->text('content');
            $table->unsignedInteger('char_start');           // offset in original doc
            $table->unsignedInteger('char_end');
            $table->unsignedInteger('token_count')->nullable();
            $table->string('section_path')->nullable();      // e.g. "§2.1 / Renewal"

            // Bumped each time the chunker re-emits this position with
            // different content. Caches and stored citations key on this
            // — invalidation is cheap.
            $table->unsignedInteger('content_version')->default(1);

            $table->timestamps();

            $table->index(['document_id', 'ordinal']);
        });

        // Add vector column (dimensions kept in sync with config/rag.php).
        $dim = (int) config('rag.embedding.dimensions', 1536);
        DB::statement("ALTER TABLE chunks ADD COLUMN embedding vector({$dim})");

        // FTS column + trigger for keyword retrieval (BM25-ish via
        // ts_rank_cd). English unaccent for multilingual tenants is a
        // tenant-config concern we'd add later.
        DB::statement("ALTER TABLE chunks ADD COLUMN content_fts tsvector
                       GENERATED ALWAYS AS (to_tsvector('english', content)) STORED");

        // Indexes
        // ivfflat is the right index for cosine similarity at this scale;
        // lists count should be ~ sqrt(num_chunks). 100 is a safe default
        // for tens of thousands of chunks; tune later.
        DB::statement('CREATE INDEX chunks_embedding_ivfflat
                       ON chunks USING ivfflat (embedding vector_cosine_ops)
                       WITH (lists = 100)');

        DB::statement('CREATE INDEX chunks_content_fts_gin
                       ON chunks USING gin (content_fts)');

        DB::statement('CREATE INDEX chunks_tenant_id_idx ON chunks (tenant_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('chunks');
    }
};
