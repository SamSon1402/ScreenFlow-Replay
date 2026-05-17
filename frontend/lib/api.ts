// lib/api.ts
//
// Thin typed wrapper over fetch. Centralises:
//   • base URL handling
//   • auth header (Sanctum bearer)
//   • error normalisation (throws ApiError with status + json body)
//   • Next.js cache hints (revalidate, tags)
//
// All API responses are typed via lib/types.ts. We deliberately don't
// use a heavy client like axios — fetch is enough and ships with Next.

import type { Workflow, Refinement } from './types';

const BASE = '/api/v1';

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    public readonly body: unknown,
    message: string,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

interface FetchOptions extends Omit<RequestInit, 'body'> {
  body?: unknown;
  token?: string;
  // Next.js cache hint — passed through to fetch in RSC.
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
    init.next = { ...(revalidate !== undefined ? { revalidate } : {}), ...(tags ? { tags } : {}) };
  }

  const res = await fetch(`${BASE}${path}`, init);

  if (!res.ok) {
    const errBody = await res.json().catch(() => null);
    throw new ApiError(res.status, errBody, `${rest.method ?? 'GET'} ${path} → ${res.status}`);
  }

  // 204 No Content
  if (res.status === 204) return undefined as T;

  return (await res.json()) as T;
}

export const api = {
  workflows: {
    async get(id: string, token: string): Promise<Workflow> {
      return request<Workflow>(`/workflows/${id}`, {
        token,
        // Workflows update via WS for fresh writes; HTTP fetch is for
        // the initial paint. 30s revalidate keeps it cheap.
        revalidate: 30,
        tags: [`workflow:${id}`],
      });
    },

    async export(id: string, token: string): Promise<unknown> {
      return request(`/workflows/${id}/export`, { token });
    },
  },

  refinements: {
    async create(workflowId: string, instruction: string, token: string): Promise<Refinement> {
      return request<Refinement>(`/workflows/${workflowId}/refinements`, {
        method: 'POST',
        body: { instruction },
        token,
      });
    },
  },

  recordings: {
    /**
     * Multipart upload — bypasses the JSON helper because we need to
     * stream the file as form data, not stringify it.
     */
    async upload(file: File, name: string | null, token: string): Promise<{ id: string; status: string }> {
      const form = new FormData();
      form.append('recording', file);
      if (name) form.append('name', name);

      const res = await fetch(`${BASE}/recordings`, {
        method: 'POST',
        headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
        body: form,
      });

      if (!res.ok) {
        throw new ApiError(res.status, await res.json().catch(() => null), `POST /recordings → ${res.status}`);
      }
      return res.json() as Promise<{ id: string; status: string }>;
    },
  },
};
