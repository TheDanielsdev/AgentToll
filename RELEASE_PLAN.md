# AgentToll â€” Release Plan

## Architecture & Scope Decisions
- **x402-first:** Base / EVM USDC via x402 v2 is the primary production payment rail.
- **L402 is EXPERIMENTAL:** Gated behind `AGENTTOLL_EXPERIMENTAL` (not a P0 blocker); never emits an L402 challenge unless `AGENTTOLL_EXPERIMENTAL` is true and a real HTTPS invoice provider is configured.
- **Settle-before-serve:** Payment proofs are verified and settled on-chain via the facilitator before serving `200 OK` + content + `PAYMENT-RESPONSE`.
- **Dedicated Payments Ledger:** Uncapped `{prefix}agenttoll_payments` table with `UNIQUE(proof_hash)` for atomic reserve-before-settle concurrency safety.

---

## Milestone 0.3.0-beta â€” Testnet Beta

### Completed
- [x] Spec-compliant 402 headers (`PAYMENT-REQUIRED`) and settlement receipts (`PAYMENT-RESPONSE`).
- [x] Direct payment on resource requests (`PAYMENT-SIGNATURE` header) for unmodified x402 v2 clients.
- [x] Base Sepolia (`eip155:84532`) e2e test with unmodified `@x402/fetch` + `@x402/evm` (`x402.org` + `PayAI` presets).
- [x] `readme.txt` with external service disclosures and `wp_add_privacy_policy_content()`.
- [x] Monitor-only default (`mode = 'monitor'`) + dev-only mock gating (`AGENTTOLL_ALLOW_MOCK && WP_DEBUG`).
- [x] Dedicated `{prefix}agenttoll_payments` ledger with atomic reserve-before-settle, idempotent re-delivery, `pending` cron reconciliation, versioned `dbDelta` migration, and CSV export.
- [x] Strict exact decimal money math (reject `>6` decimals, negatives, and prices `>100`).
- [x] Gate L402 behind `AGENTTOLL_EXPERIMENTAL` and remove from primary README feature claims.
- [x] Settings validation: EIP-55 `payTo` checksum + zero-address rejection, HTTPS-only facilitator via `wp_safe_remote_post()`, hard `AGENTTOLL_ENABLE_MAINNET` lock, per-network asset config.
- [x] Facilitator presets (`x402.org`, `PayAI`, `Circle`, `Coinbase CDP`, `Custom URL`), `/supported` capability check, Circle pending/status polling, and CDP per-request JWT signing.
- [x] Housekeeping: `.distignore`, `SECURITY.md`, `CHANGELOG.md`, `.github/workflows/ci.yml` (PHP 8.1â€“8.3, PHPCS WPCS, PHPStan, Plugin Check).

---

## Milestone 0.9.0 â€” Release Candidate
1. Choose primary mainnet facilitator (`PayAI` vs `Circle` vs `Coinbase CDP`) and run small-value Base mainnet smoke test.
2. Remove `AGENTTOLL_ENABLE_MAINNET` lock after maintainer mainnet smoke test passes.
3. Page-cache & Cloudflare `Server-Timing` benchmark verification.

## Milestone 1.0.0 â€” General Availability
1. Optional automatic facilitator failover (roadmap).
2. Release zip artifact built from `.distignore` and published to WordPress.org.
