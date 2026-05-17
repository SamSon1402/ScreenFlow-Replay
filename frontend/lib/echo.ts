// lib/echo.ts
//
// Laravel Echo over Reverb. Used inside client components to subscribe
// to workflow channels and receive streamed step events.
//
// Note: this lives on the client only — Reverb auth requires a session
// cookie that's only available in the browser. We lazy-init the Echo
// instance to keep it out of the server bundle.

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

declare global {
  // eslint-disable-next-line no-var
  var __echo: Echo<'reverb'> | undefined;
}

export function getEcho(token: string): Echo<'reverb'> {
  if (typeof window === 'undefined') {
    throw new Error('getEcho() must only be called on the client.');
  }
  if (globalThis.__echo) return globalThis.__echo;

  // Pusher-js is the wire protocol; Reverb is wire-compatible.
  (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;

  globalThis.__echo = new Echo({
    broadcaster: 'reverb',
    key: process.env.NEXT_PUBLIC_REVERB_APP_KEY ?? '',
    wsHost: process.env.NEXT_PUBLIC_REVERB_HOST ?? 'localhost',
    wsPort: Number(process.env.NEXT_PUBLIC_REVERB_PORT ?? 8080),
    forceTLS: (process.env.NEXT_PUBLIC_REVERB_SCHEME ?? 'http') === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: '/api/broadcasting/auth',
    auth: {
      headers: { Authorization: `Bearer ${token}` },
    },
  });

  return globalThis.__echo;
}

/**
 * React-flavoured helper. Subscribe to a workflow's private channel
 * and call back on each event. Returns a cleanup fn — wire it into a
 * useEffect return.
 */
export function subscribeToWorkflow(
  token: string,
  workflowId: string,
  handlers: {
    onStepParsed?:    (payload: unknown) => void;
    onWorkflowReady?: (payload: unknown) => void;
  },
): () => void {
  const echo = getEcho(token);
  const channel = echo.private(`workflow.${workflowId}`);

  if (handlers.onStepParsed)    channel.listen('.step.parsed', handlers.onStepParsed);
  if (handlers.onWorkflowReady) channel.listen('.workflow.ready', handlers.onWorkflowReady);

  return () => {
    echo.leave(`workflow.${workflowId}`);
  };
}
