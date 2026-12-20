# Changelog

All notable changes to AgentToll are documented in this file.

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
