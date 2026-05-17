# ScreenFlow-Replay

Convert a screen recording into a structured, replayable workflow — with confidence scores, ambiguity flags, and plain-language refinement.

Built to mirror **Rivulo's actual stack**: Laravel 11 (PHP 8.3) on the backend, Next.js 15 (App Router, TypeScript) on the frontend, and a multi-model AI orchestration layer that routes between cheap/fast and slow/strong models based on task complexity.

This is a focused slice — not a full product. It shows the API surface, the orchestration shape, and the patterns I'd use day-to-day. Anything I haven't written end-to-end is marked clearly in the code with `// TODO:` so nothing pretends to be more than it is.

---

## Architecture

```
                   ┌────────────────────────────────────────────────────┐
                   │  Next.js 15 (App Router, TS, React Server          │
                   │  Components, Laravel Echo over Reverb for WS)      │
                   └─────────────────────┬──────────────────────────────┘
                                         │ REST + WebSocket
                   ┌─────────────────────▼──────────────────────────────┐
                   │  Laravel 11 API (Sanctum auth, FormRequests,       │
                   │  Resources, Jobs, Events, Enums)                   │
                   │                                                    │
                   │  ┌──────────────────────────────────────────────┐  │
                   │  │  ParserPipeline  (orchestrator)              │  │
                   │  │    ↓ FrameExtractor   (ffmpeg)               │  │
                   │  │    ↓ VisionParser     (calls ModelRouter)    │  │
                   │  │    ↓ ConfidenceScorer (4-axis breakdown)     │  │
                   │  └──────────────────────────────────────────────┘  │
                   │                                                    │
                   │  ┌──────────────────────────────────────────────┐  │
                   │  │  ModelRouter   (picks tier by task)          │  │
                   │  │    • haiku-vision  → element detection       │  │
                   │  │    • sonnet-4.5    → action reasoning        │  │
                   │  │    • opus-4.7      → ambiguity resolution    │  │
                   │  │    • local-sLM     → drift classification    │  │
                   │  └──────────────────────────────────────────────┘  │
                   └─────────────────────┬──────────────────────────────┘
                                         │
                          ┌──────────────┴──────────────┐
                          ▼                             ▼
                  Postgres / pgvector              Redis (queues + cache)
```

## Why these choices

- **Laravel jobs over a separate Python service**: keeps the team small. ffmpeg shells out fine from PHP, and the AI calls are HTTP — no need for a sidecar yet.
- **Queue-driven parsing**: parses can take minutes for long recordings. Sync would block the API. Job dispatch → Reverb broadcast lets the UI stream steps as they're extracted.
- **Model routing, not hardcoded models**: every parse step has a different cost/quality tradeoff. Hardcoding sonnet for everything is wasteful; opus for everything is bankrupting. The router lets you tune per-task without touching call sites.
- **Confidence as a 4-axis breakdown** (element / action / value / safety): a single 0-100 number is useless for triage. The breakdown tells ops *why* a step needs review.

## What's here

**Backend** (`/backend`)
- `routes/api.php` — clean REST surface
- 3 controllers, 2 form requests, 2 API resources
- 4 models, 4 migrations, 3 enums
- `ParserPipeline` + `ModelRouter` + `VisionParser` + `RefinementApplier` + `FrameExtractor`
- `ParseRecordingJob` (queued) + `StepParsed` (broadcast event)
- Sanctum middleware on all routes
- One feature test sketching the contract

**Frontend** (`/frontend`)
- Typed API client + shared types
- Workflow view page (Server Component) that subscribes to `StepParsed`
- `StepList` + `RefinementChat` components

## What's mocked

- The vision model call returns a canned response — swap `MockVisionDriver` for `AnthropicVisionDriver` once the API key is wired.
- Auth is Sanctum-guarded but token issuance/registration isn't included.
- No Reverb config file — assumes `php artisan reverb:install` is run.

## Running locally

```bash
# Backend
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan queue:work &
php artisan reverb:start &
php artisan serve

# Frontend
cd frontend
pnpm install
pnpm dev
```

## Why I built it this way

Mike's hire post said *"make things work, not perfect architecture diagrams — lots of edge cases because real operations are messy."* So the design isn't trying to win an architecture beauty contest. It's biased toward the messy reality:

- Confidence has 4 axes because the failure modes are different.
- The router exists because cost discipline matters when you're parsing thousands of recordings.
- Steps stream over WebSocket because users won't wait 90 seconds for a "Parse complete" toast.
- Refinement is a separate concern from the initial parse — refinements compose on top of the workflow graph rather than triggering a re-parse.

— Sam (sameer.mavle@gmail.com · github.com/SamSon1402)
