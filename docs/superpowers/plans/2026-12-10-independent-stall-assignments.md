# Independent stall assignments

Use the existing occupancy, assessment, agreement, bill and payment allocation records. The unique active stall key is per stall, not per tenant or business. Existing bills already identify their assignment and allocations identify their bill. This change does not need a migration or backfill.

1. Extend the assignment entry point to accept a list of distinct stalls for one existing business. Reuse the locked single-assignment service in one outer transaction, in stall ID order. Keep the single-stall request compatible.
2. Show per-stall previews with the existing rate calculator and add a searchable checkbox list. Route authorized rate changes through the existing assignment-specific override workflow.
3. Scope billing history, payment selection and payment history to the chosen assignment. Keep explicit bill allocations and preserve legacy receipts spanning several stalls.
4. Show current stall details, other occupied stalls, and tenant totals computed from posted bills and effective allocations. Keep initial daily rent, current monthly quotes and fixed intervals clearly labeled.
5. Add occupancy and collection metrics at their natural grain, then test the complete lifecycle on disposable databases and rebuild the Help documentation.
