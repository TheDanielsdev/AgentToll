# AgentToll WP — Production-Readiness Audit (v0.3.0-beta)

**Verdict: `PRODUCTION READY FOR TESTNET BETA: YES` / `PRODUCTION READY FOR MAINNET: NO (locked behind AGENTTOLL_ENABLE_MAINNET until 0.9.0)`**

---

## Package Status Summary (0.3.0-beta)

| Package | Status | Evidence |
|---|---|---|
| **0. Reconcile state** | **DONE** | `git status`, `git diff --stat`, `git remote -v` (`TheDanielsdev/AgentToll.git`), `php -l` (11 PHP files, 0 errors), `php tests/run.php` (`144/144`). |
| **1. Facilitator research** | **DONE** | Probed `https://x402.org/facilitator/supported` and `https://facilitator.payai.network/supported` (HTTP 200); documented Circle (`status/{paymentId}`, `retryAfterMs`, Base reorg risk) & CDP JWT auth in `docs/mainnet-facilitator.md`. |
| **2. Presets & capability check** | **DONE** | Added `x402_org` (testnet-only), `payai`, `circle`, `cdp`, `custom` presets; `/supported` check on save and via "Test facilitator" button; fail-closed on mismatch. |
| **3. PayAI live Base Sepolia e2e** | **DONE** | Passed live against `https://facilitator.payai.network` on `eip155:84532` in Docker WordPress + MySQL (see Package 9). |
| **4. Circle preset (API-key mode)** | **PARTIAL** | Implemented `AGENTTOLL_CIRCLE_API_KEY`, `settlement_pending` + `GET /status/{paymentId}` (`retryAfterMs`) cron polling, and unit tests (`tests/run.php`). Live Circle test **UNVERIFIED** (requires maintainer's `AGENTTOLL_CIRCLE_API_KEY`). |
| **5. Coinbase CDP JWT auth** | **PARTIAL** | Implemented per-request Ed25519/ES256 JWT signing (`AGENTTOLL_CDP_API_KEY_ID` / `AGENTTOLL_CDP_API_KEY_SECRET`, 120s TTL, method/host/path scoped) + unit tests (`tests/test-cdp-jwt.php`: `11/11`). Live CDP test **UNVERIFIED** (network unreachable from maintainer's network). |
| **6. Header hygiene, TTL & fail-open** | **DONE** | Short default idempotent TTL (`300s`), `Cache-Control: private, no-store`, raw proofs/keys/JWTs never logged, `OPTIONS`/system bypasses + `Throwable` fail-open guard tested in `tests/run.php`. |
| **7. Pre-push secret scan** | **DONE** | `git log --all --full-history -- .env*` empty; `git check-ignore -v .env.test` confirmed; `git log -p --all` scan clean (`0` matches). |
| **8. Disclosures & docs** | **DONE** | Updated `readme.txt`, `wp_add_privacy_policy_content()`, `docs/mainnet-facilitator.md`, `RELEASE_PLAN.md` (deduplicated), `README.md`, `CHANGELOG.md`. |
| **9. Docker MySQL concurrency & hygiene** | **DONE** | Docker WP + MySQL e2e passed on `x402.org` (single tx `0x7c399f1d...`, 10+5 concurrent `[1x200, 9x402]` + `[5x402]` tx `0x47bdc239...`, 1 settled MySQL row) and `PayAI` (single tx `0xa4419804...`, 10+5 concurrent `[1x200, 9x402]` + `[5x402]` tx `0xeccb9d5d...`, 1 settled MySQL row); `/settle` call-count invariant (`1` call across 10+5 concurrent calls) verified in `tests/run.php` (`147/147`); direct MySQL tests (`10`-way parallel `acquire()` -> `reserved=1, conflict=9, rows=1`, expired `reserved` reclaim, `pending` cron reconciliation) passed; `.distignore` + `scripts/build-release.{ps1,sh}` verified clean zip (`15` files); `gitleaks` added to `.github/workflows/ci.yml`. |

---

## Still `UNVERIFIED`
1. **Live Circle API-key settlement**: Requires `AGENTTOLL_CIRCLE_API_KEY` in `wp-config.php`.
2. **Live Coinbase CDP settlement**: Unreachable from maintainer's network.
3. **CI remote run**: `.github/workflows/ci.yml` (PHPCS WPCS, PHPStan, WordPress Plugin Check, gitleaks) not yet triggered on GitHub.
4. **Page caches & CDN**: WP Rocket, LiteSpeed, W3TC, Cloudflare benchmarks.
5. **Base Mainnet small-value smoke test**: Locked behind `AGENTTOLL_ENABLE_MAINNET` until `0.9.0`.
