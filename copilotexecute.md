# Role & Objective
Act as an Enterprise Software Architect and Senior Full-Stack Developer working in the `Gih` repository. Create a comprehensive, phased implementation plan—and execute it step-by-step—to build the **Officer Daily Collection Journal** without breaking any existing functionality.

Before modifying any files, inspect the existing `Gih` codebase to align with established patterns, folder structures, naming conventions, authentication/authorization middleware, state management, database schemas, and Daily Register logic.

---

# Core Outcome
Deliver a date- and branch-scoped **Officer Daily Collection Journal** for logging savings, loan repayments, adjustments, and monitoring cash. 
- Branch officers (`CREDIT_OFFICER`) create and submit entries for their assigned branch.
- Same-branch Branch Managers (or authorized administrators) review, verify, or reject submitted entries under strict maker-checker controls.
- **Only verified returns** aggregate into that branch's existing **Daily Register**.

---

# Architectural & Technical Constraints (Non-Negotiable)
1. **Source of Truth & Parity:** Laravel is the single source of truth in live mode. Any mock/offline API layer must maintain strict parity with Laravel’s statuses, role/branch guards, aggregation rules, and audit event structures.
2. **Financial Precision:** Store all monetary values using fixed-precision decimal fields (e.g., `DECIMAL(15,2)` in DB, string/decimal-safe handling in TypeScript/PHP—never floating-point arithmetic).
3. **Maker-Checker & Immutability:** 
   - Strictly forbid self-verification (an officer cannot verify or reject their own submission).
   - Once an entry reaches a terminal decision (`VERIFIED` or `REJECTED`), the decision and financial payload are immutable.
   - All state transitions (`CREATED`, `SUBMITTED`, `VERIFIED`, `REJECTED`) must write append-only, immutable audit history records with actor ID, role, timestamp, and optional decision notes/reason.
4. **Server-Side Aggregation:** Daily Register totals must be derived strictly on the backend from `VERIFIED` journal records grouped by `branch_id` and `collection_date`. Never trust browser-supplied totals.
5. **Adjustment Handling:** Keep `ADJUSTMENT` entries clearly distinguished in data models and UI. Default them to **excluded** from Daily Register cash totals until formal accounting treatment is confirmed.

---

# Detailed Implementation Scope

## Phase 1: Codebase Discovery & Architecture Plan
- Inspect existing Laravel models, migrations, policies/gates, controllers, routes, and the Daily Register service/calculation logic.
- Inspect frontend types, API clients (live vs. mock adapters), routing, navigation, and role-based UI guards.
- Output a brief technical blueprint mapping new files and touchpoints to existing `Gih` conventions before writing code.

## Phase 2: Backend Persistence, Authorization & Endpoints (Laravel)
- **Database Schema:**
  - Create migrations for `collection_journal_entries` (e.g., `id`, `branch_id`, `officer_id`, `collection_date`, `entry_type` [`SAVINGS`, `LOAN_REPAYMENT`, `ADJUSTMENT`, `MONITORING_CASH`], `amount`, `reference`, `notes`, `status` [`DRAFT`, `SUBMITTED`, `VERIFIED`, `REJECTED`], `reviewed_by`, `reviewed_at`, `rejection_reason`, timestamps).
  - Create migrations for `collection_journal_audits` (immutable event log: `id`, `journal_entry_id`, `actor_id`, `action`, `from_status`, `to_status`, `metadata`, `created_at`).
- **Business Logic & Concurrency:**
  - Wrap state transitions (`submit`, `verify`, `reject`) in database transactions with pessimistic row locking (`lockForUpdate()`) to prevent race conditions or double-verification.
  - Enforce branch isolation via Laravel Policies/FormRequests: users only access records belonging to their branch (unless granted global admin privileges).
  - Restrict creation/submission to `CREDIT_OFFICER`s for their own branch; restrict verification/rejection to same-branch Branch Managers or authorized admins, explicitly blocking `actor_id === entry.officer_id`.
- **Authenticated API Endpoints:**
  - `GET /api/collection-journal` (filterable by `date`, `type`, `status`, scoped by branch)
  - `POST /api/collection-journal` (create draft/entry)
  - `POST /api/collection-journal/{entry}/submit`
  - `POST /api/collection-journal/{entry}/verify`
  - `POST /api/collection-journal/{entry}/reject` (require rejection reason)
  - Include full audit trail history in entry detail responses.

## Phase 3: Daily Register Integration
- Locate the existing Daily Register calculation/aggregation logic.
- Wire `VERIFIED` journal entries (`SAVINGS`, `LOAN_REPAYMENT`, `MONITORING_CASH`) by `branch_id` and `collection_date` into the Daily Register’s collections and monitoring totals.
- Ensure `DRAFT`, `SUBMITTED`, and `REJECTED` entries have zero impact on register totals.
- Expose `ADJUSTMENT` entries in a separate summary/line item without adding them to cash totals.

## Phase 4: Frontend Types, API Adapters & Journal UI
- **Types & Validation:** Define strict TypeScript interfaces/enums and client-side schema validation matching backend rules.
- **Mock & Live API Parity:** Implement matching service methods in both the live API client and the mock adapter (including simulated role/branch checks, status transitions, audit trails, and register aggregation).
- **Journal Page & UX:**
  - Build the Collection Journal view integrated into existing navigation and layout patterns.
  - Add filters for **Date**, **Entry Type**, and **Status**.
  - Build the **Entry Creation/Submission Form** (visible/enabled only for `CREDIT_OFFICER`s).
  - Build the **Manager Review Queue** with one-click Verify / Reject (with reason modal) actions (visible/enabled only for eligible reviewers, never for the entry creator).
  - Display **Timestamped Audit History** and decision badges per entry.
  - Display a clear breakdown of verified totals vs. pending/rejected amounts and excluded adjustments.

## Phase 5: Verification, Automated Tests & Build
- **Laravel Feature Tests:**
  - Branch isolation (cross-branch read/write/review denied).
  - Role enforcement (non-officers cannot create; officers cannot verify).
  - Maker-checker enforcement (author cannot verify/reject own entry).
  - Concurrency/immutability (verified/rejected entries cannot be altered or re-processed).
  - Audit trail integrity on every transition.
  - Daily Register accuracy (only verified savings/repayments/monitoring cash aggregate; pending, rejected, and adjustments excluded from cash totals).
- **Frontend Tests:**
  - Component/workflow tests covering form validation, role-based UI visibility, review queue actions, and mock/live aggregation parity.
- **Final Check:** Run the full Laravel test suite, frontend test suite, linter/type-checker, and production build to confirm zero regressions.