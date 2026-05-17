<?php

declare(strict_types=1);

use App\Enums\SourceKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // pgvector is the substrate for embeddings — installed once,
        // then chunks.embedding uses it.
        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');

        Schema::create('sources', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();

            $table->string('kind', 32);                     // SourceKind enum
            $table->string('name');                         // human label, e.g. "Legal Drive folder"
            $table->json('config');                         // path/spaceKey/etc per kind
            $table->json('credentials_encrypted')->nullable();

            $table->timestamp('last_synced_at')->nullable();
            $table->unsignedInteger('document_count')->default(0);
            $table->unsignedInteger('chunk_count')->default(0);

            $table->timestamps();

            $table->index(['tenant_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sources');
    }
};
