// components/RagPipeline.tsx
'use client';

import clsx from 'clsx';

interface Props {
  stageDurations: Record<string, number>;   // populated as AnswerStreamed events arrive
}

const STAGES = [
  { key: 'embed',    label: '① Embed query' },
  { key: 'retrieve', label: '② Hybrid retrieve' },
  { key: 'rerank',   label: '③ Rerank' },
  { key: 'generate', label: '④ Generate w/ citations' },
  { key: 'validate', label: '⑤ Validate citations' },
] as const;

/**
 * Renders the RAG pipeline with stages lighting up as the backend
 * progresses. The stage currently in flight is the first one without a
 * recorded duration after the last completed one — that's how we
 * convey "in progress" without an explicit "started" event per stage.
 */
export function RagPipeline({ stageDurations }: Props) {
  const completedKeys = new Set(Object.keys(stageDurations));
  const activeIdx     = STAGES.findIndex((s) => !completedKeys.has(s.key));

  return (
    <div className="rounded-lg border border-zinc-800 bg-zinc-900/40 p-4">
      <p className="mb-3 text-xs font-semibold uppercase tracking-wider text-zinc-500">
        Thinking…
      </p>
      <ul className="space-y-1.5">
        {STAGES.map((stage, i) => {
          const done   = completedKeys.has(stage.key);
          const active = !done && i === activeIdx;
          const tone =
            done   ? 'border-l-emerald-500 text-emerald-200'
          : active ? 'border-l-violet-500 text-violet-200 animate-pulse'
                   : 'border-l-zinc-700 text-zinc-500';

          return (
            <li
              key={stage.key}
              className={clsx('flex justify-between rounded-r border-l-2 bg-zinc-950 px-3 py-1.5 text-xs', tone)}
            >
              <span>{stage.label}</span>
              <span className="font-mono">
                {done ? `${stageDurations[stage.key]}ms` : active ? '…' : '—'}
              </span>
            </li>
          );
        })}
      </ul>
    </div>
  );
}
