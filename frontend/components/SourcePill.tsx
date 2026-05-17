// components/SourcePill.tsx
'use client';

import { useState } from 'react';
import clsx from 'clsx';
import type { Citation } from '@/lib/types';

interface Props {
  citation: Citation;
}

/**
 * The inline [n] citation that gives this whole project its name. On
 * hover/tap, expands to show the exact quoted text that the validator
 * confirmed at server-side — there's no client-side trust here, we
 * only render quotes that have been verified.
 */
export function SourcePill({ citation }: Props) {
  const [open, setOpen] = useState(false);

  const isStale = citation.document.is_stale;
  const unverified = !citation.validated;

  return (
    <span className="relative inline-block">
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        onMouseEnter={() => setOpen(true)}
        onMouseLeave={() => setOpen(false)}
        className={clsx(
          'mx-0.5 inline-flex items-center rounded-full border px-1.5 py-0.5 font-mono text-[10px] font-semibold transition-colors',
          unverified
            ? 'border-rose-500/50 bg-rose-500/15 text-rose-300'
            : isStale
              ? 'border-amber-500/50 bg-amber-500/15 text-amber-300'
              : 'border-violet-500/50 bg-violet-500/15 text-violet-300 hover:bg-violet-500/30',
        )}
      >
        📎 [{citation.marker}]
      </button>

      {open && (
        <span className="absolute left-0 top-full z-50 mt-1 block w-80 rounded-lg border border-violet-500/50 bg-zinc-900 p-3 text-left shadow-2xl">
          <span className="block text-xs font-semibold text-violet-300">
            {citation.document.title}
          </span>
          <span className="mt-1.5 block rounded border-l-2 border-violet-500 bg-zinc-950 px-2 py-1.5 text-[11px] italic leading-snug text-slate-300">
            "{citation.quote}"
          </span>
          <span className="mt-2 flex justify-between text-[10px] text-zinc-500">
            <span>chars {citation.span.start}–{citation.span.end}</span>
            {citation.document.updated_at && (
              <span>{relative(citation.document.updated_at)}</span>
            )}
          </span>
        </span>
      )}
    </span>
  );
}

function relative(iso: string): string {
  const days = Math.floor((Date.now() - new Date(iso).getTime()) / 86400000);
  if (days < 1) return 'today';
  if (days < 30) return `${days}d ago`;
  if (days < 365) return `${Math.floor(days / 30)}mo ago`;
  return `${Math.floor(days / 365)}y ago`;
}
