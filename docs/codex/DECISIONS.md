# Architecture decisions — 2026-11-17

## User Manual end-user focus v1.15 — 2026-12-02

Documentation-only revision: removed former Section 1.3 Requirements and access and all three associated paragraphs. Introduction terms and workflow guidance are now 1.3 and 1.4. Moved retained infrastructure, compatibility, converter and deployment guidance to `docs/SYSTEM_ADMINISTRATOR_MANUAL.md` and linked existing operational runbooks. Removed duplicated local-address/stack/setup details from operator-facing sources, preserving operational privacy, access, approvals, screenshots and workflows. No application, database, security control or business rule changed.

The existing builder regenerates contents, PDF page numbers and heading destinations from current source, and now rejects reintroduced requirements/local-stack content and nonsequential introduction numbers. Publish the v1.15 sources, exports and source archive together. Verification details and remaining limits are in `docs/user-manual/VERIFICATION.md`.

Approval labels distinguish user requirements from implementation choices. Technical defaults do not establish LGU financial policy.

| ID | Context / alternatives | Decision and rationale | Consequences / approval |
| --- | --- | --- | --- |
| ADR-001 | Empty workspace; initialize app or wait for missing reference. | Build Laravel inline per explicit START CODING; preserve supplied C:/Users/vnz/Desktop/proto/index.html byte-for-byte. | User-authorized implementation; no existing app overwritten; no Git history existed. |
| ADR-002 | Installed PHP 8.2.12 differs from requested 7.4.30; replace shared runtime or target compatibility. | Pin Composer platform 7.4.30, Laravel 8.83.29, verify syntax and leave shared runtime intact. | User stack requirement; actual 7.4 runtime test pending. |
| ADR-003 | No working MySQL credentials; create access or defer. | User explicitly chose to set up database/migrate later. Use forced disposable SQLite for automated tests and a separate guarded opt-in MySQL concurrency suite. | Explicit user direction; server version, migrations and locking unverified. |
| ADR-004 | Mandated legacy framework conflicts with Composer security blocking. | Disable blocking only in this project, preserve audit report and document supported-stack migration. | Required to install mandated version; known advisories remain; no internet-facing approval. |
| ADR-005 | Session auth with custom gates versus standard policies/permission package. | Laravel sessions, explicit Spatie roles/permissions and model policies; no unconditional Super Administrator bypass. | Implementation decision; all officers remain subject to financial invariants; permissions are LGU-wide. |
| ADR-006 | Floating amounts/stored balances versus exact authoritative ledger. | DECIMAL and BCMath strings; derive balance from posted bills + adjustments - unreversed posted allocations. | Implementation decision; append-only correction history, no independent editable balance. |
| ADR-007 | Serve project root versus public-only Alias. | Root HTTP deny plus provided local-only Apache public Alias. | Security requirement; configuration syntax checked, user activation pending. |
| ADR-008 | Unapproved proration/penalties/advance rules versus bounded billing. | Full-month rental snapshot, explicit due dates and posting; reject advances/partial-month guesses. Scheduled command produces drafts only. | Conservative implementation boundary; LGU approval still required before adding policy rules. |
| ADR-009 | Edit erroneous payment versus preserve traceability. | Void drafts or reverse posted payments with reasons; link a replacement to its source, prohibit unrelated receipt-history reuse, unique submission hashes. | Implementation decision; original transactions retained; Treasury confirmation separate from recording. |
| ADR-010 | External assets/client persistence versus local application assets. | Blade + Tailwind CLI + local Chart.js/SweetAlert2; server database is authoritative. Preserve prototype visual language. | User requirement; no runtime CDN or localStorage database. |
| ADR-011 | Unbounded exports versus controlled operational cost. | Paginated screens; exports reject results above 5,000 rows and require narrower filters; formula-safe spreadsheet cells. | Implementation decision; prevents silent truncation and bounds synchronous export cost. |

| ADR-012 | User requested an opt-in default local administrator without changing existing accounts. | Use DefaultUserSeeder/config/default_admin.php; reuse Super Administrator instead of adding a seventh Administrator role; email login only. Hash a validated supplied secret, block nonlocal environments, preserve matching accounts and warn on nonadministrator collisions. | Explicit user request; no username/forced-password-change schema additions, no production provisioning, no live MySQL seeding. |

| ADR-013 | Live Apache returned AH01630 on /market-stall because the scoped Alias was not included; once included, missing RewriteBase caused AH00124 redirects. | Back up httpd.conf, include the existing public-only Alias and set RewriteBase /market-stall/ in public/.htaccess; syntax check and restart the manual XAMPP process. | User-authorized server fix. Clean login URL and assets verified; authenticated live modules await an account. Rollback in operations/APACHE_403_FIX.md. |

Remaining policy and acceptance work: TASK_BACKLOG.md. Final evidence: ../implementation/VERIFICATION.md.

ADR-014 (2026-11-17): Use centralized PHP navigation configuration plus a small permission-filtering presenter and one shared Blade component. Existing inline SVG approach avoids another dependency. Native details/summary groups, guarded localStorage preferences, responsive icon rail/drawer and route-parameter matching meet the sidebar brief. No database navigation tables or missing modules. User-authorized implementation; server authorization stays in controllers/policies.

ADR-015 (2026-11-17): Extend tenants with nullable verified fields, preserve legacy name/reference and string account numbers; helpers use existing assignment slots. Reuse rental_agreements and audit_logs. Add separate lease_contracts/template versions/sequence counter with explicit permission grants. Use native ZIP/DOM targeted XML, exact BCMath calculator and local optional LibreOffice; preserve legal source and block issuance until policy and visual approval. No new dependency/import or monthly-to-weekly scheduler change. User-authorized implementation; production migration and visual acceptance pending.

ADR-016 (2026-11-18): Generate offline manualDOCX/PDF from common Markdown and preserved realisolated screenshots; retain editable workflow sources and explicit evidence. Serve fixed allowlisted exports/figures through authenticated HelpCenter using existing dashboard.view, escapedMarkdown and no newpackage/table/permission. Source cross-checks prevent undocumented role/report drift. Separate PDF rendering from unresolved Word pagination; officialLGUapproval not inferred.

ADR-017 (2026-11-18, requirements approved; technical design pending): New unified-management brief supersedes previous standalone business registration and manual rate selection for new assessments. Approved requirements: (1) merge tenant/business interfaces; (2) preserve normalized relationships; (3) manage businesses under tenants; (4) business categories stay in Settings; (5) retain all21 categories; (6) separate IT equipment category uses34.84/40.00, same as Cellphone; (7) stall location belongs to Stall Management; (8) Inner uses minimum; (9) Outer uses maximum; (10) daily rent=category rate×stall area; (11) no manual rate selection for new assessments; (12) historical contracts/posted payments unchanged; (13) original DOCX remains authoritative. Proposed architecture and non-destructive reconciliation are documented in the new design/migration assessment. User approval of that written design is still required before implementation; no category schedule or financial policy is officially approved by this ADR.

ADR-018 (2026-11-19): User approved ADR-017's written technical design and implementation. All thirteen decisions in ADR-017 are now implemented; standalone business UI and manual rates for new assessments are superseded. Keep legacy monthly agreements/files/posted history unchanged. Category/policy seeds have no official effect until dates, authority references and fingerprint-bound approval are supplied. Freeze initial basis; derive later calendar days from the frozen rule, not current masters. Current verified tenant identity/helpers freeze at first generation without rewriting assessment identity. Upgrade roles transactionally and add only genuinely new permissions to existing roles. Preserve submission keys on rollback; retain additive populated schema and use corrective forward migrations. Source implementation is complete; live deployment, actual PHP7.4 runtime/MySQL contention and Word/legal acceptance are pending.

ADR-019 (2026-11-19, proposed technical design): new user brief permits assignment-scoped approved manual rental overrides while retaining automatic Inner=min/Outer=max references, and enhances the existing physical Sections master. This supersedes the prior no-manual-override requirement only through the forthcoming approved workflow; current source remains automatic-only. Reuse existing section table/FK/routes, protect historical financial/contract snapshots, and obtain written design approval before implementation. Design and proposed effective-date/approval/policy guards: docs/superpowers/specs/2026-11-19-sections-rental-overrides-design.md. No feature migration or live backfill executed.

## Market Sections and rental overrides — current handoff, 2026-11-19

Reuse Market Sections and its existing FK. Business categories classify trade, and Inner/Outer selects the approved minimum/maximum. Section colors, order and current labels do not change the map coordinates or historic assessment labels. Manual rental can be approved only for one assignment and applicable full months. A pending request does not change billing. A separate reviewer accepts the displayed terms and policy fingerprint. A later expiry or return uses the original frozen automatic calculation. Overrides do not carry forward when an assignment ends. Historical financial and contract records retain their snapshots. The earlier prohibition on manual rental overrides is superseded within this workflow.

Use a source snapshot instead of a Git branch in this workspace. Keep the milestone review diffs and earlier independent review evidence. Final independent review led to clearer initial rent labels, an authorized Rental Information link and explicit handling of a literal 0 in detail records. The operator will rehearse the additive rollout in a disposable MySQL copy before applying it live.


ADR-020 (2026-11-20): User authorized official Modern Web Guidance project integration, privacy controls, non-destructive audit, standards and phased planning; substantial UI modernization remains a separate explicit approval gate. Use one project `.agents/skills/modern-web-guidance` copy from official source commit `64a6d708f5a43f2cd3fde5d4d7db3905ba1bdf65`, lock its provenance, and retain existing shared host skills. Use the inspected upstream installer with Codex/project-only flags; no global install, Chrome Extensions pack or production dependency.

Run CLI1.0.1 through `scripts/modern-web-guidance.ps1`, which sets official `DISABLE_TELEMETRY=1`, installer `DO_NOT_TRACK=1`, disables optional local query logs and npm lifecycle scripts, and restores the caller environment. Prefer process/project scope over editing `.env` or shell profiles. Public package installation/update still needs network access; use generic queries only. `.mwgrc` fixes preferred browser target to widely; it does not control telemetry. Host discovery and guarded local search/retrieve/scan are verified, not inferred.

Adopt existing components and server authority over generic guide recommendations. Keep Chart.js/SweetAlert2 and the legacy stack; no automatic native-widget rewrite, framework upgrade, database changes or experimental APIs. Audit finding priorities are source-based and separate from unperformed runtime conformance/measurement. Existing manual exports remain unchanged because no product UI/workflow/permission changed. A future approved UI stage must update the affected manuals and execute browser/accessibility/print/Help checks. Registry, audit, roadmap and integration report are the reviewable artifacts.


## Project-wide frontend modernization design checkpoint — 2026-11-20

Proposed design, pending user approval. Keep the current Blade, Tailwind and vanilla JS architecture. Sequence shared repairs first, verified module issues next, then measured performance. Use existing sidebar, SweetAlert2 and semantic table patterns. Keep exact money, permissions, private contracts, stall positions, data schema and existing dependencies. Use `docs/superpowers/specs/2026-11-20-frontend-modernization-design.md` as the approval artifact. This proposal does not change earlier business or operator decisions.


## Frontend modernization implementation — 2026-11-20

The user approved the modernization design. Keep a visible server-rendered mobile sidebar fallback and apply drawer semantics only after enhancement. Preserve safe values and restore focus after validation, recover the staff form from the route account, keep saved role/status on invalid edits and require an explicit new-account role. Prefer existing semantic tables to a display rewrite. Preserve authorized stall links, existing confirm library and server authority. Review findings on staff defaults, inert skip link and breakpoint parity are fixed. Defer intrinsic Help image dimensions until a decode-related layout shift is measured. Keep official documents, financial services and installation scope outside these UI changes.

## PHP 7.4 production parse error — 2026-11-24

The production screenshot identified PHP 8-only parenthesized dynamic class construction in RecordController. Replaced all three application occurrences in RecordController (create/save) and RecordRequest (relation validation) with class-name variables. The existing parser's version target is best-effort; scripts/check-php74.php now explicitly rejects this syntax and no longer labels its result as a strict grammar check. See docs/operations/PHP74_PARSE_ERROR.md for operator commands and debug-display precautions. No data/schema/permission/UI workflow change; manuals and exports do not require rebuilding for this syntax-only correction. Native PHP 7.4 and production verification remain operator tasks.

## Adjustable fixed-day billing — 2026-11-25

Default-disable fixed-day assignment creation until an authorized forward migration and rollout. Freeze the chosen interval on new assessments and use aligned date keys and inclusive coverage for independently billable periods. Preserve existing monthly keys and snapshots. A nullable market-policy association supports the ordinary fixed-day path with an approved category rate. The concurrent-occupancy gate still checks effective policies and retains the new assignment market's authorizing policy in the assessment. Record daily and period CUSA without charging it on fixed-day bills.

Retain existing generation, posting, backdate and ledger permissions. Require full fixed-day intervals and protect saved coverage during assignment ending or renewal. Monthly contract and rental override workflows require separately approved fixed-day compatibility. Changes to the feature switch govern new terms. Previously saved fixed-day terms keep their billing and history behavior. See [approved design](../superpowers/specs/2026-11-25-fixed-day-billing-design.md).

## Optional assignment information — 2026-11-26
Keep every agreement's stored reference unique and populated. Generate an internal `RA-` reference at creation when staff leave the input blank. Accept an eligible business without a goods or services description for monthly and fixed-day assignment. Continue requiring the approved category rate, verified stall and tenant ownership. Preserve the reason and approved-policy checks for concurrent occupancy. Store its optional authorization reference only when supplied. Keep the original lease draft and legal document checks on the frozen business and rental basis.

An orphan-business reassociation requires its target tenant identifier because it selects the verified owner. Financial and legal records use the reference requirements of their corresponding workflows.

## v04 lease source integration — 2026-11-26

Use separate checksum-pinned v02 and v04 paragraph maps. New contract drafts require a v04 template; existing v02 generated originals and legacy rendering remain. Preserve the v04 source text and structure. Render Outer as the recorded application classification without treating it as Corner. Keep the approval and issuance gates until authorized staff resolve the invalid source sample date, Inner/Corner terminology and CUSA/weekly collection language.

## Tenant reference sequence — 2026-11-26

Allocate tenant references through the Manila-date sequence table under a date-row lock. Keep the tenant unique index and immutable saved references. Never allocate by tenant count. Preserve sequence rows across code rollback, and do not renumber existing tenant, assignment, payment or contract records.

## Initial lease correction — 2026-11-26

Treat business name, trade, goods and category as material to the first lease. Normalize NULL/blank/spacing before comparing. Permit and registration reference edits are administrative and leave contract history untouched. For a reviewed pre-obligation correction, append an immutable assessment revision and encrypted before/after record, then atomically rebind the current agreement with an audit reason. Retain older assessment and voided draft versions. Reject correction when approved/issued/signed contract, active draft, bill, billing assessment or rental override history would be affected. Keep live migration operator-controlled.

27 November clarification: only material differences open the correction action or permit an assessment revision. For confirmation, lock the market before reloading and locking its stall, following the occupied-stall edit order; recalculate and recheck the preview fingerprint from current stall values. Reference-only changes stay on the business record without repricing.

## Unissued lease working copy — 2026-11-27

Use an ephemeral, explicitly labeled working copy for incomplete early lease information. Never turn missing monetary data into zero or select a stall implicitly. Keep persisted formal leases strict and preserve their frozen assessment, original file, approval and issuance gates. The working copy uses the checksum-pinned private v04 source and audited temporary output only; it has no migration. PDF is optional where a reviewed converter is configured.
If an approved manual override may apply to the selected term, leave the v04 rental amounts blank with an advisory instead of printing the initial assessment as current. Prune abandoned private output after one day through the scheduler and on later generation.

## Initial assessment index order — 2026-12-01

Install the target unique index before removing the previous one in both directions. Each starts with the child foreign key column, so one index enforces business uniqueness and supports the unchanged assignment foreign key. Use metadata checks to resume committed MySQL DDL, and retain assessment history by blocking rollback after the first revision or correction.

## Unavailable encrypted tenant fields — 2026-12-01

Keep Laravel's authenticated casts and the existing APP_KEY. Report unreadable separately from missing. Permit independently verified tenant profile changes without writing the saved draft or unreadable ID. Keep confirmation and formal preparation behind verification. Historical keys are supplied explicitly to the scoped recovery command and staged output is encrypted in private storage. Original database values stay in place.

## Separate document generation from saved formal records — 2026-12-01

Use the configured v04 DOCX directly for unissued generation, with technical mapping checks and no approved template lookup. Use recorded rents and label the saved billing interval. Leave ambiguous amounts blank. Existing formal records retain legal reviews and original checksum-verified files. Keep historical template rows and files even though the registration and approval actions are retired.

## Select rates by category tag for new occupancy — 2026-12-01

Resolve one tagged row automatically or require an explicit choice when a category has several. Freeze the selected row ID, amounts, recorded dates and existing references on the assessment. Rate dates and approval continue to govern separate approval and reviewed correction workflows. Preserve the active stall index, occupancy overlap and billing coverage checks. The installation’s configured fixed-day interval supplies terms when no unique monthly policy is available. Historical policies and concurrent authorization values remain readable.

## One-save registration and protected account status — 2026-12-02

Use the existing role grants for active profile editing. Restrict account state changes and inactive browsing to the two administrator roles with tenant permissions. Use Laravel SoftDeletes and a locked transaction for deactivation, restoration and status auditing. Include deleted tenants through historical relationships and collections. Fall back to known creation timestamps for converted drafts, while preserving opaque payloads and relationships. Use a forward migration to preserve lifecycle history.
## Lease preview storage — 2026-12-02

Retain unissued document versions with an encrypted private-file record, checksums and worker locking. Keep the existing 24-hour working-copy policy and audit event. For historical DOCX-only leases, cache a checksum-bound PDF next to the original and preserve the formal record and its existing document paths. Print using the browser PDF viewer. Retain the existing authorization grants and local LibreOffice dependency.

## Independent stall assignments — 2026-12-10

The existing assignment, agreement, assessment, bill and payment allocation keys support multiple stalls for one tenant and business. The assignment page offers atomic batch saves with stall-specific frozen rent and a separate agreement per stall. Keep the unique active stall key and overlap validation. Existing monthly override approval, payment allocations, historical records and individual v04 lease generation remain authoritative. For staging checks and rollback, see docs/operations/INDEPENDENT_STALL_ASSIGNMENTS.md. Deploy the source, built assets and v1.16 Help exports together. This change adds no migration, seed or production data action.

## Independent rental payments — 2026-12-21

Preserve the legacy receipt reservation and all existing payment columns and keys. New typed lines use a nullable legacy reservation and a detail row anchored to the historical assignment and a receipt-root payment. Staff explicitly continue an actual receipt so matching reference numbers on unrelated receipts stay separate. Use a forward migration for recovery.

## Historical rental payment dates — 2026-12-22

Payment coverage may precede or extend beyond the configured assignment because that interval represents MarketHub registration. Keep actual date and coverage independent. Missing bills and overlapping payments are informational. Retain existing permissions and an explicit allocation before affecting a bill.

## Inherit rates by stall and post direct bills — 2026-12-24

Use `stalls.stall_category_id` and the child’s parent Business Category. Inherit its sole rate or the rate explicitly designated on that parent. The tenant’s business category remains a classification of trade. Apply the Inner minimum or Outer maximum to verified area. Use the resulting rate for new direct bills and retain the original financial basis of saved assessments, agreements and leases.

Direct bills use inclusive days within the selected assignment, including historical or future rental dates, and require both `billing.generate` and `billing.post`. Itemize approved override days using the recorded daily amount. For deposits, accept a manual amount and optional dates. An identical rental period or any advance-rent overlap is a hard stop. Partial overlaps between regular bills are advisory. Keep deposits out of rental receivables and preserve explicit regular-rent allocation. Direct save leaves existing independent collections unallocated. The existing draft, posting and backdate rules still govern legacy billing.

## 2026-12-25 — Record action order and fallback

Prefer common non-destructive actions for the three direct positions. Keep required submission and review labels visible. Reuse the navigation icon set and progressively enhance the original Blade controls so their URLs, inputs, and browser behavior stay available. In the interactive map, show the tenant link only to users with tenant viewing permission.
