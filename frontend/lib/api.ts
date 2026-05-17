// lib/api.ts
import type { Answer } from './types';

const BASE = '/api/v1';

export class ApiError extends Error {
  constructor(public readonly status: number, public readonly body: unknown, message: string) {
    super(message);
    this.name = 'ApiError';
  }
}

interface FetchOptions extends Omit<RequestInit, 'body'> {
  body?: unknown;
  token?: string;
  revalidate?: number | false;
  tags?: string[];
}

async function request<T>(path: string, opts: FetchOptions = {}): Promise<T> {
  const { body, token, revalidate, tags, headers, ...rest } = opts;
  const init: RequestInit & { next?: { revalidate?: number | false; tags?: string[] } } = {
    ...rest,
    headers: {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(headers ?? {}),
    },
    ...(body !== undefined ? { body: JSON.stringify(body) } : {}),
  };
  if (revalidate !== undefined || tags !== undefined) {
    init.next = {
      ...(revalidate !== undefined ? { revalidate } : {}),
      ...(tags ? { tags } : {}),
    };
  }

  const res = await fetch(`${BASE}${path}`, init);
  if (!res.ok) {
    throw new ApiError(res.status, await res.json().catch(() => null), `${rest.method ?? 'GET'} ${path} → ${res.status}`);
  }
  if (res.status === 204) return undefined as T;
  return (await res.json()) as T;
}

export const api = {
  ask: {
    async submit(
      question: string,
      conversationId: string | null,
      token: string,
    ): Promise<{ data: { conversation_id: string; question_id: string; answer_id: string; status: string } }> {
      return request('/ask', {
        method: 'POST',
        body: { question, conversation_id: conversationId, channel: 'web' },
        token,
      });
    },
  },
  answers: {
    async get(id: string, token: string): Promise<{ data: Answer }> {
      return request<{ data: Answer }>(`/answers/${id}`, { token, revalidate: 5, tags: [`answer:${id}`] });
    },
  },
  telemetry: {
    async coverage(token: string): Promise<unknown> {
      return request('/telemetry/coverage', { token, revalidate: 60 });
    },
    async staleness(token: string): Promise<unknown> {
      return request('/telemetry/staleness', { token, revalidate: 60 });
    },
  },
};
