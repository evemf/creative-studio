# Paid Media Director

Creative Studio now has a Meta Ads specialist in the office, separate from the organic campaign pipeline. Use **Activate AI specialists** as a platform administrator to provision the director and other roles with the existing local Ollama model. Select the director in the office, choose a brand and request a campaign. The execution, child specialist delegations, results and human approval requests appear in the existing office/agent screens. A clone receives its own identity and configuration, not the source's history or memory. Existing worker limits and model cost controls are unchanged.

The director uses the brand's knowledge, creative library, approved preferences, observed organic performance and actual delegated deliverables. It prepares campaign briefs, audience hypotheses, creative variants, experiment plans, and integer-minor-unit budget proposals. A proposal is not an ad or authorization to spend. No remote ad creation, activation, optimization or budget edits are exposed. A human can approve learning notes in the existing agent workflow.

## Optional read-only Meta connection

The operator creates a Meta app and obtains an authorized account token with the relevant read access (e.g. ads_read); use Meta's required business authorization and app review. Configure privately in Coolify, never in the repository:

    STUDIO_META_ADS_ACCOUNTS={"<tenant-id>":{"<brand-id>":{"account_id":"act_<numeric-account-id>","token":"<read-only-token>","conversion_action":"purchase"}}}

Use the real numeric tenant/brand IDs; no fallback between tenants or brands. On non-Coolify installations the same nested mapping can be supplied as meta_ads_accounts in private config. Rotate credentials independently and use distinct least-privilege tokens. Do not copy credentials into prompts or screenshots. Missing mapping produces not_connected rather than fake metrics.

Insights use the configured Meta Graph API version, account currency, campaign level, last 7/30/90 days, up to 25 rows and an explicit conversion action. A partial response is labeled. Clicks are all clicks, not link clicks. Missing action data is unknown, not zero. ROAS is shown only for explicitly configured purchase events, with observed conversion value. No causal inference or extrapolation. Ads statistics and all delegation in that chain require local Ollama models (including fallbacks). Meta API availability and permission setup must be validated on the real authorized account.

## Validation

Run php tests/paid_media.php and the disposable database office integration suite. No live Meta calls are required by the automated tests. Real end-to-end account permission, paused campaign publishing, campaign-specific asset approval, API reconciliation and autonomous optimization with atomic spend controls are subsequent work. Do not enable spending until those are implemented and tested.

## Coordinated planning

The director can use delegate_team to queue two or three distinct local specialists in one transaction. Each child has its own execution and version; the parent resumes only when every child has reached a final state, preserving failed or blocked deliveries. The existing worker pool determines actual simultaneous execution; no extra worker or model replica is launched. The parallel slice permits only internal read tools (brand, knowledge, media metadata, budget); separate production requests retain the existing approvals. Cancelling the parent cancels its pending parallel children. The agent execution view shows their actual status and links. Activate or update the director template before using this tool.
