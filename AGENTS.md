# Project Architecture Rules

- Create production administrator credentials only through an explicit Laravel Artisan bootstrap command, not routine database seeding or an HTTP endpoint, so generated credentials are disclosed only during an authorized server-side setup.
- Keep branch review rules in the shared frontend workflow module and enforce equivalent rules inside locked Laravel transactions; presentation controls are not authorization.
- Load review details through the authenticated disbursement show endpoint and map persisted lifecycle histories into the drawer; never infer completed approvals from stage alone.
- Keep manager handover authorization, lifecycle transitions, assignment changes, and audit writes enforced together in Laravel transactions; branch-owned records remain attached to their branch.
- Persist handover notices through Laravel's user-scoped database notification channel and deduplicate scheduled reminders by handover, milestone, and recipient so retries cannot resend them.
- Keep collection journal entries and verification state Laravel-owned; derive register collections and monitoring totals from verified entries scoped to their branch and date, with behavior-equivalent mock rules.