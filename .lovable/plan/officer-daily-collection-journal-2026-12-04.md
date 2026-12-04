# Officer Daily Collection Journal

## Outcome
Give branch officers a date- and branch-scoped journal for savings, loan repayments, adjustments, and monitoring cash. Branch managers review submitted entries, and only verified returns feed that branch’s Daily Register.

## Work
1. Add typed journal entries, statuses, validation, audit history, role/branch guards, and matching mock/live API operations.
2. Add Laravel persistence and authenticated endpoints for listing, creating, submitting, verifying, and rejecting entries. Enforce branch ownership and maker-checker review in locked transactions.
3. Build a journal page with date/type/status filters, entry form, review queue, and timestamped decisions. Restrict entry creation to branch CREDIT_OFFICERs and review to same-branch Branch Managers or authorized administrators.
4. Connect verified daily savings/repayments and monitoring cash to the existing Daily Register’s collections and monitoring totals. Pending or rejected entries never affect it. Keep adjustment entries separately identified; default them to excluded from cash totals until the requested accounting treatment is confirmed.
5. Add frontend workflow tests and Laravel feature coverage for branch isolation, verification, maker-checker, audit trail, and register aggregation; run the relevant tests and production build.

## Technical details
- Laravel remains the source of truth in live mode; the mock implementation follows the same statuses, authorization checks, aggregation rules, and audit event behavior.
- Use immutable entry decisions and audit records; do not let an officer verify their own submission.
- Store money in fixed-precision decimal fields and aggregate by the entry’s branch and collection date.
- Register totals are derived from verified journal records, not browser-supplied totals.
