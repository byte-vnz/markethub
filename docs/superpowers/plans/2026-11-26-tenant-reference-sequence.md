# Tenant reference sequence implementation

1. Inspect current UUID reference generation, tenant entry points, existing uniqueness, and reference consumers. Preserve all existing tenant references and relationships.
2. Add a forward-only daily sequence table with a migration that reads existing formatted references and records each day's highest valid number. Leave tenant rows untouched.
3. Allocate under a transaction and date-row lock using the Manila calendar day; guard initial row races, uniqueness and the 9999 ceiling. Connect Tenant model creation, registration and fictional demo creation to the service. Block user edits and preserve saved references.
4. Update forms, operator audit/rollout guidance and manuals. Test only disposable databases. Native MySQL parallel-lock verification and live migration remain operator gates.
