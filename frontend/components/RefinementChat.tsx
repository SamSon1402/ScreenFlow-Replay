// components/RefinementChat.tsx
'use client';

import { useState, type FormEvent } from 'react';
import { api, ApiError } from '@/lib/api';

interface Props {
  workflowId: string;
  authToken: string;
  onApplied: (response: string) => void;
}

interface ChatMessage {
  role: 'user' | 'bot';
  text: string;
  // Show a small "rejected" tag when status comes back non-applied.
  rejected?: boolean;
}

export function RefinementChat({ workflowId, authToken, onApplied }: Props) {
  const [history, setHistory] = useState<ChatMessage[]>([
    { role: 'bot', text: '👋 Refine the workflow here. Try: "skip step 3" or "if popup appears, dismiss it".' },
  ]);
  const [input, setInput] = useState('');
  const [pending, setPending] = useState(false);

  async function handleSubmit(e: FormEvent): Promise<void> {
    e.preventDefault();
    const text = input.trim();
    if (!text || pending) return;

    setHistory((h) => [...h, { role: 'user', text }]);
    setInput('');
    setPending(true);

    try {
      const result = await api.refinements.create(workflowId, text, authToken);
      setHistory((h) => [...h, {
        role: 'bot',
        text: result.response,
        rejected: result.status === 'rejected',
      }]);
      if (result.status === 'applied') onApplied(result.response);
    } catch (err) {
      const message = err instanceof ApiError
        ? `That didn't go through (${err.status}). Try rephrasing?`
        : 'Network error — try again.';
      setHistory((h) => [...h, { role: 'bot', text: message, rejected: true }]);
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="rounded-xl border border-slate-800 bg-slate-900/60 p-4">
      <h2 className="mb-3 text-sm font-bold">💬 Refine in plain English</h2>

      <div className="mb-3 max-h-72 space-y-2 overflow-y-auto pr-1">
        {history.map((msg, i) => (
          <Message key={i} {...msg} />
        ))}
        {pending && (
          <div className="rounded border-l-2 border-cyan-500 bg-slate-950/60 p-2 text-xs italic text-slate-500">
            thinking…
          </div>
        )}
      </div>

      <form onSubmit={handleSubmit} className="flex gap-2">
        <input
          type="text"
          value={input}
          onChange={(e) => setInput(e.target.value)}
          placeholder="Tell Rivulo what to change…"
          disabled={pending}
          className="flex-1 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 outline-none focus:border-cyan-500 disabled:opacity-50"
        />
        <button
          type="submit"
          disabled={pending || input.trim() === ''}
          className="rounded-lg bg-gradient-to-br from-cyan-500 via-indigo-500 to-fuchsia-500 px-4 py-2 text-sm font-bold text-white disabled:opacity-40"
        >
          Send
        </button>
      </form>
    </div>
  );
}

function Message({ role, text, rejected }: ChatMessage) {
  if (role === 'user') {
    return (
      <div className="rounded border-l-2 border-cyan-500 bg-cyan-500/10 px-2.5 py-2 text-sm text-slate-100">
        {text}
      </div>
    );
  }
  return (
    <div className={
      'rounded border-l-2 px-2.5 py-2 text-sm ' +
      (rejected
        ? 'border-amber-500 bg-slate-950/60 text-amber-200'
        : 'border-fuchsia-500 bg-slate-950/60 text-slate-300')
    }>
      {text}
    </div>
  );
}
