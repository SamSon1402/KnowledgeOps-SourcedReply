// components/ConversationView.tsx
'use client';

import { useEffect, useRef, useState, type FormEvent } from 'react';
import clsx from 'clsx';
import { api, ApiError } from '@/lib/api';
import { subscribeToConversation } from '@/lib/echo';
import type { Answer, AnswerCompletedEvent, AnswerStreamedEvent, ConfidenceBand } from '@/lib/types';
import { SourcePill } from './SourcePill';
import { RagPipeline } from './RagPipeline';

interface Props {
  conversationId: string;
  authToken: string;
}

interface Turn {
  questionText: string;
  answer: Answer | null;     // null while pending
  pendingStages: Record<string, number>;
}

export function ConversationView({ conversationId, authToken }: Props) {
  const [turns, setTurns]   = useState<Turn[]>([]);
  const [input, setInput]   = useState('');
  const [pending, setPending] = useState(false);
  const bottomRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const off = subscribeToConversation(authToken, conversationId, {
      onStreamed: (raw) => {
        const e = raw as AnswerStreamedEvent;
        setTurns((current) => current.map((t) =>
          t.answer?.id === e.answer_id || (t.answer === null && current.indexOf(t) === current.length - 1)
            ? { ...t, pendingStages: { ...t.pendingStages, [e.stage]: e.duration_ms } }
            : t
        ));
      },
      onCompleted: (raw) => {
        const e = raw as AnswerCompletedEvent;
        setTurns((current) => current.map((t, i) =>
          i === current.length - 1 && t.answer === null
            ? { ...t, answer: e.answer }
            : t,
        ));
        setPending(false);
      },
    });
    return off;
  }, [authToken, conversationId]);

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
  }, [turns]);

  async function handleSubmit(e: FormEvent): Promise<void> {
    e.preventDefault();
    const text = input.trim();
    if (!text || pending) return;

    setInput('');
    setPending(true);
    setTurns((t) => [...t, { questionText: text, answer: null, pendingStages: {} }]);

    try {
      await api.ask.submit(text, conversationId, authToken);
      // Real result arrives via WebSocket.
    } catch (err) {
      const msg = err instanceof ApiError ? `Server returned ${err.status}` : 'Network error';
      setTurns((t) => t.map((turn, i) =>
        i === t.length - 1 ? { ...turn, answer: errorAnswer(msg) } : turn,
      ));
      setPending(false);
    }
  }

  return (
    <div className="space-y-6">
      <header className="border-b border-zinc-800 pb-4">
        <h1 className="text-xl font-bold">
          <span className="bg-gradient-to-r from-violet-400 via-purple-400 to-pink-400 bg-clip-text text-transparent">
            KnowledgeOps
          </span>
          <span className="ml-2 text-zinc-400 font-normal">Ask anything — every answer comes with verified sources.</span>
        </h1>
      </header>

      <div className="space-y-6">
        {turns.length === 0 && (
          <div className="rounded-xl border border-zinc-800 bg-zinc-900/40 p-8 text-center text-sm text-zinc-500">
            Try: <span className="text-zinc-300">"When does our Acme contract renew?"</span>
          </div>
        )}
        {turns.map((turn, i) => (
          <TurnBlock key={i} turn={turn} />
        ))}
        <div ref={bottomRef} />
      </div>

      <form onSubmit={handleSubmit} className="sticky bottom-4 flex gap-2">
        <input
          type="text"
          value={input}
          onChange={(e) => setInput(e.target.value)}
          placeholder="Ask a question…"
          disabled={pending}
          className="flex-1 rounded-xl border border-zinc-700 bg-zinc-950 px-4 py-3 text-sm text-slate-100 outline-none focus:border-violet-500 disabled:opacity-50"
        />
        <button
          type="submit"
          disabled={pending || input.trim() === ''}
          className="rounded-xl bg-gradient-to-br from-violet-500 via-purple-500 to-pink-500 px-5 py-3 text-sm font-bold text-white disabled:opacity-40"
        >
          Ask
        </button>
      </form>
    </div>
  );
}

function TurnBlock({ turn }: { turn: Turn }) {
  return (
    <div className="space-y-3">
      <div className="rounded-lg border-l-2 border-violet-500 bg-violet-500/10 px-4 py-3 text-sm">
        {turn.questionText}
      </div>

      {turn.answer === null ? (
        <RagPipeline stageDurations={turn.pendingStages} />
      ) : (
        <AnswerBlock answer={turn.answer} />
      )}
    </div>
  );
}

function AnswerBlock({ answer }: { answer: Answer }) {
  if (answer.refused) {
    return (
      <div className="rounded-lg border-l-2 border-rose-500 bg-rose-950/40 px-4 py-3 text-sm text-rose-200">
        <p className="font-semibold">I couldn't answer that confidently.</p>
        {answer.refusal_reason && <p className="mt-1 text-rose-300/80 text-xs">{answer.refusal_reason}</p>}
      </div>
    );
  }

  return (
    <div className="rounded-lg border-l-2 border-fuchsia-500 bg-zinc-900/60 px-4 py-3">
      <div className="mb-2 flex items-center gap-2">
        <ConfidenceBadge band={answer.confidence.band} label={answer.confidence.label} />
        <span className="font-mono text-xs text-zinc-500">{answer.pipeline.total_ms}ms · ${answer.cost.usd.toFixed(4)}</span>
      </div>

      <p className="text-sm leading-relaxed text-slate-100">
        {renderAnswerWithPills(answer)}
      </p>

      {answer.has_stale_sources && (
        <div className="mt-3 rounded border-l-2 border-amber-500 bg-amber-950/30 px-3 py-2 text-xs text-amber-200">
          ⚠️ One or more cited sources are older than the freshness threshold — verify before relying on this.
        </div>
      )}

      {answer.citations && answer.citations.length > 0 && (
        <ul className="mt-3 space-y-1.5">
          {answer.citations.map((c) => (
            <li key={c.marker} className="text-xs text-zinc-400">
              <span className="font-mono text-violet-400">[{c.marker}]</span>{' '}
              {c.document.url ? (
                <a href={c.document.url} target="_blank" rel="noopener" className="text-violet-300 hover:underline">
                  {c.document.title}
                </a>
              ) : (
                <span className="text-slate-200">{c.document.title}</span>
              )}
              {c.document.is_stale && <span className="ml-2 text-amber-400">· stale</span>}
              {!c.validated && <span className="ml-2 text-rose-400">· unverified</span>}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

function renderAnswerWithPills(answer: Answer): React.ReactNode {
  // Replace [n] markers with SourcePill components.
  if (!answer.text) return null;
  const parts = answer.text.split(/(\[\d+\])/g);
  return parts.map((part, i) => {
    const m = part.match(/^\[(\d+)\]$/);
    if (!m) return <span key={i}>{part}</span>;
    const n = Number(m[1]);
    const cite = answer.citations?.find((c) => c.marker === n);
    if (!cite) return <span key={i} className="text-zinc-500">{part}</span>;
    return <SourcePill key={i} citation={cite} />;
  });
}

function ConfidenceBadge({ band, label }: { band: ConfidenceBand; label: string }) {
  const tone = {
    high:   'bg-emerald-500/20 text-emerald-300',
    medium: 'bg-amber-500/20 text-amber-300',
    low:    'bg-rose-500/20 text-rose-300',
  }[band];
  return <span className={clsx('rounded px-2 py-0.5 font-mono text-[10px] font-semibold uppercase', tone)}>{label}</span>;
}

function errorAnswer(message: string): Answer {
  return {
    id: 'err',
    status: 'refused',
    text: null,
    refused: true,
    refusal_reason: message,
    confidence: { band: 'low', label: 'Error', score: 0 },
    has_stale_sources: false,
    pipeline: { embed_ms: 0, retrieve_ms: 0, rerank_ms: 0, generate_ms: 0, validate_ms: 0, total_ms: 0 },
    cost: { usd: 0, model_usage: {} },
    created_at: null,
  };
}
