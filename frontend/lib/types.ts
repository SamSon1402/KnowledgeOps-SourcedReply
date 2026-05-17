// lib/types.ts
//
// Wire contract — mirrors the Laravel API resources.

export type AnswerStatus =
  | 'pending' | 'retrieved' | 'generated' | 'validated'
  | 'validation_failed' | 'delivered' | 'refused';

export type ConfidenceBand = 'high' | 'medium' | 'low';

export interface CitationDocument {
  id: string;
  title: string;
  url: string | null;
  updated_at: string | null;
  is_stale: boolean;
}

export interface Citation {
  marker: number;
  chunk_id: string;
  document: CitationDocument;
  span: { start: number; end: number };
  quote: string;
  validated: boolean;
}

export interface Answer {
  id: string;
  status: AnswerStatus;
  text: string | null;
  refused: boolean;
  refusal_reason: string | null;
  confidence: {
    band: ConfidenceBand;
    label: string;
    score: number;
  };
  has_stale_sources: boolean;
  citations?: Citation[];
  pipeline: {
    embed_ms: number;
    retrieve_ms: number;
    rerank_ms: number;
    generate_ms: number;
    validate_ms: number;
    total_ms: number;
  };
  cost: {
    usd: number;
    model_usage: Record<string, number>;
  };
  created_at: string | null;
}

export interface AnswerStreamedEvent {
  answer_id: string;
  stage: 'embed' | 'retrieve' | 'rerank' | 'generate' | 'validate';
  duration_ms: number;
}

export interface AnswerCompletedEvent {
  answer: Answer;
}
