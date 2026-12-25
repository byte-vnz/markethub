# Stall categories and direct billing implementation plan

**Goal** — Classify rental rates by stall and let authorized staff save an effective bill in one action while preserving recorded financial history.

**Architecture** — Extend the existing stall categories and use the Business Category rate table as the source of rates. Keep assignment, agreement, bill and payment identities. Store new direct bills in the existing ledger with an immutable billing basis and a separate suggestion from the final assessed amount.

**Stack** — PHP 7.4, Laravel 8.83, MySQL, Blade and locally compiled Tailwind 3.

## Discovery

| Area | Current implementation | Existing records to protect |
| --- | --- | --- |
| Classification | `stalls.stall_category_id` is optional. `stall_categories` has a unique name and timestamps. `businesses.business_category_id` classifies the tenant's trade. `business_category_rental_rates` can hold several rows per Business Category. | Stalls without a category, legacy physical category tags shared across trades, inactive parent categories, parents with no usable rate or several rates, and existing tenant business tags. |
| Occupancy | `AssignmentService` saves one agreement and immutable initial assessment per stall assignment. `RentalCalculationService` currently uses the tenant business category. Existing assessments support monthly policy terms or fixed-day terms. | Multi-stall tenants, assignments with no unified assessment, assessment revisions, original agreements and leases. |
| Overrides | `RentalOverrideService` manages approved assignment-specific overrides, currently for prospective full months. Billing and lease calculation refer to the linked initial assessment. | Approved, pending, expired and revoked records, and existing bills that used an override. |
| Billing | `BillingController` and `BillingService` generate drafts and separately post them. The bill row requires a due date and has a unique assignment/period key. Coverage dates currently support fixed-day bills. Reports also use the stored period key. | Drafts and posted bills, original amounts, items, adjustments, actors, dates and allocation links. |
| Payments | `PaymentService` records typed or legacy payments. `payment_details` stores assignment, particulars, dates and receipt lineage. Only explicit effective allocations affect a bill's balance. Independent advance and deposit payments carry no allocation. | Unlinked payments, repeated receipt references, posted collections, reversals and existing allocations. |
| Reports and contracts | `Ledger`, `Reports`, billing views, map and tenant views read saved bills and assessments. Formal and private v04 lease flows use recorded terms. The monthly scheduler generates drafts where configured. | Dashboard and receivables totals, posted history, original contract files, policy references and scheduler safeguards. |

The above describes the source schema and potential cohorts. Live production counts and mappings require an approved staging extract or operator evidence.

## Confirmed decisions

- Use the stall’s current parent rate for every new direct rental bill. A parent with several rate rows designates one shared row. Existing assessments and bills retain their recorded basis.
- Apply approved rental overrides only to covered days and itemize any periods using the base rent.
- Count inclusive calendar days within the assignment, including for fixed-day agreements. Legacy billing uses its recorded terms.
- Block exact rental-period duplicates and rental overlaps involving Advance Rental. Warn on partial overlaps between regular bills. Deposit dates are optional and advance and deposit collections remain independent.
- Use Period To as the due date when supplied, or the save date for a deposit without dates. Direct posting requires both `billing.generate` and `billing.post`, including for historical coverage.

## Implementation and verification

- [x] Add the optional parent FK, status, description and audit actors to `stall_categories`. Add both model relationships. Verify the migration on populated fictional legacy data and confirm the old tags survive.
- [x] Extend existing category management and add explicit, audited category mapping with a read-only default and stale-value checks.
- [x] Centralize stall-based rate calculation and use it in Stall Management, new assignments and direct rental billing. Preserve the legacy correction and frozen records.
- [x] Add immutable direct bill calculations and a unique submission identity through an additive migration. Post transactionally and protect coverage in direct and legacy billing paths.
- [x] Replace the default billing entry screen with one Save Billing action, server-validated previews, a manual final amount, reset and overlap feedback.
- [x] Rehearse backup restore and the forward change on a fictional MySQL copy. Verify the before/after financial data and repeat submissions. Capture the updated fictional browser screens and rebuild Help exports.
- [x] Document the rollout, verified backup and restore procedure, pre/post checks and recovery. Update the project handoff.
- [ ] Rehearse an authorized representative production copy and receive separate authorization for a live rollout.

Use staged, additive changes. Legacy records may carry null values for the new fields. Never insert illustrative categories, derive a mapping from an occupant's trade, or recompute saved rent. Use an approved export to rehearse on MySQL. MySQL DDL can commit independently, so check partial migration state and retry forward when appropriate. [MySQL implicit commits](https://dev.mysql.com/doc/refman/8.4/en/implicit-commit.html)
