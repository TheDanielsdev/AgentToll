# AgentToll v0.3.1-beta — Release Notes (Testnet Beta)

> **Status: Testnet Beta (Base Sepolia only).** Mainnet enforcement is **locked** behind `AGENTTOLL_ENABLE_MAINNET` in `wp-config.php` until `0.9.0`. Fresh installs default to **Monitor-only** mode (logs AI crawlers without returning `402`).

## Fixed since 0.3.0-beta
- **Windows zip path bug:** `scripts/build-release.ps1` now emits forward-slash (`/`) ZIP entry paths so Linux WordPress / WP-CLI extracts `agenttoll/` cleanly.
- **v0.2.0-to-v0.3 activation crash:** Added a legacy `agenttoll-wp` conflict guard in `agenttoll.php` that auto-deactivates `agenttoll-wp/agenttoll-wp.php` and prevents constant/class redeclaration fatals.
- **Upgrade safety:** Upgrading from `v0.2.0` with `adapter=mock`, `mode=enforce`, or missing `mode`/`payTo` resets to `mode = 'monitor'`, never enforces `mock` in production, and never enforces without a valid `payTo` address.
- **PayAI JWT format:** Updated `sign_payai_jwt()` for `payai_sk_` base64url PKCS#8 Ed25519 keys (`iss: payai-merchant`, `iat`, `exp`, `jti` UUID), verified live on Base Sepolia.
- **Ledger-retained-on-uninstall option:** Added `delete_ledger_on_uninstall` (off by default) so `{prefix}agenttoll_payments` is preserved for audit records unless explicitly opted in.

## Release Artifact
- **File:** `agenttoll-0.3.1-beta.zip` (15 files under `agenttoll/`)
- **SHA-256:** `98309528AB442F85A2F8FA58D1413EE62BB49DEAA44D99B9EA866981AC3FA10F`

## What Is Verified (Base Sepolia `eip155:84532`)
- **x402.org Facilitator (`https://x402.org/facilitator`):**
  - Single payment (`402` → `200` + `PAYMENT-RESPONSE` → idempotent `200`): [`0x7c399f1d14ca81a9b33de7847e09d07a7fa4329f3ba9e728fe6cf8838de5ef73`](https://sepolia.basescan.org/tx/0x7c399f1d14ca81a9b33de7847e09d07a7fa4329f3ba9e728fe6cf8838de5ef73)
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
- **Plugin rename (`agenttoll-wp` → `agenttoll`):** The plugin display name is now **AgentToll** (slug `agenttoll`, main file `agenttoll.php`, text domain `agenttoll`) to comply with WordPress.org naming guidelines. Internal `AgentToll_` / `agenttoll_` prefixes, `agenttoll_settings` options, and database table names are unchanged. If upgrading from a `v0.2.0` GitHub install (`wp-content/plugins/agenttoll-wp/`), activating `agenttoll` automatically deactivates the legacy `agenttoll-wp` plugin entry without fatal errors; you may then delete the old `agenttoll-wp` folder.
- **Database schema upgrade:** `maybe_upgrade()` automatically adds `{prefix}agenttoll_payments` (uncapped payments ledger with `UNIQUE(proof_hash)`), updates `{prefix}agenttoll_logs`, and purges any legacy `l402_api_key` stored in `agenttoll_settings`.
