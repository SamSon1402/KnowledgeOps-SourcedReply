<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSourceRequest;
use App\Http\Resources\SourceResource;
use App\Jobs\IngestSourceJob;
use App\Models\Source;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Crypt;

final class SourceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $sources = Source::query()
            ->where('tenant_id', $request->user()->tenant_id)
            ->latest()
            ->paginate(perPage: 50);

        return SourceResource::collection($sources);
    }

    public function store(StoreSourceRequest $request): SourceResource
    {
        $source = Source::create([
            'tenant_id'             => $request->user()->tenant_id,
            'kind'                  => $request->input('kind'),
            'name'                  => $request->string('name'),
            'config'                => $request->array('config'),
            'credentials_encrypted' => $this->encrypt((array) $request->input('credentials', [])),
        ]);

        IngestSourceJob::dispatch($source)->onQueue('ingest');

        return new SourceResource($source);
    }

    /**
     * Manually trigger a re-crawl. Idempotent — if the underlying
     * documents haven't changed (same content_hash) we skip them in
     * the ingester rather than re-embedding.
     */
    public function reindex(Source $source): JsonResponse
    {
        $this->authorize('update', $source);
        IngestSourceJob::dispatch($source)->onQueue('ingest');

        return response()->json([
            'source_id' => $source->id,
            'status'    => 'reindex_queued',
        ], 202);
    }

    /**
     * @param  array<string, string>  $plain
     * @return array<string, string>
     */
    private function encrypt(array $plain): array
    {
        return array_map(static fn (string $v) => Crypt::encryptString($v), $plain);
    }
}
