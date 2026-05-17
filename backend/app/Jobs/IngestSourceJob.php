<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Source;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Walks a Source (Drive folder, Notion space, etc.), upserts Document
 * rows, and fans out one IngestDocumentJob per document that changed
 * since last sync.
 *
 * The actual crawling is delegated to a per-kind adapter (sketched —
 * not in this slice). The pattern parallels ChannelAdapter: one
 * interface, one implementation per platform.
 */
final class IngestSourceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;     // 30 minutes — Drive folders can be big
    public int $tries   = 2;

    public function __construct(public readonly Source $source) {}

    public function handle(): void
    {
        // TODO: Dispatch to a kind-specific crawler:
        //   $crawler = app("ingester.{$this->source->kind->value}");
        //   foreach ($crawler->walk($this->source) as $docMeta) {
        //       $doc = Document::updateOrCreate(
        //           ['source_id' => $this->source->id, 'external_ref' => $docMeta->externalRef],
        //           [...]
        //       );
        //       if ($doc->wasRecentlyCreated || $doc->content_hash !== $docMeta->hash) {
        //           IngestDocumentJob::dispatch($doc, $docMeta->rawText)->onQueue('ingest');
        //       }
        //   }
        Log::info('IngestSourceJob mock invoked', ['source_id' => $this->source->id]);

        $this->source->update(['last_synced_at' => now()]);
    }
}
