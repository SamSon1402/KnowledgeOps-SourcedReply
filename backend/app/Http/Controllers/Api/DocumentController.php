<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class DocumentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $docs = Document::query()
            ->where('tenant_id', $request->user()->tenant_id)
            ->when($request->filled('source_id'), fn ($q) =>
                $q->where('source_id', $request->string('source_id')))
            ->when($request->boolean('stale_only'), fn ($q) =>
                $q->where('status', DocumentStatus::Stale))
            ->latest('last_updated_at')
            ->paginate(perPage: 50);

        return DocumentResource::collection($docs);
    }

    public function show(Document $document): DocumentResource
    {
        $this->authorize('view', $document);
        return new DocumentResource($document);
    }
}
