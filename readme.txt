=== AgentToll ===
Contributors: agenttoll
Tags: ai, crawler, http-402, x402, llms-txt
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.3.2-beta
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

HTTP 402 micropayment middleware for WordPress. Detects AI crawlers, answers with HTTP 402, and serves posts after verified x402 payment.

== Description ==

AgentToll lets WordPress publishers monitor and meter AI crawler traffic using open standards (`HTTP 402 Payment Required`, `x402 v2`, and `llms.txt`).

* Fresh installs default to **Monitor-only** mode (logs AI crawlers without returning `402`).
* Supports **x402 v2** (`PAYMENT-REQUIRED` / `PAYMENT-SIGNATURE` / `PAYMENT-RESPONSE`) with configurable facilitator presets.
* Human readers, logged-in users, WP-CLI, cron, AJAX, and traditional search indexers (`Googlebot`, `Bingbot`) pass through untouched.

== External Services ==

When **Enforce** mode is enabled, AgentToll transmits payment authorization payloads (`PAYMENT-SIGNATURE`), `payTo` address, `resource` identifier, and `amount` to the external x402 facilitator you select in **Settings -> AgentToll**:

* **x402.org (Testnet only):** `https://x402.org/facilitator` — <https://x402.org> (no separate privacy/terms URL published)
* **PayAI Network:** `https://facilitator.payai.network` — Terms: <https://payai.network/terms-of-service>, Privacy: <https://payai.network/privacy-policy>
* **Circle Facilitator Service:** `https://api.circle.com/v1/facilitator/x402` — Terms: <https://www.circle.com/legal/terms>, Privacy: <https://www.circle.com/legal/privacy-policy>
* **Coinbase CDP:** `https://api.cdp.coinbase.com/platform/v2/x402` — Terms: <https://www.coinbase.com/legal/cloud/terms-of-service>, Privacy: <https://www.coinbase.com/legal/privacy>
* **Custom URL:** Any HTTPS facilitator URL you explicitly configure.

Raw `PAYMENT-SIGNATURE` payloads, API keys, and JWTs are never stored in the database or logged.

== Uninstall ==

Deleting AgentToll from WordPress removes all plugin options (`agenttoll_settings`, `agenttoll_db_version`, facilitator status caches), clears scheduled cron hooks, and drops the capped crawler access log table (`{prefix}agenttoll_logs`). The payments ledger table (`{prefix}agenttoll_payments`) is retained by default for audit records unless you enable **Delete payments ledger table on plugin uninstall** in **Settings -> AgentToll**.

== Changelog ==

= 0.3.2-beta =
* Fixed UTF-8 mojibake across admin UI and docs, added multibyte-safe log title truncation with UTF-8 ellipsis, and added a CI mojibake check.
* Reworded settings for standard x402 v2 flow and moved legacy `/verify` HMAC token settings into a collapsed Advanced section.
* Hidden L402 settings and wording unless `AGENTTOLL_EXPERIMENTAL` is defined.
* Added pending payment reconciliation tools (`Reconcile pending now` button, `wp agenttoll reconcile`, oldest-pending age display, and >10-minute WP-Cron warning).
* Fixed log status labels (`Observed (no 402 sent)` vs `402 sent` vs `200 Paid`), added a Mode column, and aligned totals with displayed rows.
* Added safe-enforce warning and explicit confirmation checkbox before enabling Enforce on a testnet network.
* Grouped AI crawlers into verified categories (`training`, `search`, `fetcher`, `unclassified`) with per-category toggles.

= 0.3.1-beta =
* Fixed Windows release zip path separators (`\`) so `wp plugin install` extracts cleanly on Linux.
* Added legacy `agenttoll-wp` conflict guard to auto-deactivate `v0.2.0` on activation without fatal errors.
* Hardened upgrade safety: upgrades from `v0.2.0` with `adapter=mock` or missing `payTo` reset to Monitor-only mode.
* Updated PayAI Ed25519 JWT format (`payai_sk_` prefix + `iss=payai-merchant` + `jti`) and added opt-in ledger deletion on uninstall.

= 0.3.0-beta =
* Monitor-only default on fresh installs; dev-only `mock` adapter gating; hard mainnet lock (`AGENTTOLL_ENABLE_MAINNET`).
* Full x402 v2 direct header flow (`PAYMENT-REQUIRED`, `PAYMENT-SIGNATURE`, `PAYMENT-RESPONSE`) and facilitator `/verify` + `/settle`.
* Dedicated `{prefix}agenttoll_payments` ledger with atomic reserve-before-settle, idempotent same-resource re-delivery, and WP-Cron pending reconciliation.
* Facilitator presets (`x402.org`, `PayAI`, `Circle`, `Coinbase CDP`, `Custom URL`) with `/supported` capability verification.
* L402 gated as experimental behind `AGENTTOLL_EXPERIMENTAL`.

== Frequently Asked Questions ==

= How do I use AgentToll behind Cloudflare or another CDN? =

Edge rules (Cloudflare AI Crawl Control, WAF, Bot Fight Mode) run before WordPress and take precedence: to charge a crawler in AgentToll, allow it at the edge and bypass page caching for its User-Agent (UNVERIFIED). Enable the **Cloudflare** trusted-proxy preset in **Settings -> AgentToll** so rate limiting and search-bot verification read `CF-Connecting-IP` only when `REMOTE_ADDR` is a published Cloudflare IP; untrusted proxy headers fail open (`unverifiable`) for Googlebot/Bingbot. Cloudflare also offers its own AI Crawl Control and Pay Per Crawl (<https://developers.cloudflare.com/ai-crawl-control/>).

= How do I prevent page caches or CDNs from bypassing AgentToll? =

UNVERIFIED guidance (not live-tested against each vendor): exclude AI crawler User-Agents (`GPTBot`, `ClaudeBot`, `PerplexityBot`, `CCBot`, `Bytespider`, `Amazonbot`, `anthropic-ai`) from full-page caching in LiteSpeed Cache (Do Not Cache User Agents), WP Rocket (Never Cache User Agent(s)), W3 Total Cache (Rejected user agents), or Cloudflare Cache Rules (Bypass cache). Then run `curl -i -A "GPTBot/1.0" https://yoursite.example/your-post/` (expect `402`) and `curl -i -A "Mozilla/5.0" https://yoursite.example/your-post/` (expect `200`).
