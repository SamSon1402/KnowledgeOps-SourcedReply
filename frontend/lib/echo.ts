// lib/echo.ts
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

declare global {
  // eslint-disable-next-line no-var
  var __echo: Echo<'reverb'> | undefined;
}

export function getEcho(token: string): Echo<'reverb'> {
  if (typeof window === 'undefined') throw new Error('getEcho() is client-only');
  if (globalThis.__echo) return globalThis.__echo;

  (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;

  globalThis.__echo = new Echo({
    broadcaster: 'reverb',
    key: process.env.NEXT_PUBLIC_REVERB_APP_KEY ?? '',
    wsHost: process.env.NEXT_PUBLIC_REVERB_HOST ?? 'localhost',
    wsPort: Number(process.env.NEXT_PUBLIC_REVERB_PORT ?? 8080),
    forceTLS: (process.env.NEXT_PUBLIC_REVERB_SCHEME ?? 'http') === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: '/api/broadcasting/auth',
    auth: { headers: { Authorization: `Bearer ${token}` } },
  });
  return globalThis.__echo;
}

interface Handlers {
  onStreamed?:  (p: unknown) => void;
  onCompleted?: (p: unknown) => void;
}

export function subscribeToConversation(token: string, conversationId: string, handlers: Handlers): () => void {
  const echo = getEcho(token);
  const ch = echo.private(`conversation.${conversationId}`);

  if (handlers.onStreamed)  ch.listen('.answer.streamed',  handlers.onStreamed);
  if (handlers.onCompleted) ch.listen('.answer.completed', handlers.onCompleted);

  return () => echo.leave(`conversation.${conversationId}`);
}
