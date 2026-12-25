# Record action controls

Blade renders each record’s links, forms, and disclosures using its existing permissions and status conditions. The shared `record-actions` component enhances the rendered controls. Add `data-action-icon` to a link, button, or summary and use an icon from `record-action-icons`. Use `data-action-label` when contextual accessibility text would make the tooltip too long. Supply `data-action-priority` where placement matters. The first three controls stay visible and **More actions** exposes the rest with text. Keep separately rendered workflow submissions and inputs labelled. When a control depends on a wrapper for an existing event handler, mark the wrapper with `data-action-wrapper`.

The affected surfaces include Markets, Sections, Stall Categories, legacy Rental Rates, Business Categories, Rental Policies, Rental Overrides, Stalls, the interactive map, Tenants, tenant businesses, Stall Assignments, Billing and Receivables, Rental Payments, Lease Contracts, and Staff Management. Staff roles remain editable from the existing account form.

## Changed files

- Shared controls and build: `resources/views/components/record-actions.blade.php`, `record-action-icons.blade.php`, and `nav-icon.blade.php` in the same directory, `resources/views/layouts/app.blade.php`, `resources/js/record-actions.js`, `resources/js/contract-working-copy.js`, `resources/css/app.css`, `scripts/build-assets.js`, and their corresponding files under `public/assets/`.
- Record views under `resources/views`: `admin/staff.blade.php`, `assignments/index.blade.php`, `billing/table.blade.php`, `business-categories/index.blade.php`, `business-categories/revision.blade.php`, `contracts/index.blade.php`, `contracts/show.blade.php`, `contracts/working-copy.blade.php`, `map/details.blade.php`, `payments/index.blade.php`, `records/index.blade.php`, `rental-overrides/index.blade.php`, `sections/index.blade.php`, `stalls/index.blade.php`, `tenants/business-index.blade.php`, `tenants/index.blade.php`, and `tenants/show.blade.php`.
- Verification: `tests/Browser/record-actions.mjs`, `record-actions-fixture.php`, `record-actions-preview.php`, and `run-record-actions.ps1` in the same directory, plus `tests/Feature/HelpCenterTest.php`.
- Help: `config/help.php`, `config/help-screenshots.php`, the manual, quick guide, changelog, coverage matrix, screenshot index, verification notes and build guide in `docs/user-manual/`, Figure 88 under `screenshots/tenants/`, `workflows/flows.json` and the generated `01-overall` Mermaid and PNG. Rebuilt `Market_Stall_User_Manual.pdf`, `Market_Stall_User_Manual.docx`, `Quick_Reference_Guide.pdf`, `Documentation_Assets.zip` and `build-manifest.json` under `exports/`.
- Handoff: this runbook, `docs/frontend/UI_COMPONENT_STANDARDS.md`, `docs/superpowers/plans/2026-12-25-record-actions.md`, and `PROJECT_MEMORY.md`, `CURRENT_STATE.md`, `DECISIONS.md` and `HANDOFF.md` under `docs/codex/`.

## Deployment

1. Rebuild the frontend with `npm run build`. Deploy the Blade changes with `public/assets/app.css` and `public/assets/record-actions.js` in the same release.
2. Ship Help configuration, Markdown, screenshot allowlist, workflow diagrams and the v1.20 exports together. Refresh Laravel’s cached views and configuration using the existing deployment process.
3. With authorized staging accounts, open Stall Management, an assignment card with **More actions**, and an existing bill and payment. Check tooltip labels on pointer and keyboard focus. Compare an administrator and a restricted user, and cancel a test destructive confirmation.
4. Confirm authenticated Help can display Figure 88 and download the new exports. This presentation change has no migration or seed step.

## Rollback

Restore the previous release’s affected Blade templates, asset files, and Help files together and refresh the application caches. If deploying alongside a different feature, restore the record action changes from the pre-change source snapshot for that release. An older checkout may omit independently pending work. Existing billing, payment, assignment and lease records require no database rollback.

If the enhancement asset cannot load, record links and form buttons display their original text. All existing authorization and form handling still run on the server.

## Local reconciliation and accessibility checks

Run `tests/Browser/run-record-actions.ps1` from the repository root. Each run creates a separate, loopback-only SQLite fixture using fictional records. It seeds an otherwise invalid tenant reference to reproduce a legacy unlinked business, then restores foreign-key enforcement before starting the application. The browser checks cancellation, authorized reconciliation, and a forbidden submission from a restricted account. The fixture verifier checks that the business belongs to the intended tenant, one audit records the actor, reason and changed field, and SQLite reports no remaining foreign-key violations.

Chrome also dispatches touch events at a 390 × 844 CSS-pixel viewport. It checks opening **More actions**, dismissal by tapping outside, and navigation to the selected assignment’s billing history. Chromium’s accessibility tree separately checks control names, collapsed and expanded states, the visibility of submenu links to assistive technology, and focus return on Escape. Actual device acceptance requires a touchscreen or connected phone.

For the separate native screen-reader check, use `tests/Browser/run-record-actions.ps1 -ScreenReader` with a verified portable NVDA executable at `.qa/record-actions/nvda/portable/nvda.exe`. The runner starts a dedicated visible Chrome window on the fictional fixture. NVDA uses a separate workspace configuration and log. The test captures the matched speech excerpts in `.qa/record-actions/nvda-announcements.json` on success.

### Verification result

Chrome 152 passed the orphan reconciliation, authorization denial, simulated touch, and accessibility tree checks. SQLite reported clean foreign keys after the authorized save, and the business had one matching audit.

NVDA 2026.3.3 on Windows 11 with Chrome 152 announced the direct link, the collapsed More actions button, the first and next labelled links after Enter and Tab, the collapsed button again after Escape, and the Reconcile unlinked business disclosure and its required tenant reference field. The portable NVDA package was checked against the published SHA-256 and its Authenticode signature. The workstation reported no touch digitizer or connected phone. Physical-device acceptance remains pending.
