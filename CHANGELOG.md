# Changelog

All notable changes to AgentToll are documented in this file.

## [0.3.2-beta] - Testnet Beta
### Fixed & Added since 0.3.1-beta
- **Encoding fix:** Replaced UTF-8 mojibake in admin UI and docs, switched log post-title truncation to multibyte-safe `truncate_text()` with UTF-8 ellipsis (`…`), and added a CI `mojibake-check` job.
- **Legacy settings collapsed:** Reworded adapter help text for standard `x402 v2` (`PAYMENT-REQUIRED` / `PAYMENT-SIGNATURE` / `PAYMENT-RESPONSE`) and moved `/verify`, `single_use_tokens`, `token_ttl`, and secret signing key into a collapsed `<details>` Advanced section.
- **L402 hidden:** Hidden the L402 invoice URL field and L402 wording in admin unless `AGENTTOLL_EXPERIMENTAL` is defined.
- **Reconcile tools:** Added `Reconcile pending now` admin button, `wp agenttoll reconcile` WP-CLI command, pending count/oldest-age display, and >10-minute WP-Cron warning notice.
- **Log labels & mode:** Added a `mode` column to `{prefix}agenttoll_logs`, labeled monitor rows `Observed (no 402 sent)` and enforce blocks `402 sent`, and aligned the totals line with displayed row statuses.
- **Safe enforce:** Added persistent warning ("Real crawlers cannot pay testnet tokens, so enforcing will simply block them. Use this on a staging site.") and explicit confirmation checkbox to save Enforce on testnet.
- **Crawler categories:** Grouped AI crawlers into `training`, `search`, `fetcher`, and `unclassified` with per-category toggles and official vendor documentation in `docs/crawler-categories.md`.

## [0.3.1-beta] — Testnet Beta
### Fixed since 0.3.0-beta
- **Windows zip path fix:** `scripts/build-release.ps1` now writes forward-slash (`/`) ZIP entry paths so Linux WordPress / WP-CLI extracts `agenttoll/` cleanly.
- **v0.2.0-to-v0.3 activation crash fix:** Added a legacy `agenttoll-wp` conflict guard in `agenttoll.php` that auto-deactivates `agenttoll-wp/agenttoll-wp.php` and avoids constant/class redeclaration fatals.
- **Upgrade safety:** Upgrading from `v0.2.0` (including `adapter=mock`, `mode=enforce`, or missing `mode`/`payTo`) resets to `mode = 'monitor'`, never enforces `mock` in production, and never enforces without a valid `payTo` address.
- **PayAI JWT format:** Updated `sign_payai_jwt()` for `payai_sk_` base64url PKCS#8 Ed25519 secrets (`iss: payai-merchant`, `iat`, `exp`, `jti` UUID), verified live on Base Sepolia.
- **Uninstall ledger option:** Added `delete_ledger_on_uninstall` (off by default) so `{prefix}agenttoll_payments` is retained for audit records unless explicitly opted in.

## [0.3.0-beta] — Testnet Beta
### Security & P0 Fixes
- **Plugin rename (`AgentToll`, slug `agenttoll`):** Renamed from "AgentToll WP" (`agenttoll-wp`) to **AgentToll** (`agenttoll`, main file `agenttoll.php`, text domain `agenttoll`) to comply with WordPress.org plugin-naming guidelines; no existing install base (`v0.2.0` was published only on GitHub). Internal `AgentToll_` / `agenttoll_` prefixes and database tables are unchanged.
- **In-flight duplicate handling:** Concurrent `PAYMENT-SIGNATURE` requests for an already `reserved` or `pending` payment return `409 Conflict` with `Retry-After: 2`, `Cache-Control: private, no-store`, and no `PAYMENT-REQUIRED` header.
- **Monitor-only default:** Fresh installs default to `mode = 'monitor'` (logs AI crawlers without returning `402` or minting tokens) until a real adapter is configured and switched to `enforce`.
- **Dev-only mock:** `AgentToll_Mock_Adapter` is no longer registered or selectable in production; it requires both `WP_DEBUG` and `AGENTTOLL_ALLOW_MOCK` to be `true`, with persistent admin notices in `monitor` or `mock` mode.
- **Anti-replay proof store:** Enforced one verified payment -> one token (`409 agenttoll_proof_reused` on proof replay).
- **x402 hardening:** Exact string/integer `price_micro()` (no float multiplication), facilitator `/verify` + `/settle` calls, `testnet`/`mainnet` environment switch, and fail-closed error handling.
- **Dedicated Payments Ledger:** Added uncapped `{prefix}agenttoll_payments` table with `UNIQUE(proof_hash)`, atomic reserve-before-settle concurrency locking, versioned `dbDelta` upgrade, and CSV export.
- **Exact decimal math & validation:** Strict 6-decimal atomic parsing (`parse_price_micro()`), EIP-55 `payTo` checksum + zero-address rejection, HTTPS-only facilitator calls via `wp_safe_remote_post()` (8s timeout, no redirects), explicit mainnet confirmation, and `wp-config.php` secret constants (`AGENTTOLL_SECRET_KEY`, `AGENTTOLL_L402_API_KEY`).
- **L402 experimental:** Gated behind `AGENTTOLL_EXPERIMENTAL` and requires a configured HTTPS invoice provider.

## [0.2.0]
- Added pluggable settlement adapters (`mock`, `x402`, `l402`), built-in `/verify` rate limiting, per-post pricing meta box, CSV log export, WP-CLI commands, hardening options (feeds/search, empty UA, rDNS search-bot verification, single-use `jti`), and standalone PHP/Python test suites.

## [0.1.0]
- Initial HTTP 402 MVP with stateless HMAC-SHA256 tokens, `/llms.txt`, and mock settlement.
