# Unissued lease working-copy implementation — 2026-11-27

This is the historical implementation checkpoint. The current entry points, static source mapping and operator instructions are in [Static lease contract generation](STATIC_LEASE_GENERATION.md).

## Root cause and decision

The original `LeaseContractService::create` requires an eligible assessed assignment, verified goods, approved template and dates because it creates a persisted legal draft with non-null term and monetary columns. `generate` then requires verified identity, ID, supported civil status, source checksum and frozen contract information. The strict renderer rejects missing placeholders. Removing these checks from formal contracts would permit incomplete persisted or issued legal records and conflict with immutable financial history.

The approved correction adds a **separate, temporary unissued working copy**. Staff can produce a v04 DOCX using current recorded details and blanks before a formal lease is eligible. Formal drafts, reviews, issuance, signed uploads and reprints keep their existing rules. This feature has no migration and does not write tenant, assignment, assessment, bill, payment or lease-contract rows.

## Workflow and data mapping

Authorized staff open **Management → Lease Contracts → Unissued working copy**, select a tenant and optionally the intended assignment and dates, review a consolidated expandable advisory notice, then download DOCX. When a configured converter is available, a separately authorized printable PDF preview also appears. The browser script displays progress, prevents duplicate requests, restores buttons and reports success or technical failure. Native POST remains available if the enhancement fails.

The mapper takes current tenant identity and assignment helper data; for a selected assignment it takes its business/trade and stall. Monthly rent comes only from that assignment's saved initial monthly assessment when no approved manual override may apply to the selected term. An overlapping override, or one that cannot be ruled out because dates are incomplete, leaves monetary fields blank with an advisory; the initial amount is never presented as current in that case. A fixed-day assessment is not labeled as monthly rent in v04 and likewise leaves monetary fields blank. No assignment is chosen implicitly for a tenant with several stalls. The source lessor name remains the reviewed value in v04; unknown ID/signatory details stay blank. Optional lease dates stay blank when unknown. Actual recorded zero remains `0` or `0.00`.

Where the rental-override history table has not yet been installed, the working copy still generates but leaves rent blank and warns that its applicability cannot be verified. The operator must complete the separately approved schema rollout before treating rent as verified.

`ContractGenerationService::renderWorkingCopy` replaces missing or null placeholders with empty XML text while retaining the source package's other parts. Unsupported civil status leaves both source checkboxes blank. The strict formal renderer is unchanged. A checksum mismatch, unsupported supplied characters, malformed document or file error remains a technical failure. Output is private and temporary, labeled `UNISSUED WORKING COPY`, returned with no-store/nosniff headers, audited by actor and target with warning labels and template version, and cleaned after streaming. A daily `contracts:prune-working-copies` schedule and generation-time sweep remove abandoned directories older than one day if a worker stops before streaming. The working copy is not a Lease Contract Registry item and cannot be approved or issued.

## Validation boundaries

**Advisory only:** absent tenant address/contact/ID, unsupported or absent civil status, absent assignment/stall/business/category, absent monthly assessment or rent, a possibly applicable approved manual override, missing goods and optional lease dates. These appear in one dismissible details panel and do not disable DOCX generation.

**Retained blocking checks:** active user and `contracts.generate` plus download or print permission, CSRF, existing tenant, assignment ownership, valid supplied dates and order, trusted v04 checksum, safe XML text, storage and conversion. Formal issuance still requires its assessed business/rate, approved template, verified identity, visual review and explicit policy references.

## Changed source

- `ContractWorkingCopyService`, request, controller and prune command/schedule: selection, warnings, secure temporary output, cleanup and audit.
- `ContractGenerationService` and `TenantDataService`: blank-safe working-copy rendering and optional assignment data.
- Contract routes, selection view, registry/create links, browser script and local asset build.
- Focused unit/feature tests; user manual, quick guide, screenshots, workflow, Help allowlist and project handoff files.

## Verification and deployment boundary

The final full forced in-memory SQLite suite passed **318 tests, 2,467 assertions** on PHP 8.2.12. The focused working-copy and document tests passed **21 tests, 243 assertions**. Chrome 152 on guarded fictional SQLite confirmed advisory warnings, enabled DOCX download, button recovery and no overflow at 320, 375, 768 and 1440 pixels; no console errors or unexpected HTTP responses were recorded. Figures 76–77 are fictional browser captures. The v04 source checksum and DOCX package structure were checked by automated tests. No live database was accessed or migrated.

Operator rollout requires deploying the new code and built assets together, checking file permissions for private temporary storage, configuring and verifying the required daily pruning task in `docs/operations/INSTALLATION.md`, and verifying the new route with an authorized account on the target PHP 7.4 and MySQL installation. The generation-time sweep supplements, but does not replace, the scheduled cleanup because no later generation is guaranteed. No schema command is needed for this feature. Optional PDF preview requires a real configured converter and `contracts.print`. Native PHP 7.4, MySQL behavior, converter output, Word page layout, physical printing, official template review and legal issuance remain separate acceptance work. Review the source v04 date/location/CUSA wording before any formal approval.
