# Static lease contract generation — 2026-12-01

## Entry points and retained history

**Generate Lease Contract** opens the same generator from the lease registry, a tenant profile, or a stall assignment. The former create form and POST now generate an unissued document. The older working-copy URLs still use the same generator. A saved formal draft can supply its recorded assignment and dates. The generated file never changes the saved draft's status.

The template registration and approval screens, actions, and selection are removed from the application. Existing template rows, permission grants, original files and approval history stay in the database. The protected historical template download remains available. The registry still provides the existing review, issuance, lifecycle and reprint controls for applicable saved legal records. The legacy formal service API remains in source for compatibility and history regression coverage. The application's new document generator does not call it.

## Source and data

`config/contracts.php` defaults to `storage/app/private/references/v04_San_Pedro_Public_Market_Lease_Template.docx`. An operator can set `CONTRACT_SOURCE_FILENAME` to another basename in that private directory. A replacement must retain the v04 field layout and be reproducible as a DOCX. The generator checks the readable package and XML, verifies mapped labels and field positions, and preserves package members outside the document mapping. It does not look up a template row or compare against an approval checksum. Keep the original source and previously generated files for history.

The generator reads the selected tenant and optional owned assignment, including ended and fixed-day assignments. It reads the assigned business and stall, the available section and area, and recorded rental values. The monthly field uses a saved monthly assessment or legacy monthly agreement amount where applicable. A fixed-day assessment uses saved daily amounts and labels the base rent with its saved number of days. A recorded manual override can supply its saved daily rate when it covers the entire explicitly selected term. If competing terms, incomplete dates or unavailable override history make the amount ambiguous, the obsolete base amount is left blank with an advisory. No monthly rent is invented or calculated from a daily rate.

Draft fields and dates may be blank. If both term dates are entered, expiration must follow commencement. JSON review returns only the details shown on the page and warning labels. The browser refreshes those details as the form changes. The native **Refresh details** action provides the same review without JavaScript. Generation validates the actual posted selection independently. The private response reports advisory labels even when records change between review and generation.

## Download, security and operations

The returned DOCX is labeled **UNISSUED WORKING COPY**. **Print Contract** uses a printable PDF if a configured converter works, or the DOCX for Word. PDF preview uses the configured converter and print permission. The output is private and temporary, protected by authenticated generation and download or print permissions, CSRF, target ownership checks, no-store headers and audit logging. Keep the existing temporary file cleanup schedule. A missing, corrupt or unprocessable source returns a readable technical error.

Main source changes are the contract and assignment routes and links, the default-template configuration, the working-copy request/controller/service, the DOCX layout mapper and renderer, and the generator Blade/JavaScript. Historical downloads still verify the stored file checksum. The generator creates no lease, assessment, bill or payment records and needs no migration. It writes the existing generation or print audit event when used. No live database access or deployment was performed during implementation.

The existing role grants are retained. Staff with only the former `contracts.create` grant can view saved records where authorized. Generation requires `contracts.generate` plus the existing download or print grant.

## Verification

The full in-memory SQLite suite passed 328 tests and 2,584 assertions on PHP 8.2.12. It covered an inactive assignment without a template row or assessment, fixed-day and legacy monthly rent, multiple assignments and cross-tenant rejection, preserved historical originals, unreadable or incomplete inputs, valid replacement bytes, and corrupt or shifted DOCX fields. Chrome 152 verified automatic detail refresh, advisory updates, DOCX download and the print fallback at 320, 375, 768 and 1440 pixels using fictional data. The original source SHA-256 matches its existing hash. The best-effort PHP 7.4 syntax check and local assets build passed. Native PHP 7.4, a deployed MySQL request, PDF conversion, Word layout and physical printing remain unverified.
