# KnowledgeOps-SourcedReply

RAG-over-internal-docs that answers in Slack/Teams/WhatsApp, with every claim linked to the exact source paragraph — and an explicit citation-validation step that catches the model when it tries to make things up.

Same stack as the other two: **Laravel 11 (PHP 8.3)** + **Next.js 15 (App Router, TS strict)**, with **pgvector** for embeddings and a multi-channel adapter pattern for the chat platforms.

Built around one observation from Tom Whiteley's LinkedIn: most enterprise AI chat tools confidently produce answers nobody can verify. That's not a UI problem — it's an architecture problem. Citations have to be *enforced*, not *suggested*.

---

## What's different about this one

The other two projects were about *doing things*. This one is about *not lying*. Three design choices follow from that:

1. **Citations are structured data, not strings**: every citation records the source chunk ID *plus the exact character span within that chunk that supports the claim*. After generation, `CitationValidator` re-extracts that substring and refuses to ship the answer if it doesn't match what the model claimed. Hallucinated quotes never reach the user.

2. **Hybrid retrieval, not pure vector search**: BM25 + dense retrieval + reciprocal rank fusion. Pure dense search loses on exact-match queries ("when does the Acme MSA renew" — the doc literally says "Acme MSA renews on"); pure BM25 loses on semantic queries. The fusion picks both up.

3. **Staleness is a first-class concern**: `StalenessDetector` tags every answer with the oldest source it used. The reply shows a warning when that exceeds a threshold. Stale answers are worse than no answer.

## Architecture

```
   Slack / Teams / WhatsApp webhook
              │
              ▼
   ┌──────────────────────────────────────┐
   │  ChannelAdapter (one per platform)   │
   │   • verifies webhook signature       │
   │   • normalises to IncomingMessage    │
   │   • formats reply per platform       │
   │       Slack   → blocks + accessory   │
   │       Teams   → adaptive card        │
   │       WhatsApp→ text + footnotes     │
   └──────────────┬───────────────────────┘
                  ▼
   ┌──────────────────────────────────────┐
   │  AnswerQuestionJob   (queued)        │
   │                                      │
   │  ① Embed query        (haiku/local)  │
   │  ② HybridRetriever                   │
   │     • BM25  (Postgres FTS)           │
   │     • dense (pgvector cosine)        │
   │     • merge via RRF, k=20            │
   │  ③ Reranker (cross-encoder), keep 5  │
   │  ④ GroundedAnswerer (Sonnet)         │
   │     – system prompt forbids unsourced│
   │       claims, requires JSON output   │
   │  ⑤ CitationValidator                 │
   │     – re-verify every char span      │
   │     – reject hallucinated quotes     │
   │  ⑥ StalenessDetector tags warnings   │
   │                                      │
   │  → broadcast AnswerCompleted         │
   │  → channel.reply() formats + sends   │
   └──────────────────────────────────────┘
```

## What's here

**Backend** (`/backend`)
- `routes/api.php` — internal API + per-channel webhook routes; `routes/channels.php` — broadcast auth
- 5 enums, 7 models, 7 migrations (pgvector extension + ivfflat index on `chunks.embedding`)
- 5 controllers + base; 3 form requests; 4 API resources
- **ChannelAdapter pattern**: `SlackAdapter`, `WhatsAppAdapter` (full), `TeamsAdapter` (sketched). Each verifies signatures, normalises payloads, and formats replies channel-natively.
- **RAG core**: `DocumentIngester`, `HybridRetriever` (BM25 + dense + RRF), `Reranker`, `GroundedAnswerer`, `CitationValidator`, `StalenessDetector`, `AnswerCache`
- **AI layer**: `ModelRouter` with budget guardrail; same pattern as the other projects, retuned tasks
- **Telemetry**: `CoverageTracker` — which docs get cited, which queries return empty
- 2 jobs (`IngestDocumentJob`, `AnswerQuestionJob`)
- 2 broadcast events (`AnswerStreamed`, `AnswerCompleted`)
- 4 custom exception types
- 1 feature test sketching the citation-validation contract

**Frontend** (`/frontend`)
- Channel-aware chat surface (Slack-style by default)
- `SourcePill` component shows the validated text span on hover/tap
- `RagPipeline` visualisation streams stage timings live over Reverb
- Stale-doc warning banner when any cited source breaches threshold

## What's mocked

- AI driver is `mock` by default — returns canned answers with valid citations so the validator passes. Real Anthropic driver is sketched.
- Embedding model returns a deterministic hash-derived vector for tests; production uses `text-embedding-3-small`.
- Channel webhook signature verification is real for Slack (HMAC-SHA256), stubbed for the others.

## Running locally

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate

# Postgres + pgvector
psql -c 'CREATE EXTENSION IF NOT EXISTS vector;'
php artisan migrate

php artisan queue:work redis --queue=ingest,answer &
php artisan reverb:start &
php artisan serve

cd ../frontend
pnpm install && pnpm dev
```

## The opinionated bits

- **No fine-tuned models, no custom rerankers** — off-the-shelf embedding + cross-encoder + Claude is more than enough for the first 12 months. The shape of the system has to be right first; the components are swappable.
- **Citations validated, not just rendered** — the validator is *upstream* of the reply, not a UI decoration. If validation fails, the model gets one retry with the failure context; if it fails twice we either ship a "low-confidence" answer with no citations, or refuse to answer. Refusing is fine. Hallucinating isn't.
- **Per-tenant retrieval scope, always** — every query is scoped to `tenant_id`. There's no path through the code where a tenant could ever see another tenant's chunks. This is the kind of thing you build once at the start because retrofitting it is hell.
- **Channels are adapters, not concerns leaking through the codebase** — the `GroundedAnswerer` doesn't know it's answering on Slack. The answer shape is canonical; the channel adapter handles all platform-specific rendering. Adding a fourth channel is one new adapter, not a sweep through the system.

— Sam (sameer.mavle@gmail.com · github.com/SamSon1402)
