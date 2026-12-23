# AgentToll v0.3.2-beta - Release Notes (Testnet Beta)

> **Status: Testnet Beta (Base Sepolia only).** Mainnet enforcement is **locked** behind `AGENTTOLL_ENABLE_MAINNET` in `wp-config.php` until `0.9.0`. Fresh installs default to **Monitor-only** mode (logs AI crawlers without returning `402`).

## Fixed & Added since 0.3.1-beta
- **Encoding fix:** Replaced UTF-8 mojibake across admin UI and docs, switched log post-title truncation to multibyte-safe `truncate_text()` with a proper UTF-8 ellipsis (`…`), and added a CI `mojibake-check` job.
- **Legacy settings collapsed:** Reworded adapter help text for the standard `x402 v2` flow and moved `/verify` endpoint, `single_use_tokens`, `token_ttl`, and secret signing key into a collapsed `<details>` Advanced section.
- **L402 hidden:** Hidden the L402 invoice URL field and L402 wording in the admin UI unless `AGENTTOLL_EXPERIMENTAL` is defined.
- **Reconcile tools:** Added a **Reconcile pending now** admin button, `wp agenttoll reconcile` WP-CLI command, pending count / oldest-age display, and a warning when the oldest pending row is over 10 minutes old (explaining WP-Cron traffic dependency).
- **Log labels:** Added a `mode` column to `{prefix}agenttoll_logs`, labeled Monitor-only rows `Observed (no 402 sent)` and Enforce blocks `402 sent`, and aligned the totals line with displayed row statuses.
- **Safe-enforce warning:** Added a persistent warning when enforcing on a testnet network ("Real crawlers cannot pay testnet tokens, so enforcing will simply block them. Use this on a staging site.") and required an explicit confirmation checkbox to save Enforce on testnet.
- **Crawler categories:** Grouped AI crawlers into `training`, `search`, `fetcher`, and `unclassified` with per-category toggles and official vendor documentation in `docs/crawler-categories.md`.

## Release Artifact
- **File:** `agenttoll-0.3.2-beta.zip` (14 files under `agenttoll/`)
- **SHA-256:** `FILLED_AFTER_CI` (published from CI `agenttoll-release-zip` artifact `SHA256SUMS`)

## What Is Verified (Base Sepolia `eip155:84532`)
- **x402.org Facilitator (`https://x402.org/facilitator`):**
  - Single payment (`402` -> `200` + `PAYMENT-RESPONSE` -> idempotent `200`): [`0x7c399f1d14ca81a9b33de7847e09d07a7fa4329f3ba9e728fe6cf8838de5ef73`](https://sepolia.basescan.org/tx/0x7c399f1d14ca81a9b33de7847e09d07a7fa4329f3ba9e728fe6cf8838de5ef73)
  - 10-way concurrent duplicate + 5-way different-resource reuse (`1` settled ledger row): [`0x47bdc239ae3130b887189ddd9267c4f25cfd52294394820396c6f81491ba25dd`](https://sepolia.basescan.org/tx/0x47bdc239ae3130b887189ddd9267c4f25cfd52294394820396c6f81491ba25dd)
- **PayAI Network (`https://facilitator.payai.network`):**
  - Free-tier single payment: [`0xa44198042227c782c559f3c723c23dc6dbab0720b477ed8f7d94f1eefb8e5817`](https://sepolia.basescan.org/tx/0xa44198042227c782c559f3c723c23dc6dbab0720b477ed8f7d94f1eefb8e5817)
  - Free-tier 10-way concurrent duplicate + 5-way different-resource reuse (`1` settled ledger row): [`0xeccb9d5d908d9b00dad5ce616600f2fa56ced39210d477ef8ef93a1c48859158`](https://sepolia.basescan.org/tx/0xeccb9d5d908d9b00dad5ce616600f2fa56ced39210d477ef8ef93a1c48859158)
  - Authenticated (`payai_jwt`) single payment: [`0x2e07e4ce1857431e39e53d300254d6c1f3f99da9076f634aa855c6449c121caa`](https://sepolia.basescan.org/tx/0x2e07e4ce1857431e39e53d300254d6c1f3f99da9076f634aa855c6449c121caa)
  - Authenticated (`payai_jwt`) 10-way concurrent duplicate (`[1 x 200, 9 x 409]`): [`0x8b2672a10865e04d82289833a50f8213bdd29b5cdf6b67f56fe6311fadb928d1`](https://sepolia.basescan.org/tx/0x8b2672a10865e04d82289833a50f8213bdd29b5cdf6b67f56fe6311fadb928d1)
- **Circle Facilitator Service (`https://api.circle.com/v1/facilitator/x402`):**
  - Single payment: [`0xc62ebb549de9733367a7c1fc4b3f504d704bd2b066345c5651a05e19a9ce0b26`](https://sepolia.basescan.org/tx/0xc62ebb549de9733367a7c1fc4b3f504d704bd2b066345c5651a05e19a9ce0b26)
  - 10-way concurrent duplicate (`[1 x 200, 9 x 409]` with `Retry-After: 2`, no `PAYMENT-REQUIRED`) + 5-way different-resource (`[5 x 402]`): [`0xb005c6790321412614fd09fafb185519db7ae49986c88acac1771d205eb8299a`](https://sepolia.basescan.org/tx/0xb005c6790321412614fd09fafb185519db7ae49986c88acac1771d205eb8299a)

## What Is NOT Verified
- **Coinbase CDP live settlement** (unreachable from maintainer's network; Ed25519/ES256 JWT signing verified via unit tests only).
- **Page caches & CDN compatibility** (WP Rocket, LiteSpeed, W3TC, Cloudflare).
- **Base Mainnet (`eip155:8453`) real-money transactions** (locked behind `AGENTTOLL_ENABLE_MAINNET`).
- **L402 Lightning settlement** (experimental behind `AGENTTOLL_EXPERIMENTAL`; not a release blocker).

## Upgrading from v0.2.0
- **Plugin rename (`agenttoll-wp` -> `agenttoll`):** The plugin display name is now **AgentToll** (slug `agenttoll`, main file `agenttoll.php`, text domain `agenttoll`). Activating `agenttoll` automatically deactivates the legacy `agenttoll-wp` plugin entry without fatal errors.
- **Database schema upgrade:** `maybe_upgrade()` automatically adds `{prefix}agenttoll_payments`, updates `{prefix}agenttoll_logs` (including the `mode` column), and purges any legacy `l402_api_key` stored in `agenttoll_settings`.
