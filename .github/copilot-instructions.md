# Repository guide

## What this repository contains

- The runnable web application is a React 19 + TypeScript application using TanStack Start/Router/Query, Vite, Tailwind CSS, and Cloudflare-compatible SSR.
- `backend-reference/` is a separately runnable Laravel 12/Sanctum backend reference implementation. It is not installed or executed from the repository root.
- `src/lib/api/client.ts` can run the frontend against an in-memory mock or against the Laravel API. Mock mode is the default unless `VITE_API_MODE=live`.
- Lovable synchronizes changes to this repository. Keep changes compatible with the Lovable/TanStack Vite configuration rather than replacing the generated Vite setup.

## Setup and commands

### Frontend

The CI and lockfile use Bun; npm commands remain valid for local development.

```bash
bun install --frozen-lockfile
bun run dev
bun run build
bun run lint
bun run format
bunx tsc --noEmit
```

The CI typecheck uses `bunx tsgo --noEmit`. The tests use Vitest, but no test script is declared in `package.json`.

```bash
bunx vitest run
bunx vitest run src/lib/branch-review.test.ts
bunx vitest run src/lib/disbursement-workflow.test.ts
bunx vitest run src/lib/handover-workflow.test.ts
bunx vitest run src/lib/handover-notifications.test.ts
bunx vitest run src/lib/register-workflow.test.ts
```

To run one test by name:

```bash
bunx vitest run src/lib/branch-review.test.ts -t "blocks self approval"
```

There is no existing npm test script or Vitest config override; do not assume one.

Frontend environment variables:

- `VITE_API_MODE=live` selects the Laravel client.
- `VITE_API_BASE_URL` is the Laravel origin, for example `http://localhost:8000`.
- Without `VITE_API_MODE=live`, the application uses `src/lib/api/mock.ts`.
- MCP integration variables, if used, are read by `src/lib/mcp/` and server routes.

### Laravel reference backend

Commands must run from `backend-reference/`.

```bash
cd backend-reference
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
php artisan test
```

Run one PHPUnit test class or method:

```bash
cd backend-reference
php artisan test --filter=BranchDisbursementReviewTest
php artisan test --filter=test_approval_records_optional_remarks_actor_and_transition
vendor/bin/phpunit tests/Feature/BranchDisbursementReviewTest.php
```

The PHPUnit suite uses in-memory SQLite and is configured in `phpunit.xml`.

Backend formatting and security checks:

```bash
cd backend-reference
vendor/bin/pint
vendor/bin/phpunit --testsuite Feature --stop-on-failure
composer audit --no-dev --format=plain
```

For production administrators, use the explicit Laravel bootstrap command:

```bash
php artisan admin:bootstrap
```

Do not create production administrator credentials through seeders or HTTP endpoints.

## Architecture

### Frontend

- File-based routes live in `src/routes/`; TanStack route metadata and layouts are generated into `src/routeTree.gen.ts`, which should be treated as generated output.
- `src/routes/_authenticated.tsx` protects the authenticated layout and redirects to `/login`; `src/components/AppShell.tsx` provides the branch/user shell and role-filtered navigation.
- Domain screens are mainly assembled in `src/components/` and call the shared API façade in `src/lib/api/client.ts`.
- `src/lib/api/types.ts` defines cross-cutting frontend data shapes. Keep mock implementations and live-response mapping compatible with these types.
- `src/lib/api/mock.ts` is the default development backend. `src/lib/api/client.ts` selects mock or live behavior through `VITE_API_MODE`, normalizes live Laravel payloads, stores the Sanctum token and user in localStorage, and sends `Idempotency-Key` for mutating requests.
- Shared workflow rule modules are in `src/lib/`:
  - `disbursement-workflow.ts` controls the disbursement maker/checker transitions.
  - `handover-workflow.ts` controls handover sign-off, approval, disputes, and transfer blocking.
  - `register-workflow.ts` controls daily register counting and variance resolution.
  - `handover-notifications.ts` defines notification presentation/deduplication behavior.
- Unit tests beside these modules verify both pure rules and mock execution.
- Server-specific code should remain separate; TanStack Start server entry is configured through `src/server.ts`, `src/start.ts`, and `vite.config.ts`. Do not add packages/plugins already supplied by `@lovable.dev/vite-tanstack-config`, because this file explicitly prevents duplicate plugin registration.
- `src/routes/[.mcp]/` and `src/lib/mcp/` contain MCP/OAuth integration endpoints and Laravel MCP tools.

### Laravel reference backend

- API routes are in `backend-reference/routes/api.php`, under `/api/v1`, with Sanctum authentication for application resources.
- Controllers validate HTTP concerns and delegate domain operations to `app/Services/`.
- Authorization is distributed across `app/Policies/` and service-level rechecks. `app/Models/` defines domain records; `app/Enums/` defines role, stage, and lifecycle values.
- Locked domain workflows use Laravel transactions and `lockForUpdate()` so stage changes, assignment changes, and audit/history writes cannot be separated accidentally.
- Disbursement review details come from the authenticated disbursement show resource and include persisted `statusHistories`/timeline data. Drawer and UI behavior must not infer completed approvals from the current stage alone.
- Handover claims are frozen snapshots. Lifecycle transitions, branch assignment changes, authorization, notifications, and audit writes are transactionally coupled in the branch handover services.
- Handover notices use Laravel's user-scoped database notification channel. Scheduled reminder deduplication is keyed by handover, milestone, and recipient.

## Repository-specific conventions

- Preserve branch scoping: branch-owned records stay attached to their branch, and branch-manager actions must be constrained to the same branch. Frontend role filtering is presentation only; Laravel policy and service checks remain authoritative.
- Mirror disbursement maker-checker rules between `src/lib/disbursement-workflow.ts` and the Laravel disbursement policy/service. The shared frontend module is where review presentation and validation originate, but it must not be treated as authorization.
- Branch review rules include remarks/rejection limits and identity/stage checks:
  - approvals allow at most 1,000-character remarks;
  - rejections require a recognized category and 15–1,000-character justification;
  - a requester cannot approve or reject their own submission, including if the requester is a super admin.
- For handovers, an open handover blocks another claim; outgoing sign-off precedes incoming acceptance; only a non-party administrator can approve; and replacement posting requires a completed matching handover unless a super admin explicitly overrides it.
- Mutating API calls should carry an idempotency key. Laravel middleware and feature tests intentionally cover replay behavior.
- API resources may expose snake_case backend fields and frontend mappings in `src/lib/api/client.ts` adapt those fields to camelCase types. Update both representations when changing a contract.
- The backend is an implementation reference for integrating the frontend. Keep contract changes synchronized across `backend-reference/routes/api.php`, resources/controllers/services, `src/lib/api/client.ts`, and `src/lib/api/types.ts`.
- Security-sensitive changes should preserve branch-role scope, stage guards, transaction locking, audit/history writes, and the authorization policy grep rule in `.github/workflows/security-scan.yml`.
