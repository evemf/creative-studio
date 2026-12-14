# RunPod GPU pool safety (2026-12-14)

Previous generation: AMPERE_24 (0.75 USD/h), AMPERE_48 (1.22 USD/h), ADA_24 (1.34 USD/h), based on the RunPod console and https://www.runpod.io/pricing. These are reference floors, not an automatically verified account tariff. A three-pool endpoint needs at least 373 USD micros per GPU second (rounded upward). Unknown pools are not admitted. Keep 1 GPU/worker, 0 permanent workers, max 1 worker.

The existing batch tariff CLI --template proposes the maximum of the selected pools and any existing verified rate. It does not fill unverified startup, retries, storage, transfer or taxes. --preview/--apply check live GraphQL configuration and the full profile. SpendGuard synchronizes the model estimate when a verified tariff is saved.

Immediately before sending a job the RunPod client compares the current profile/quote to the reserved quote and reads the actual endpoint configuration. Insufficient tariff, unknown pools, scaling changes or unavailable configuration block the submission before /run. The guard cannot prevent a concurrent external configuration change after its read, so keep configuration stable during jobs. No changes to remote endpoints are made by this release.

Provider executionTime/delayTime alone cannot establish the bill; the local ledgers retain the full maximum until invoice reconciliation. No claim of actual GPU charge is made. Importing an invoice updates linked terminal voice/audio/neural job costs and CostEngine budgets idempotently. Existing grants and monthly caps remain unchanged.

Validation: offline tests exercise floor and remote configuration rejection. Voice and video transport fixtures provide GraphQL config without contacting RunPod. Real inference still requires a verified account-specific tariff and approved budget. No model is marked as verified by these tests.
