# Documentation coverage and verification matrix

Version 1.14, 2 December 2026. Captures use isolated fictional data. The Screenshot Index identifies individual captures and the source cross-check records permission, report and figure checks. See VERIFICATION.md for results.

| Implemented module or workflow | Manual chapter | Screenshot reference | Evidence and limits |
| --- | --- | --- | --- |
| Login, logout and session | 2, 11, 13 | 01-login, 26-mobile-menu | Isolated browser sign-in. Logout, disabled accounts and throttle are covered by source and regression checks. |
| Dashboard and occupancy totals | 2, 9, 12 | 02-dashboard | Browser rendering and ledger regression coverage. |
| Grouped sidebar and mobile navigation | 2 | 26-mobile-menu | Role-filtered drawer, keyboard focus return and navigation fallback when the drawer script is unavailable. |
| Keyboard scrolling in wide tables | 2, 10 | 22-report, 53-section-list | Named table regions maintain the tab order and allow access to columns extending past the visible area. |
| Markets, sections and physical stall categories | 4 | 34-markets, 35-sections, 36-categories | Configured training records and forms. CRUD and parent restrictions checked in source and tests. |
| Stall directory and registration | 5 | 03-directory, 05-stall-form | Directory and form. Source and tests cover location, area, history correction reason and occupancy guards. |
| Map, occupancy and assessed values | 5, 12 | 04-map, 43-training-map-details | Map and selected-stall details. The historical training image illustrates occupancy and ledger controls. Current location and frozen assessment use distinct values in source. |
| Map grid editor | 5 | 42-layout-editor | Browser editor. Layout checks cover positions, persistence and overlap. |
| Business categories and rates | 4, 7 | 46-business-categories, 47-category-history | Isolated rate approval and category history. Source covers seed drafts, stale approval protection, effective dates, retirement and archive gating. |
| Market rental policies | 4, 7 | 48-rental-policy | Isolated calendar policy approval. Existing monthly assessments retain their approved CUSA, day rule and advance/deposit terms. Concurrent occupancy retains its separate policy gate. |
| Legacy monthly rates | 4, 7, 8 | 37-rates | Legacy registry and preserved agreement path. |
| Tenant registration and rental preview | 6, 12 | 49, 50, 79 | Chrome previewed the tagged daily rent and saved an Active registration. Tests cover submission retries, helper ownership, permissions and atomic saves. |
| Tenant account status | 6 | 06, 51, 80–81 | Chrome covered deactivation and reactivation, safe keyboard focus and historical notices. Tests cover staff denial, administrator filters, audit, migration repeatability and existing financial obligations. |
| Tenant profile, search and nested businesses | 6 | 06-list, 51-profile-tabs, 52-business-tab, 74-generated-reference | New references use the Manila-date daily sequence and appear read-only on the registration form, in lists and profiles. Figure 74 is a fictional browser capture. Search, ownership and access rules were checked against source and disposable tests; native MySQL concurrency remains pending. |
| Helpers and ID privacy | 6, 7, 14 | 49-unified-registration, 51-profile-tabs | Training helper retained through registration. Source and tests cover the two-helper limit, assignment ownership and ID masking/encryption. |
| Assignment, renewal or ending | 7, 12 | 27–28, 39, 41 | Chrome saved two distinct stalls for the same business, verified tagged Inner and Outer rents and previewed a renewal. Tests cover missing and ambiguous rates, old assessment preservation and billed-term boundaries. |
| v04 lease generation and historical originals | 7, 12 | 13-ready, 76–77 | Generate an unissued DOCX, open its PDF, reuse the same version, and retry PDF conversion without another DOCX. Verify explicit stall selection, private access, recorded rent and preservation of historical originals. |
| Contract visual review, issuance and closure | 7, 12 | 13-ready, 40-void-history | Earlier training void preserved the original and occupancy. The confirmation names the chosen void or termination action. Source and tests cover review, issue, signed upload, activation and expiration controls. Official review and issuance remain pending. |
| Monthly billing drafts and posting | 8, 12 | 15-billing, 16-bill, 30-billing-run, 31-bill-posted | Earlier isolated browser exercise generated a draft and explicitly posted PHP 8,364.00 for the assessed November period, with PHP 8,064.00 base rent and PHP 300.00 CUSA. |
| Stall category inheritance and direct billing | 4, 5, 7, 8 | 05, 27, 36, 82, 86, 87, W04, W06 | Chrome verified parent and daily-rent display, independent stall previews, a saved manual amount, reset to computed, mobile submission and a deposit without dates. Automated coverage includes authorization, legacy overlap, historical amounts, override segments, billing dates and independent collections. |
| Independent rental payments and receipt lines | 8, 9 | 17-payment-form, 18-payment-draft, 19-payment-posted, 32-post-confirmation, 84-payment-history | Fictional receipt continuation, deposit separation, payment history, independent posting and ledger checks. |
| Historical payment dates and coverage | 8 | 85-historical-payment-warning, W06 | Exact historical dates saved and posted with the original stall assignment. Amber notices leave both save actions available. |
| Payment draft, posting and balance | 8, 9, 12 | 17-payment-form, 18-payment-draft, 19-payment-posted, 20-receivables, 32-post-confirmation, 33-balance-after-payment | Browser recorded, reviewed and posted a PHP 2,000.00 allocation. Assessed bill showed Partially paid and PHP 6,364.00 remaining. Payment was pending Treasury reconciliation. |
| Payment reversal, adjustments and Treasury reconciliation | 8 | 19-payment-posted | Browser controls plus source and test coverage for reasons, corrections and reconciliation. |
| Multi-stall assignment, selected-stall financial history, and tenant totals | 6–10 | 82, 83 | Fictional Chrome batch save and two independent rent previews. See VERIFICATION.md and the rollout runbook. |
| All 22 reports and export or print | 10 | 21-reports, 22-report | Catalog and training report preview. Supported filters and permissions for all types were checked against the report controller and query definitions. |
| Staff accounts, roles and system settings | 3, 4, 11 | 23-staff, 24-settings | Forms use fictional accounts. An invalid save returns safe values to the same form. The error summary links to applicable fields. Source and tests cover seeded grants, status, last-administrator protection and safe login. |
| Audit and historical originals | 11, 12 | 25-audit, 40-void-history | Browser audit actions and preserved historical document controls. |
| Help, search, downloads, FAQ and workflows | 2, 13 | 44-help-center, 45-help-search, 67–70 | Earlier browser Help and search. The v1.4 in-memory HTTP check verified authenticated access to three actual downloads and the four new images. |
| Complete 19-step lifecycle | 12 | L01–L19 | Chapter instructions with actors, prerequisites, criteria and limits. Captions identify legacy demonstration screens where applicable. |
| Market Sections and stall selector | 4, 5 | 53–55, 63 | Fictional creation, rename, display order, occupancy protection and inactive selection behavior verified in browser. |
| Rental override approval and return | 7, 12 | 56–59, 61–62 | Separate requester and approver, pending automatic rent, exception review and rejection, unissued contract generation and prospective return verified in browser. |
| Rental Override Report | 10 | 60 | December manual and January automatic applicability observed. Export filters are covered by isolated tests. |
| Fixed-day assignment, renewal and preview | 4, 6, 7, 12 | 67, 68 | The fictional browser fixture saved a default seven-day assignment without a market policy and previewed a custom nine-day assignment with PHP 90.00 record-only CUSA. Renewal boundaries are covered by disposable automated tests. |
| Fixed-day bill generation and posting | 8, 10, 12, 13 | 69, 70 | The browser created two distinct intervals within November. It posted 1–7 November at PHP 1,400.00 and left 8–14 November as a draft. The first bill shows PHP 70.00 record-only CUSA. |
| Optional assignment information | 6, 7, 12, 13 | 71–73 | Fictional browser verification saved a business with blank goods, permit and registration references. It then assigned and renewed the stall with distinct generated agreement references. The unified registration fixture also confirmed an assignment with optional fields blank. |
| Initial lease assignment correction | 7, 12, 13 | 75 | Disposable tests cover normalized comparison, approved-rate recalculation, explicit review, permission checks and preserved contract/bill history. The fictional browser capture shows the comparison and reason confirmation at four viewport widths. |
| Unavailable encrypted tenant information | 6, 7 | 78 | Disposable tests cover profile-only save, blocked ciphertext replacement, scoped historical-key recovery and the optional omission in an unissued DOCX. Fictional Chrome verified save and four viewport widths. |

Authorized orphan-business reassociation requires the target tenant identifier. Financial and legal processes require the reference values specified in their respective instructions.

## Report coverage

Chapter 10 records the 20 report definitions with permissions and supported filters. Business Category Report covers category revisions and associations. Rental Assessment Report covers frozen assessed terms. Lease Contract Registry covers dates, status, rental fields and document milestones under contract-view access.

## Source and release checks

The manual includes Chapters 1–14 and 50 permission rows across six roles. The rate and policy approval grant initially belongs to Super Administrator. The cross-check compares manual headings, permission rows, report titles and figure references with source and captured grants.

LGU review, legal issuance approval, DOCX visual fidelity and live MySQL locking acceptance remain pending. See VERIFICATION.md for the exact application and publication checks.

Initial lease correction: Chapter 7 and Figure 75 show the material-change review. Regression checks cover reference-only edits with no reassessment action and stale confirmation after a stall-area change. Concurrent MySQL locking remains an operator acceptance check.

## Frontend modernization (v1.3)

| Workflow | Chapters | Figures and evidence |
| --- | --- | --- |
| Narrow-screen navigation and wide tables | 2, 5, 10 | Figure 64 shows script-disabled navigation. Browser checks cover drawer focus, Escape, logout, and keyboard scrolling within Market Sections. |
| Validation recovery | 2, 6, 11 | Linked server errors and retry values are covered by disposable automated tests. Existing workflow captures remain in context. Passwords and protected identity numbers stay blank after errors. |
| Contract confirmations | 7 | Figure 66 shows the fictional Terminate prompt. The controlled browser check verified action names and cancellation. No contract issuance was performed. |

## End-user documentation scope v1.15

Former requirements Section 1.3 was removed; technical guidance is retained in the separate System Administrator Manual. Introduction numbering, generated contents and exports are refreshed. Existing screenshots and twelve workflow diagrams remain unchanged because no application UI or workflow changed. See VERIFICATION.md for publication and layout evidence.

### Record actions

Chapter 2 covers hover and keyboard labels, the three-dot **More actions** control, and horizontally scrolling narrow tables. Figure 88 shows a fictional assignment card with its action tooltip. Workflow 01 points operators to the shared action controls.
