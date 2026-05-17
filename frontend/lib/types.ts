// lib/types.ts
//
// Shape contract between the Laravel API and this Next.js client.
// Kept in one file because they're tight enough to grasp at a glance.
// If this grows past ~150 lines, split per-resource.

export type StepAction =
  | 'navigate'
  | 'click'
  | 'type'
  | 'select'
  | 'upload'
  | 'scroll'
  | 'wait'
  | 'submit'
  | 'assert';

export type ModelTier = 'haiku_vision' | 'sonnet' | 'opus' | 'local_slm';

export interface ConfidenceBreakdown {
  overall: number;
  element: number;
  action: number;
  value: number;
  safety: number;
}

export interface Step {
  id: string;
  ordinal: number;
  action: StepAction;
  icon: string;
  label: string;
  selector: string | null;
  value: Record<string, unknown> | null;
  frame_ms: number | null;
  confidence: ConfidenceBreakdown;
  needs_review: boolean;
  ambiguity_reason: string | null;
  resolved_by_tier: ModelTier | null;
}

export interface Workflow {
  id: string;
  name: string;
  target_url: string | null;
  recording_id: string;
  confidence: {
    overall: number;
    ambiguous_count: number;
  };
  step_count: number;
  replay_safe: boolean;
  parse: {
    cost_usd: number;
    duration_ms: number;
    model_usage: Record<string, number>;
  };
  steps?: Step[];
  created_at: string;
  updated_at: string;
}

export interface Refinement {
  id: string;
  status: 'pending' | 'applied' | 'rejected';
  response: string;
  affected: string[];
  workflow: {
    overall_confidence: number;
    replay_safe: boolean;
  };
}

// Broadcast event payloads — must match Event::broadcastWith() on the
// Laravel side.
export interface StepParsedEvent {
  step: Step;
  workflow_progress: {
    parsed_so_far: number;
  };
}

export interface WorkflowReadyEvent {
  workflow_id: string;
  step_count: number;
  overall_confidence: number;
  ambiguous_count: number;
  replay_safe: boolean;
  parse_cost_usd: number;
}
