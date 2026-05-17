<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Document;
use App\Services\RAG\DocumentIngester;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class IngestDocumentJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries   = 3;

    public function __construct(
        public readonly Document $document,
        public readonly string   $rawText,
    ) {}

    /**
     * Two ingestion jobs for the same doc shouldn't race — if a webhook
     * triggers re-ingestion while one is in flight, the second is
     * skipped until the first releases its lock.
     */
    public function uniqueId(): string
    {
        return "ingest-doc-{$this->document->id}";
    }

    public function handle(DocumentIngester $ingester): void
    {
        $ingester->ingest($this->document, $this->rawText);
    }
}
