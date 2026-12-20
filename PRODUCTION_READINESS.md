# AgentToll â€” Production-Readiness Audit (v0.3.0-beta)

**Verdict: `PRODUCTION READY FOR TESTNET BETA: YES` / `PRODUCTION READY FOR MAINNET: NO (locked behind AGENTTOLL_ENABLE_MAINNET until 0.9.0)`**

---

## Package Status Summary (0.3.0-beta)

| Package | Status | Evidence |
|---|---|---|
| **0. Reconcile state** | **DONE** | `git status`, `git diff --stat`, `git remote -v` (`TheDanielsdev/AgentToll.git`), `php -l` (11 PHP files, 0 errors), `php tests/run.php` (`144/144`). |
| **1. Facilitator research** | **DONE** | Probed `https://x402.org/facilitator/supported` and `https://facilitator.payai.network/supported` (HTTP 200); documented Circle (`status/{paymentId}`, `retryAfterMs`, Base reorg risk) & CDP JWT auth in `docs/mainnet-facilitator.md`. |
| **2. Presets & capability check** | **DONE** | Added `x402_org` (testnet-only), `payai`, `circle`, `cdp`, `custom` presets; `/supported` check on save and via "Test facilitator" button; fail-closed on mismatch. |
| **3. PayAI live Base Sepolia e2e** | **DONE** | Passed live against `https://facilitator.payai.network` on `eip155:84532` in Docker WordPress + MySQL (see Package 9). |
| **4. Circle preset (API-key mode)** | **DONE** | Implemented `AGENTTOLL_CIRCLE_API_KEY`, `settlement_pending` + `GET /status/{paymentId}` (`retryAfterMs`) cron polling, and unit tests (`tests/run.php`). Live Base Sepolia e2e passed against `https://api.circle.com/v1/facilitator/x402` (single tx `0xc62ebb54...`, 10+5 concurrent `[1x200, 9x409]` + `[5x402]` tx `0xb005c679...`, 1 settled MySQL row). |
| **5. Coinbase CDP JWT auth** | **PARTIAL** | Implemented per-request Ed25519/ES256 JWT signing (`AGENTTOLL_CDP_API_KEY_ID` / `AGENTTOLL_CDP_API_KEY_SECRET`, 120s TTL, method/host/path scoped) + unit tests (`tests/test-cdp-jwt.php`: `11/11`). Live CDP test **UNVERIFIED** (network unreachable from maintainer's network). |
| **6. Header hygiene, TTL & fail-open** | **DONE** | Short default idempotent TTL (`300s`), `Cache-Control: private, no-store`, raw proofs/keys/JWTs never logged, `OPTIONS`/system bypasses + `Throwable` fail-open guard tested in `tests/run.php`. |
| **7. Pre-push secret scan** | **DONE** | `git log --all --full-history -- .env*` empty; `git check-ignore -v .env.test` confirmed; `git log -p --all` scan clean (`0` matches). |
| **8. Disclosures & docs** | **DONE** | Updated `readme.txt`, `wp_add_privacy_policy_content()`, `docs/mainnet-facilitator.md`, `RELEASE_PLAN.md` (deduplicated), `README.md`, `CHANGELOG.md`. |
| **9. Docker MySQL concurrency & hygiene** | **DONE** | Docker WP + MySQL e2e passed on `x402.org` (single tx `0x7c399f1d...`, 10+5 concurrent `[1x200, 9x402]` + `[5x402]` tx `0x47bdc239...`, 1 settled MySQL row) and `PayAI` (single tx `0xa4419804...`, 10+5 concurrent `[1x200, 9x402]` + `[5x402]` tx `0xeccb9d5d...`, 1 settled MySQL row); `/settle` call-count invariant (`1` call across 10+5 concurrent calls) verified in `tests/run.php` (`147/147`); direct MySQL tests (`10`-way parallel `acquire()` -> `reserved=1, conflict=9, rows=1`, expired `reserved` reclaim, `pending` cron reconciliation) passed; `.distignore` + `scripts/build-release.{ps1,sh}` verified clean zip (`15` files); `gitleaks` added to `.github/workflows/ci.yml`. |
| **10 & 11. Gitleaks triage, PayAI auth/pricing, Circle live e2e, CI & security hardening** | **DONE** | Added `.gitleaksignore` for triaged false positive (`3f2ab8f0...`), `permissions: contents: read` + `GITLEAKS_ENABLE_COMMENTS: false` in CI, full-history `gitleaks` clean (`0` leaks). Removed DB `l402_api_key` storage & purged on upgrade; verified privacy links; neutralised CSV formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`); confirmed `Tested up to: 7.2` against `api.wordpress.org/core/version-check/1.7/`; added PayAI Ed25519 JWT auth (`AGENTTOLL_PAYAI_API_KEY_ID` / `AGENTTOLL_PAYAI_API_KEY_SECRET`), `/free-credits` fail-closed + admin notice, and live `/pricing` fee % display; Circle Base Sepolia live e2e passed (`0xc62ebb54...` & `0xb005c679...`). |
| **12. Release readiness (zip, clean install, upgrade, uninstall, PayAI auth e2e)** | **DONE** | Built `agenttoll-0.3.0-beta.zip` (`15` files, SHA-256 `57D163612C060F0DF9D91D8EEE9A763F813F5632D5DF1C5E395280FDFF0E0315`); wrote `RELEASE_NOTES_0.3.0-beta.md`. Clean zip install in isolated WP (`WP_DEBUG=1`): 0 notices, `mode=monitor`, both tables created, settings render/save, invalid `payTo`/`http://`/mainnet rejected, Base Sepolia e2e passed (`0xab532b00...`, `0xc8c18b77...`). Upgrade from `v0.2.0` (`agenttoll-wp`): legacy `agenttoll-wp` auto-deactivated, `price=0.02` & logs preserved, `l402_api_key` purged, `wp_agenttoll_logs` + `wp_agenttoll_payments` upgraded (`0.3.0-beta.4`). Uninstall: default retains `wp_agenttoll_payments` (`2` rows) & removes options/`wp_agenttoll_logs`/cron; opt-in `delete_ledger_on_uninstall=1` drops `wp_agenttoll_payments`. Live PayAI `payai_jwt` Base Sepolia e2e passed (`0x2e07e4ce...`, `0x8b2672a1...`). |

---

## Still `UNVERIFIED`
1. **Live Coinbase CDP settlement**: Unreachable from maintainer's network.
2. **Page caches & CDN**: WP Rocket, LiteSpeed, W3TC, Cloudflare benchmarks.
3. **Base Mainnet small-value smoke test**: Locked behind `AGENTTOLL_ENABLE_MAINNET` until `0.9.0`.
