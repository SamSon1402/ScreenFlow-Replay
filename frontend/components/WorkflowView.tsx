// components/WorkflowView.tsx
'use client';

import { useEffect, useState } from 'react';
import { subscribeToWorkflow } from '@/lib/echo';
import type { Workflow, Step, StepParsedEvent, WorkflowReadyEvent } from '@/lib/types';
import { StepList } from './StepList';
import { RefinementChat } from './RefinementChat';

interface Props {
  initialWorkflow: Workflow;
  authToken: string;
}

export function WorkflowView({ initialWorkflow, authToken }: Props) {
  const [workflow, setWorkflow] = useState<Workflow>(initialWorkflow);
  const [steps, setSteps] = useState<Step[]>(initialWorkflow.steps ?? []);

  // Subscribe to the workflow's private channel. Steps stream in as
  // the backend parses them; the workflow summary updates when parse
  // finishes.
  useEffect(() => {
    const off = subscribeToWorkflow(authToken, workflow.id, {
      onStepParsed: (raw) => {
        const evt = raw as StepParsedEvent;
        setSteps((current) => {
          // Idempotent — replace if we already have this ordinal,
          // otherwise append.
          const without = current.filter((s) => s.ordinal !== evt.step.ordinal);
          return [...without, evt.step].sort((a, b) => a.ordinal - b.ordinal);
        });
      },
      onWorkflowReady: (raw) => {
        const evt = raw as WorkflowReadyEvent;
        setWorkflow((w) => ({
          ...w,
          step_count: evt.step_count,
          confidence: { overall: evt.overall_confidence, ambiguous_count: evt.ambiguous_count },
          replay_safe: evt.replay_safe,
          parse: { ...w.parse, cost_usd: evt.parse_cost_usd },
        }));
      },
    });
    return off;
  }, [authToken, workflow.id]);

  const handleRefinementApplied = (response: string) => {
    // The refinement endpoint returns the new workflow summary; the
    // WebSocket would also re-broadcast the affected steps. Keeping
    // this side-effect light — full reconciliation is the WS payload's
    // job, not this handler's.
    console.info('Refinement applied:', response);
  };

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_400px]">
      <section>
        <header className="mb-6 flex items-center justify-between">
          <div>
            <h1 className="text-2xl font-bold">{workflow.name}</h1>
            {workflow.target_url && (
              <p className="mt-1 text-sm text-slate-400">
                Target: <span className="font-mono">{workflow.target_url}</span>
              </p>
            )}
          </div>
          <div className="flex gap-2">
            <ConfidenceBadge value={workflow.confidence.overall} />
            <ReplayBadge safe={workflow.replay_safe} />
          </div>
        </header>

        <StepList steps={steps} />
      </section>

      <aside>
        <RefinementChat
          workflowId={workflow.id}
          authToken={authToken}
          onApplied={handleRefinementApplied}
        />
      </aside>
    </div>
  );
}

function ConfidenceBadge({ value }: { value: number }) {
  const tone = value >= 80 ? 'bg-emerald-500/20 text-emerald-300' :
               value >= 60 ? 'bg-amber-500/20 text-amber-300' :
                             'bg-rose-500/20 text-rose-300';
  return (
    <span className={`rounded-md px-2 py-1 font-mono text-xs ${tone}`}>
      {value}% conf
    </span>
  );
}

function ReplayBadge({ safe }: { safe: boolean }) {
  return safe
    ? <span className="rounded-md bg-emerald-500/20 px-2 py-1 font-mono text-xs text-emerald-300">replay-safe</span>
    : <span className="rounded-md bg-amber-500/20 px-2 py-1 font-mono text-xs text-amber-300">needs review</span>;
}
