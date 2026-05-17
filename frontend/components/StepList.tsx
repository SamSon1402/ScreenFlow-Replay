// components/StepList.tsx
'use client';

import clsx from 'clsx';
import type { Step } from '@/lib/types';

interface Props {
  steps: Step[];
}

export function StepList({ steps }: Props) {
  if (steps.length === 0) {
    return (
      <div className="rounded-xl border border-slate-800 bg-slate-900/50 p-10 text-center text-sm text-slate-500">
        Waiting for the first step to land…
      </div>
    );
  }

  return (
    <ol className="space-y-2">
      {steps.map((step) => (
        <StepRow key={step.id} step={step} />
      ))}
    </ol>
  );
}

function StepRow({ step }: { step: Step }) {
  const borderTone = step.needs_review
    ? 'border-l-amber-400'
    : 'border-l-cyan-400';

  return (
    <li className={clsx(
      'rounded-lg border border-slate-800 border-l-[3px] bg-slate-900/60 p-3',
      borderTone,
    )}>
      <div className="flex items-start gap-3">
        <div className={clsx(
          'flex h-7 w-7 shrink-0 items-center justify-center rounded-full font-mono text-xs font-bold text-white',
          step.needs_review ? 'bg-amber-500' : 'bg-cyan-500',
        )}>
          {step.ordinal}
        </div>

        <div className="min-w-0 flex-1">
          <div className="flex items-center gap-2 text-sm font-semibold">
            <span>{step.icon}</span>
            <span>{step.label}</span>
          </div>

          {step.selector && (
            <div className="mt-0.5 truncate font-mono text-xs text-slate-500">
              {step.selector}
            </div>
          )}

          <div className="mt-2 flex flex-wrap items-center gap-2">
            <ConfidenceChip label="overall" value={step.confidence.overall} primary />
            <ConfidenceChip label="elem" value={step.confidence.element} />
            <ConfidenceChip label="act"  value={step.confidence.action} />
            <ConfidenceChip label="val"  value={step.confidence.value} />
            <ConfidenceChip label="safe" value={step.confidence.safety} />

            <span className="rounded bg-slate-800 px-1.5 py-0.5 font-mono text-[10px] text-slate-400">
              {step.action}
            </span>
            {step.resolved_by_tier && (
              <span className="rounded bg-slate-800 px-1.5 py-0.5 font-mono text-[10px] text-slate-400">
                {step.resolved_by_tier}
              </span>
            )}
            {step.needs_review && (
              <span className="rounded border border-amber-500 px-1.5 py-0.5 font-mono text-[10px] text-amber-300">
                ⚠ review
              </span>
            )}
          </div>

          {step.needs_review && step.ambiguity_reason && (
            <p className="mt-2 text-xs italic text-amber-300/80">
              ↳ {step.ambiguity_reason}
            </p>
          )}
        </div>
      </div>
    </li>
  );
}

function ConfidenceChip({ label, value, primary = false }: { label: string; value: number; primary?: boolean }) {
  const tone = value >= 80 ? 'text-emerald-300'
             : value >= 60 ? 'text-amber-300'
             : 'text-rose-300';
  return (
    <span className={clsx(
      'rounded px-1.5 py-0.5 font-mono text-[10px]',
      primary ? 'bg-slate-800' : 'bg-transparent',
      tone,
    )}>
      {label} {value}%
    </span>
  );
}
