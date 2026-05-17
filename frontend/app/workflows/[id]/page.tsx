// app/workflows/[id]/page.tsx
//
// Server Component. Fetches the workflow on the server for fast first
// paint, then hands the data + auth token to a Client Component that
// subscribes to WebSocket updates for streaming step events.
//
// Auth token comes from the session — sketched as a stub here; in
// production it's read from a httpOnly cookie via a `getServerSession`
// or NextAuth equivalent.

import { notFound } from 'next/navigation';
import { api, ApiError } from '@/lib/api';
import { WorkflowView } from '@/components/WorkflowView';
import { getServerToken } from '@/lib/auth-stub';

interface PageProps {
  params: Promise<{ id: string }>;
}

export default async function WorkflowPage({ params }: PageProps) {
  const { id } = await params;
  const token = await getServerToken();

  try {
    const workflow = await api.workflows.get(id, token);
    return (
      <main className="mx-auto max-w-7xl px-6 py-8">
        <WorkflowView initialWorkflow={workflow} authToken={token} />
      </main>
    );
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    throw e;
  }
}
