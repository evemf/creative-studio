# Office specialists: first improvement tranche

- A clone of a bound office specialist creates a new agent and independent immutable initial configuration in the same transaction. Platform administration is required for this operation. Existing empty office seats can still be duplicated. Memory, historical runs and exclusive campaign binding are not copied.
- Stage assignment uses compatible active specialist configurations and execution resolves the assigned specialist; a changed binding is reconciled at execution. The exclusive primary stage binding is retained. Identical current configuration hashes are required for interchangeable workers.
- The office profile displays active records and refreshes them while the profile is open. The desk displays the task, not just the brand. No generated progress percentage is shown.
- Scope deliberately excludes worker-pool deployment changes, asynchronous fan-out delegation, avatar art, and production rollout. Existing provider budgets and authorization are unchanged.
- Added integration assertions for authorization, rollback, independent specialist, identical configuration, direct execution queue and campaign specialist resolution. Not executed in the authenticated deployment or a local disposable database in this review.
