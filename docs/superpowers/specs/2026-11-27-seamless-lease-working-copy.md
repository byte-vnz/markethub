# Seamless unissued lease working copy — design

## Decision and scope

Staff with contract generation and download permission may create an **unissued working copy** from a selected tenant and, when applicable, an explicitly selected stall assignment. Missing identity, address, dates, goods, approved rent or signatory facts appear as consolidated advisory warnings and blank variable fields in the pinned v04 DOCX. This output is labeled `UNISSUED WORKING COPY`, never receives a legal contract control number, and does not create or alter a `lease_contracts` row, financial assessment, bill, payment or issued document. Repeating the action reads the latest recorded values.

The existing formal draft, frozen assessment, approved template, visual review, approval and issuance path remains authoritative. Its integrity and legal gates are not relaxed. Staff can move to it after the necessary information and authorizations are recorded. This separation is necessary because the formal lease table requires real dates and DECIMAL rental amounts; storing blanks there would invent legal or financial facts or require a risky schema change. The user explicitly chose an unissued working copy on 27 November.

## Workflow

Add a visible working-copy entry from the contract registry and draft page. The selection page accepts a tenant or explicit assignment, optional lease dates, and uses the current database for available identity and selected-stall details. It names missing information in a dismissible warning panel with optional links to the tenant profile. The POST creates a private temporary prepared copy of the checksum-pinned official v04 source, replaces all variable placeholders with recorded values or blank text, audits the attempt/result without personal details, and streams DOCX for Word preview and printing. When a configured local converter is available, offer an inline PDF preview. The temporary copy is removed after streaming. A repeated request must not modify an existing original; the UI guards accidental double submission and restores the action state.

## Mapping and controls

The saved assessment is the only authoritative source for rent and frozen rental basis. No assessment means blank rent, never `0`. The current selected stall may supply code/area when no assessment exists; do not silently choose one of several assignments. Contract dates are blank unless explicitly supplied for this working copy. An unsupported civil status leaves both source checkboxes blank. Missing lessor identity/name remains blank. Actual recorded zero remains `0`. Every supplied nonblank value still passes UTF-8, control-character, placeholder-injection and length guards. No unresolved `${...}` token may remain. All non-document ZIP parts and legal text remain unchanged.

Authentication, active-account middleware, `contracts.generate` plus download/print permission, CSRF, target ownership, pinned source checksum, private storage and output cleanup remain required. Missing/corrupt source, unauthorized access, invalid target and file failures remain hard errors. Warnings are advisory and never authorize approval or issuance.

## Verification

Use disposable SQLite for feature tests and fictional document fixtures. Cover complete and sparse tenants, no assessment, no dates, unknown civil status, multiple assignments, actual zero, absent signatory, repeated generation, changed data on later generation, generated DOCX structure, optional PDF behavior, authorization, cross-tenant assignment rejection, source corruption and formal workflow regression. Browser checks cover responsive warning/action layout and keyboard use. Native PHP 7.4, MySQL, Word layout and operator legal review remain separately gated.
