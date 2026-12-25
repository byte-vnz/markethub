# Documentation verification — 19 November 2026

Version 1.2 covers Market Sections and assignment rental overrides. The source check verified 14 chapters, 50 permission rows across six roles, 20 report types, 63 actual screenshots and 12 workflows. Build provenance is in exports/build-manifest.json. The two fictional data exercises are separate.

The main PDF has 90 pages, 28 bookmarks and 28 link annotations. The quick PDF has six pages. Automated checks found no text outside the printable region. Pages were rendered and reviewed using contact sheets and representative expanded pages. The Word package passed ZIP/XML, contents link targets and page-number field checks. Visual rendering in Word or LibreOffice remains pending because the renderer is unavailable.

The Help suite passed 10 tests and 148 assertions after the new allowlists were added. The three v1.2 export routes returned the expected content types to an authorized user and redirected guests to sign-in. The v1.2 browser confirmed searches, manual figures and workflow listings. The isolated override exercise confirmed separate approval, December manual rent, January automatic return, exception rejection, map permissions and a preserved unissued Word contract. The report PDF displayed both fictional request records.

See ../SECTION_OVERRIDE_TEST_RESULTS.md for the full regression results and verification limits. The source ZIP excludes temporary databases and credentials. The preview process and temporary runtime files were removed.

## Prior v1.1 evidence

Version1.1 covers the completed unified enhancement. Generated manual PDF79A4pages, editable DOCX and quick PDF6A4pages;52actual application image files,10editable Mermaid/PNG workflows and a checksum-verified fictional generated contract. Sources/preparation/version/hash metadata are in exports/build-manifest.json. Source revision: source-sha256-bc42bb6e40be. Prepared for LGU review, not officially approved.

Final isolated application suite:182tests,1,277assertions passed on PHP8.2.12/SQLite:memory:. Existing Help guest/disabled/no-permission denial,6roles,download/preview/image allowlists, traversal blocking and topic/search checks remain included. Native PHP lint158files, PHP7.4grammar220files, Blade cache and asset build passed. No live MySQL migration/seed/backfill occurred. Detailed application evidence: ../UNIFIED_TEST_RESULTS.md.

Browser captured actual fictional unified draft/resume/confirmation, category/policy approvals,10sqmOuter26.88preview,8364monthlybill,2000postedpayment and6364balance, profile/map/reports, original generated contract and retained void history, mobile/tablet and Help/search. Captured console errors/warnings: none. Screenshot dimensions/captions are in SCREENSHOT_INDEX.md. Sources were not AI mockups.44affected existing PNGs were refreshed losslessly from new actual captures,7new JPEGs added; login capture remained applicable. Payment100illustration was unposted/voided; captions distinguish it from posted2000. No legal issuance/signature/activation, future renewal or successful contract PDF conversion was simulated.

All85PDFpages were rendered; all contact sheets and representative full-size pages visually inspected, including enlarged rental preview, role matrix and report/field tables. PDF text extraction/contents annotations/bookmarks pass; zero text outside printable bounds. Wide application reports also rendered legibly as field/value records (assessment2pages,registry1page). DOCX remains editable with well-formed ZIP/XML/relationships, headings, internal contents bookmarks/hyperlinks and page-number fields. DOCX visual rendering failed because LibreOffice soffice is absent; a secondary Windows temporary-directory cleanup error is recorded in .qa/unified-word-render.txt. PDF layout is not proof of Word equivalence.

Source checker:14chapters,41permissionrows,6roles,19reports,51unique manual figure paths,52actual imagefiles,10diagrams,zeroerrors. Result:verification/source-cross-check.json; permissions and aggregate browser evidence are retained separately. Builder self-check passed. Documentation_Assets.zip contains editable text/screenshots/workflows/sample/verification sources and no QA databases/temporary credentials. Source XLSX and originalDOCX hashes remain unchanged.

Preview server/database/scripts/temporary login/key files were removed after evidence capture. Browser download-event waits were not counted as success; download/preview authorization passed automated HTTP tests and actual export files were checked. Word pagination/nine-page contract fidelity, office printer output, live MySQL/UAT, actualPHP7.4 and LGU/legal/policy approvals remain pending. No production/regulatory certification claim is made.
# Frontend modernization v1.3

Rebuilt the complete 94-page PDF, six-page quick guide and editable DOCX with the bundled authoring runtime. The builder reported zero PDF text-bound errors and retained contents annotations and outlines. Reviewed contact sheets across both PDFs and the new fictional screen examples. Source verification found 14 chapters, 50 permission rows, 6 roles, 20 reports, 65 screenshots and 12 diagrams with zero source errors. All three authenticated Help download routes returned HTTP 200 and attachment headers with the rebuilt file sizes. The guest check redirected to login. The editable source archive passed its CRC and byte comparison and the DOCX package XML parsed successfully.

The DOCX rendering attempt could not find LibreOffice `soffice.exe`. An additional Windows temporary-folder cleanup error followed. Word visual review and official LGU review remain open. Neither the exported manual layout nor the fictional contract download checks establish legal document fidelity or issuance approval. See `../frontend/RESPONSIVE_TEST_RESULTS.md` for the fictional browser checks.

## Fixed-day billing v1.4

The final application suite passed 277 tests and 2,230 assertions on PHP 8.2.12 with forced in-memory SQLite. It covered existing monthly behavior and the fixed-day migration, terms, generation, posting, report coverage, and authorization. The PHP 7.4 compatibility checker is a best-effort source check. Native PHP 7.4, MySQL migration and locking acceptance, and operator rollout remain pending.

Chrome 152 used a guarded localhost preview with fictional data. The browser saved a seven-day assignment without a market policy and previewed nine-day rent of PHP 1,800.00 with PHP 90.00 for CUSA records. It exercised keyboard mode and assignment selection, standard fixed-day draft generation with scripts blocked, and two eligible periods in one month. The first period was explicitly posted at PHP 1,400.00 with PHP 70.00 recorded CUSA. The second stayed in draft. The browser recorded 40 page and viewport checks and four populated preview viewport checks, with zero page overflow, console errors or unexpected HTTP responses.

Four reviewed captures appear as Figures 67–70. The single-page Chrome print capture shows the posted interval's inclusive dates and separate billed, outstanding and record-only CUSA columns. The final source cross-check found 14 chapters, 50 permission rows across six roles, 20 reports, 69 application screenshots and 12 diagrams, with zero errors. See [browser evidence](verification/fixed-day-browser-evidence.json) and [source cross-check](verification/source-cross-check.json).

The builder self-check passed. The 26 November v1.4 exports contain a 96-page PDF manual and a six-page quick reference. Both have zero PDF print-bound issues. All contact sheets and representative expanded pages were reviewed. The editable DOCX passed ZIP/XML checks, and all 14 contents links resolve to their chapter bookmarks. Its footer page field is present. The source archive passed its 115-entry checksum and byte comparison.

The separate in-memory Help check passed one test and 46 assertions. Each of the three actual export routes served the intended file with the expected MIME type, attachment disposition and file length to an authorized Market Staff reader. Guests were redirected to sign in. The same check verified the v1.4 Help home and quick guide, new billing instructions, workflow image and all four allowlisted figures.

DOCX rendering was attempted with the bundled renderer. The host could not locate LibreOffice `soffice.exe` and returned a secondary temporary-folder cleanup error. Word layout and pagination review remain pending, as does official LGU review. The Laravel preview used disposable SQLite only and was removed after capture.

## Optional assignment information v1.5
Chrome 152 used a guarded preview and fictional records. The business form saved with blank permitted goods or services, permit reference and registration reference. The standalone assignment and same-stall renewal each saved a different generated agreement reference. Unified registration confirmed an assignment with those optional fields blank. The browser recorded 12 viewport checks with zero console errors or unexpected HTTP responses. Figures 71–73 show the reviewed assignment, business and renewal forms.

The source cross-check passed with 14 chapters, 50 permission rows across six roles, 20 reports, 72 application captures and 12 workflows. The builder self-check passed. See [browser evidence](verification/optional-assignment-browser-evidence.json) and [source cross-check](verification/source-cross-check.json).

The rebuilt exports include a 98-page manual PDF, six-page quick reference and editable DOCX. The two PDFs have zero print-bound issues. All contact sheets and representative expanded pages were reviewed, including the three new figures. The DOCX archive and XML, 14 contents anchors and footer page field passed structural checks. The 119-entry source archive passed CRC and byte comparison.

A separate in-memory Help publication check passed one test and 43 assertions. Each actual download returned the configured file, MIME type, attachment disposition and content length to the authorized reader. Guests were redirected to sign in. The check covered the v1.5 Help pages, assignment workflow image and all three new allowlisted screenshots.

The bundled Word renderer could not find LibreOffice `soffice.exe` and encountered a secondary Windows temporary-directory cleanup error. Native Word layout and pagination review remain pending.

## v04 lease source v1.6

The 26 November v1.6 export includes the v04 registration and draft instructions. The builder self-check passed; the 98-page PDF manual and six-page quick reference reported no print-bound issues. The DOCX package built from the same sources. The 119-entry source archive passed CRC and source-byte comparison. Existing contract screenshots predate this v04 source change and remain workflow illustrations; no visual claim is made about the generated v04 pages.

The synthetic sample `.qa/v04/sample-contract-synthetic.docx` was generated from a private prepared v04 copy on disposable SQLite. Package verification found all 19 DOCX parts, identical non-document parts, 221 paragraphs, all 24 section headings and unchanged legal paragraphs, with no unresolved placeholders. Word/LibreOffice rendering, exact nine-page comparison, authorized legal review and live approval remain pending. The source's invalid sample date, Inner/Corner versus Inner/Outer terminology, and CUSA/weekly collection wording require authorized review. No live database or migration was touched.


The final application suite passed 284 tests and 2,270 assertions on PHP 8.2.12 with in-memory SQLite. Its lease regression covers rejection of a legal draft when the saved assessment lacks verified goods or services. The best-effort PHP 7.4 scan passed 323 files. Native PHP 7.4 and MySQL remain unverified for this change.

## Tenant reference sequence v1.7

The full forced in-memory SQLite suite passed 290 tests and 2,314 assertions on PHP 8.2.12 before the final contract-registry search adjustment. The affected lease-contract suite then passed 24 tests and 107 assertions; the tenant-reference suite passed 5 tests and 25 assertions. The latter covers Manila midnight rollover, continuation from an archived high number, existing-reference backfill, legacy preservation, HTTP tampering rejection, immutable edits, overflow and transaction rollback. No MySQL locking or parallel registration claim follows from these SQLite tests.

Chrome 152 inspected the fictional tenant form at 320, 375, 768 and 1440 pixels. The displayed reference was read-only, had no submit name and showed “Automatically generated upon saving”; no console errors or unexpected responses were recorded. Figure 74 is the sanitized capture. The preview used disposable SQLite and its temporary runtime was removed.

The v1.7 builder self-check and source checker passed: 14 chapters, 50 permission rows, six roles, 20 reports, 74 unique figure references, 73 screenshots and 12 workflows, with zero errors. The rebuilt manual PDF has 98 pages and the quick guide has six; both reported zero print-bound issues. The editable DOCX was generated. The 120-entry source archive passed CRC and byte comparison. The isolated authenticated Help publication test passed one test and 46 assertions for the actual exports and new screenshot. Word visual fidelity, native PHP 7.4 and disposable MySQL 5.7 concurrency remain unverified. No live database was inspected or changed.

## Initial lease correction v1.8

The original validation condition was reproduced at the strict current-business versus initial-snapshot comparison in `LeaseContractService::create`. The new failing regression test first stopped at the missing correction service, then passed after implementation. The full forced SQLite suite passed 301 tests and 2,369 assertions on PHP 8.2.12. After the final contextual-message, rate-approval and literal-zero normalization changes, the affected contract suite passed 37 tests and 165 assertions. Native lint of changed PHP files passed. The best-effort PHP 7.4 scan parsed 333 files with zero failures; native PHP 7.4 execution remains pending.

Chrome 152 inspected the fictional correction page at 320, 375, 768 and 1440 pixels. Both comparisons, reason and confirmation were present; no viewport overflow, console errors or unexpected responses were recorded. Figure 75 was visually reviewed. The guarded localhost preview used disposable SQLite; its server was stopped and temporary database, login and key were removed.

The builder self-check passed. The v1.8 manual PDF has 99 pages and the quick guide has six; both report zero print-bound issues. The editable DOCX was generated and its ZIP structure passed. Figure 75 and its caption share PDF page 46. The final manifest's manual source hash matches the source. Source verification found 14 chapters, 50 permission rows, six roles, 20 reports, 75 unique figure references, 74 application screenshots and 12 workflows, with zero errors. The 121-entry source archive passed CRC and source-byte comparison. The separate in-memory authenticated Help publication test passed one test and 46 assertions for the actual exports and new screenshot.

No live database or schema was changed. The additive assessment-revision migration, native MySQL concurrency/locking, actual PHP 7.4 runtime, Word visual fidelity and authorized operator deployment remain pending.

## Initial lease correction review follow-up — 2026-11-27

Code review found that permit/registration-only differences could enter reassessment and that confirmation could load stall details before a concurrent occupied-stall edit completed. A regression for the administrative-only action failed before the fix and passed afterward. The correction now requires a material difference and locks the market before reloading and locking the stall; a stale stall-area comparison is rejected. The affected contract suite passed 39 tests and 173 assertions. The full forced in-memory SQLite suite passed 305 tests and 2,386 assertions on PHP 8.2.12 after these changes. An actual simultaneous MySQL edit remains unverified because this workstation has no MySQL server binary.

The 27 November v1.8 rebuild produced a 99-page manual PDF, six-page quick reference and structurally valid editable DOCX. Both PDFs reported zero print-bound issues; Figure 75 and its caption remain on page 46. The manual source hash matches the export manifest. The source cross-check reported 14 chapters, 50 permission rows, six roles, 20 reports, 75 unique figure references, 74 screenshots and 12 workflows with zero errors. The 121-entry source archive passed CRC and byte comparison. The authenticated Help publication test passed one test and 46 assertions against these exports. The best-effort PHP 7.4 syntax scan parsed 333 files with zero failures; native PHP 7.4 and Word rendering remain unverified.

## Unissued lease working copy v1.9 — 2026-11-27

The final full forced in-memory SQLite suite passed 318 tests and 2,467 assertions on PHP 8.2.12; focused document/working-copy checks passed 21 tests and 243 assertions. Review regressions cover approved manual-rent overrides, unavailable override history and one-day cleanup of abandoned private output. Chrome 152 used a guarded fictional SQLite fixture and confirmed the consolidated warning, enabled DOCX action, successful download, restored buttons, no console errors or unexpected HTTP responses, and no horizontal overflow at 320, 375, 768 and 1440 pixels. Figures 76–77 were visually reviewed against the captures. The preview used no live database.

The builder self-check and source check passed: 14 chapters, 50 permission rows, six roles, 20 reports, 77 unique figure references, 76 actual screenshots and 12 workflows, with zero errors. The v1.9 PDF manual has 101 pages and the quick guide seven; both reported zero print-bound issues. Figures 76 and 77 and their captions are on pages 49 and 50 respectively. The editable DOCX built and its package checks passed. The separate authenticated Help check passed one test and 40 assertions for all three exports, both new image allowlists and the contract diagram. The 123-entry source archive, including both new captures, passed CRC and byte comparison.

The Word rendering attempt failed because LibreOffice `soffice.exe` is absent, followed by a Windows temporary-folder permission error. DOCX pagination and nine-page v04 legal-template fidelity, optional PDF conversion, actual printer output, native PHP 7.4/MySQL and authorized LGU review remain unverified. The best-effort compatibility scan parsed 338 files with zero failures; changed PHP files passed native PHP 8.2 lint, local assets rebuilt and the new browser script passed Node syntax. No live migration or data change was performed. The operator must configure daily pruning before the page is used, as detailed in `docs/operations/INSTALLATION.md`.

## Tenant encryption recovery v1.10 — 2026-12-01

The full disposable SQLite suite passed 325 tests and 2,545 assertions. The incident and original-file print checks passed seven tests and 81 assertions. Chrome 152 saved a fictional profile edit, then reopened the same profile with its recovery warning still visible. The 320, 375, 768 and 1440 pixel views fit within the viewport. The preview used an isolated SQLite fixture and was removed afterward. The configured MySQL database was inspected read-only.

The v1.10 102-page manual and seven-page quick guide report zero PDF print-bound issues. Figure 78 and its caption were inspected on page 35. The editable DOCX ZIP and document XML are valid. Both source hashes match the build manifest. The source check found 14 chapters, 50 permissions, six roles, 20 reports, 78 unique figure references, 77 screenshots and 12 workflows with zero errors. The authenticated Help check passed one test and 37 assertions for the three exports, the figure and the updated diagram. The source archive contains 124 entries and passed CRC and source-byte verification.

LibreOffice is unavailable on this host. Native Word pagination, real PDF conversion and physical printing remain unverified. The application test verified the authorized download of the checksum-matched DOCX for printing.

## Static lease generation v1.11 — 2026-12-01

The full disposable SQLite suite passed 328 tests and 2,584 assertions. Fixture coverage includes a generator without template records or template-manager permission, a saved rent whose policy is no longer approved, no assessment, ended and fixed-day assignments, multiple stalls, unreadable fields, and missing, corrupt or incompatible source files. Chrome 152 verified details refresh, advisory warnings, DOCX download, the download link's visibility after generation and the DOCX print fallback at four viewport widths. No live database was used.

The source check found 14 chapters, 50 permission rows, six roles, 20 reports, 74 unique figure references, 77 screenshots and 12 workflows with no errors. The rebuilt manual PDF has 98 pages and the quick reference has six, with no print-bound issues. The new figure 77 and caption share page 46. DOCX package and XML checks passed, and figures 76–77 match the final screenshots byte for byte in the DOCX. The authenticated Help publication check passed one test and 40 assertions. The 124-entry source archive passed CRC and byte comparison. Native Word layout verification, actual PDF conversion and physical printing remain open.

## Simplified stall assignment v1.12 — 2026-12-01

The full in-memory SQLite suite passed 332 tests and 2,646 assertions on PHP 8.2.12. On a separate local MySQL 8.4.7 instance with fresh schema, 7 targeted tests passed 94 assertions. The cases cover null, expired and future rate dates, explicit tagged selection, foreign-category rejection, no monthly policy, optional details, multiple stalls, per-stall occupancy, authorization and registration rollback. The PHP 7.4-targeted parser checked 268 files with no failures. Native PHP 7.4 and simultaneous MySQL requests remain unverified.

Chrome 152 used a loopback-only fictional SQLite fixture. It previewed Inner PHP 210.40 and Outer PHP 268.80 daily at 10 sq. m., saved two stalls for the same business, displayed success and advisory notices, and rendered registration and transfer previews. The assignment form fit 320, 375, 768 and 1440 pixels. With interval entry enabled, a nine-day registration preview showed PHP 1,893.60 payable and PHP 90.00 record-only CUSA. Figures 27, 28, 39, 50, 67, 68, 71 and 73 show the updated workflow.

The rebuilt manual and quick guide PDFs passed print-bound checks. The Word export passed structure checks. The separate render attempt found no LibreOffice executable, so Word pagination remains unverified. Authenticated Help export, screenshot and workflow checks passed 46 assertions, including guest denial for downloads. The live database was outside this verification.

## Tenant registration and account status v1.13 — 2026-12-02

Chrome 152 saved a fictional tenant with one action, displayed both status controls for an administrator, and verified the deactivate and reactivate flow with Activity History. At widths of 320, 375, 768 and 1440 pixels, the confirmation fit the viewport, opened with focus on Cancel and returned focus to its trigger after Escape. The seven-day and nine-day rent previews still calculated the existing tagged rate correctly.

The full disposable SQLite suite passed 336 tests and 2,704 assertions. The disposable MySQL 8.4.7 suite passed 5 tests and 98 assertions. Coverage includes idempotent submission, administrator and staff authorization, migration reuse, historical lease access, preventing new assignments or leases for inactive accounts, and posting new bills and allocating payment against existing obligations. The verified local migration converted 196 drafts, preserved 200 tenants and recorded zero status mismatches. Read-only local route checks returned HTTP 200 for registration, the migrated profile edit, the Inactive listing and the inactive profile. PHP 7.4-targeted syntax scanning passed 272 files. Native PHP 7.4 and simultaneous MySQL requests remain unverified.

The v1.13 manual PDF has 104 pages and the quick guide has six. The source checker found 14 chapters, six roles, 50 permission rows, 20 reports, 80 screenshots and 12 diagrams. Print-bound checks passed. The DOCX package and nine refreshed screenshots were verified structurally. Word pagination remains open because LibreOffice was unavailable. The authorized Help checks passed 43 assertions and the source archive passed CRC and byte comparison for 127 entries.

## Lease PDF preview and DOCX download v1.14 — 2026-12-02

The disposable SQLite suite passed 339 tests and 2,764 assertions on PHP 8.2.12. It covered frozen document reuse, PDF retry, owner and permission checks, expiry, simultaneous submission guard, historical originals, optional fields, recorded rent and explicit stall selection. The PHP 7.4 syntax scan passed. Chrome tested the conversion failure and editable DOCX download with fictional data at widths of 320, 375, 768 and 1,440 pixels.

Chrome 152 verified the new native PDF tab, reopening a saved version and retention of DOCX/PDF links after reload. The verified local LibreOffice converter rendered the v04 template and completed fictional copy to nine pages. Page size, table geometry and signature areas were compared. Figures 13 and 76–77 reflect the refreshed lease pages.

The focused document and lease suite passed 71 tests and 543 assertions after the Windows converter adjustment. The authorized Help test passed 43 assertions, including guest redirects, the lease chapter, images and versioned downloads. The PDF manual has 104 pages and the quick guide has six, with no automated layout issues. The manual archive passed CRC and byte comparisons for 127 entries. Chrome exposed and accepted a click on the PDF viewer’s native Print control. Physical printing remains a staging check.

LibreOffice rendered the final editable manual to 101 pages. Visual review covered the four revised lease pages. The manual builder now preserves spaces around inline formatting, and its self-check verifies the generated Word paragraph text.

## End-user manual scope v1.15 — 2026-12-02

Documentation only. Removed former Section 1.3 and its environment, browser, stack, converter and deployment paragraphs; preserved them in `docs/SYSTEM_ADMINISTRATOR_MANUAL.md`. Updated repeated infrastructure wording in operator sources. Introduction subsections are sequential (1.1–1.4); no application behavior, schema, controls or business logic changed. All screenshot and workflow files are unchanged according to Git comparison.

Builder self-check and source verification passed: 14 chapters, 50 permission rows, six roles, 20 reports, 77 unique referenced figures, 80 screenshot assets and 12 diagrams. PDF manual: 104 pages; quick guide: six pages; zero automated print-bound issues. All 14 PDF contents page numbers match their chapter destinations. All 28 manual PDF links, 16 quick-guide links and 14 DOCX contents links resolve. Removed requirements, localhost, XAMPP and stack wording are absent from both PDFs; the DOCX package is valid and the removed heading is absent. Evidence: `verification/end-user-focus.json`.

Reviewed all nine manual PDF contact sheets, the quick-guide contact sheet and full-size introduction page 5. The packaged `render_docx.py` failed twice on Windows temporary-directory permissions, including with a workspace temp root. Direct conversion with the existing local LibreOffice executable and an isolated workspace profile succeeded: 101 pages. Generated page PNGs and reviewed all nine DOCX contact sheets and full-size introduction page 4 under `.qa/manual-focus/word-render`. No deletion-created blank page or stranded heading was observed in the introduction. Existing chapter breaks, screenshot sizing and design remain. DOCX contents retain their original clickable chapter-list design (without page-number labels); live footer fields paginate in LibreOffice. Microsoft Word-specific rendering and physical printing were not tested.

The forced in-memory SQLite HelpCenterTest suite passed 11 tests and 156 assertions, covering authenticated Help routes and guest/access denial. This is isolated HTTP test evidence, not a live-server browser retest. No operational database was touched. Rebuilt Documentation_Assets.zip after updating these records; CRC and extracted source-byte comparison passed. Sources and exports are v1.15, prepared 2 December 2026. Official LGU approval remains separate.


## Independent stall assignments v1.16 — 2026-12-10

Chrome on the loopback fictional SQLite fixture previewed PHP 210.40/day and PHP 268.80/day, saved both stalls in one batch, and found both under the original tenant’s Assigned Stalls. The selection form fit 320, 375, 768 and 1,440 pixels. Figures 82–83 show the actual fixture. The focused view and multi-stall workflow tests passed 2 tests and 55 assertions, including one tenant count, separate bills, duplicate prevention, partial payment and consolidated balance, independent termination and reassignment. The focused override and lease selection checks passed 2 tests and 24 assertions. Help v1.16 publication passed 40 assertions covering guest denial, PDF, DOCX, quick PDF, both new images and the changed assignment workflow.

The fresh disposable MySQL 8.4.7 workflow passed 1 test and 47 assertions. A separate two-process rehearsal started competing batches for the same stall. One committed two assignments, one returned an occupancy conflict, and the failed batch left no assignment behind. The test server was bound to loopback and shut down. The installed PHP 8.2 runtime passed source lint and the best-effort PHP 7.4 scan parsed 273 files without error. Native target PHP 7.4 and production rollout remain operator checks.

The source checker found 14 chapters, 22 reports, 50 permission rows, 82 screenshots and 12 workflows. The 106-page manual PDF and six-page quick guide reported no print-bound issues. Figures 82–83 and their captions were inspected in PDF and on pages 42–43 of the 103-page LibreOffice DOCX render. Microsoft Word rendering and physical printing remain unverified. No live migration, backfill or data write was performed. The deployment and rollback steps are in docs/operations/INDEPENDENT_STALL_ASSIGNMENTS.md.

The complete disposable SQLite suite passed 340 tests and 2,826 assertions before the final review fixes. After review, the affected workflow, override, report and receivables checks passed 18 tests and 347 assertions. They verify the preserved override permission boundary, selected-stall balances and histories, all-tenant sums from one ledger read, and split receipts showing the allocated amount in stall history and the full amount on the receipt.

## Version 1.17 — Independent rental payments

Chrome exercised the payment form, Save & Add Another, a second stall and deposit line, draft posting and filtered payment history at 1600 and 390 CSS pixels. Receipt 03323 kept its leading zero and totaled PHP 2,500.00. The browser recorded zero console or server errors on those paths. The figures use fictional data from an isolated SQLite fixture. See verification/independent-rental-payments-browser.json.

The source checker found 14 chapters, six roles, 22 reports, 83 screenshots and 12 workflows. The 108-page manual PDF and six-page quick guide passed automated print bounds. The editable DOCX package was built and checked structurally. No local Word or LibreOffice renderer was available for this revision.

## Version 1.18 — Historical rental payment dates

The full isolated SQLite suite passed 345 tests and 3,027 assertions. The focused native PHP 7.4.30 suite passed 20 tests and 487 assertions. Chrome exercised the exact fictional PHP 1,778.73 payment on a stall registered after the covered period. Both date advisories appeared, the two save buttons remained available, and authorized posting retained the entered dates. The browser exercise covered 1600 and 390 CSS pixels and recorded zero console or server errors. Figure 85 is from the isolated fictional form.

The source checker found 14 chapters, six roles, 22 reports, 84 screenshots and 12 workflows. The 109-page manual and six-page quick guide passed automated print bounds. The DOCX was rebuilt for structural verification. Microsoft Word visual review and production verification remain pending.
## Version 1.19 — Stall categories and direct billing

The fictional Chrome capture covers the category hierarchy, stall rent preview, two independent rent previews, recalculation that preserves a manual value, reset to computed, the 390-pixel direct save, the immediate posted bill and a deposit with no dates. The browser reported no JavaScript or server errors for the recorded exercise. See [browser evidence](verification/stall-category-direct-billing-browser.json).

The 111-page manual and six-page quick guide passed the automated print bounds check. The export process rebuilt the 12 workflow diagrams and the editable DOCX package. LibreOffice rendered the DOCX to 109 pages. Visual checks confirmed both new billing figures stayed with their captions. The authenticated Help check passed 33 assertions for the new figures and the three release downloads. Microsoft Word fidelity remains a separate acceptance check.

## Record actions — 25 December 2026

The fictional Chromium fixture covers operator tooltips, keyboard focus and Escape, assignment overflow, restricted stall and map access, assignment confirmation cancellation, dynamic map details, Stall Management search and pagination, and original text controls with the enhancement asset blocked. Viewport widths were 1500, 768 and 390 CSS pixels. Figure 88 shows the tooltip. Local captures also include the open desktop and narrow overflow panels and the text fallback.

The PHP regression suite passed 352 tests with 3,147 assertions. The additional Help authentication and download test passed with 26 assertions. Browser checks use a disposable SQLite database and Chrome viewport emulation. Physical touch hardware, other browser engines, assistive technology and production behavior need separate acceptance.

The released Help PDF passed automated print-bound checks across 111 pages. LibreOffice rendered the DOCX to 110 pages. Figure 88 was reviewed on PDF page 12 and rendered DOCX page 11. Microsoft Word rendering was not tested.
