# Initial lease assignment correction implementation plan

> **For agentic workers:** Use the Superpowers executing-plans and test-driven-development workflows for these tasks.

**Goal:** Let authorized staff review and correct a first assignment's business and rental basis before its first contract, without changing any historical assessment or obligation.

**Architecture:** Add immutable assessment revisions and encrypted correction records. Compare normalized business values, preview new approved-rate amounts, require a reason and a fresh fingerprint, then atomically switch the agreement's current assessment only if there are no dependent contracts, billing assessments, bills or overrides. Keep contract creation and generation based on the current frozen assessment.

**Tech stack:** Laravel 8.83, PHP 7.4 syntax, Blade/Tailwind, MySQL InnoDB; disposable SQLite tests.

**Spec:** User request, 26 November 2026; `docs/UNIFIED_IMPLEMENTATION_REPORT.md` and `docs/SECTION_OVERRIDE_IMPLEMENTATION_REPORT.md` preserve frozen financial history.

## Tasks

- [x] Add failing tests for first-contract mismatch, normalized blanks, missing snapshot, changed category, draft/issued contracts, obligations, authorization and stale confirmation.
- [x] Add a forward migration for assessment revision uniqueness and encrypted correction history. Do not run it against live data.
- [x] Implement normalized comparison, approved-rate preview, explicit confirmation, immutable revision and audited agreement rebind under locks.
- [x] Add a review page and contextual contract errors with a scoped action. Keep server authorization and CSRF authoritative.
- [x] Run focused and full disposable regression tests, PHP syntax checks, manual source/export checks, and document operational rollout and limits.
