# RunPod: rechargeable prepaid balance

RunPod's existing cap amount becomes a UTC calendar-month budget (no amount is increased). Historical grant spending remains recorded; settled operations and unmatched charges count in the relevant period, and all open reservations carry over. Existing grants are still scoped, finite and expiring. No grants are created or approved by this migration.

The normal worker refreshes the prepaid balance at most every 15 minutes while no local jobs are reserved/submitted/uncertain and RunPod explicitly reports zero active spend (missing rate evidence is not treated as zero). This is a read-only API call; it never recharges, expands a cap or renews the operator's 30-day no-autorecharge attestation. The 24-hour balance freshness requirement remains.

In Spend → Autorizaciones, use a shared RunPod wildcard grant per payer and tenant, rather than one per endpoint. Explicitly approve the sample quote, total and per-request caps. The approved envelope may exceed the current prepaid balance, but no request can exceed the remaining monthly account budget, grant, verified prepaid funds or CostEngine budget. The registered verified tariff is still required for each model.

If dev and production share the same RunPod account, their local budgets are **not** a distributed account-wide ledger: configure only one billable environment or use separate provider accounts. Do not copy grants or activate paid workers in both environments without an explicit allocation.
