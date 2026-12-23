# AgentToll

**HTTP 402 micropayment middleware for WordPress.** Detects AI crawlers, blocks free scraping, and requires a payment token before serving post content, using open web standards (`HTTP 402 Payment Required` + `llms.txt`) instead of proprietary middlemen.

> **Status: v0.3.2-beta - Testnet Beta (Base Sepolia, x402-first).** Mainnet stays **locked** behind `AGENTTOLL_ENABLE_MAINNET` in `wp-config.php`; AgentToll is currently a beta plugin verified on Base Sepolia testnet only (no real-money mainnet claims). Fresh installs default to **Monitor-only** mode (logs AI crawlers, no `402` challenges) until you configure **x402** (Base Sepolia USDC) and switch to **Enforce**. The `mock` adapter is disabled in production and only available when both `WP_DEBUG` and `AGENTTOLL_ALLOW_MOCK` are `true`. See [PRODUCTION_READINESS.md](PRODUCTION_READINESS.md) and [Limitations](#limitations-read-before-deploying).

- License: GPL-2.0-or-later
- Requires: WordPress 6.0+, PHP 8.1+

## How it works

```
AI agent                          WordPress + AgentToll
   |  GET /post  (UA: GPTBot)              |
   | ------------------------------------> |  UA on blocklist, no token
   | <------------------------------------ |  402 + PAYMENT-REQUIRED + JSON terms
   |  GET /post  PAYMENT-SIGNATURE: ...    |
   | ------------------------------------> |  verify + settle via facilitator, serve
   | <------------------------------------ |  200 + content + PAYMENT-RESPONSE
```

Humans and non-listed bots (Googlebot, Bingbot) exit the interceptor after a header read and a short string scan.

### 402 challenge

```
HTTP/1.1 402 Payment Required
X-Payment-Required: true
X-Price-Amount: 0.005
X-Price-Currency: USD
X-Payment-Protocol: x402-mock
X-Payment-Endpoint: /wp-json/agenttoll/v1/verify
X-Payment-Resource: post:123        <- extra: what to ask the endpoint to unlock
Server-Timing: agenttoll;dur=0.4    <- plugin overhead in ms
```

The JSON body carries licensing terms, price, and payment instructions.

### Token (stateless HMAC-SHA256)

`base64url(claims) . base64url(HMAC_SHA256(payload, secret))`. Claims: `v, iss, iat, exp, res, amt, cur, jti`.
Verification checks signature (constant-time), expiry, **resource binding** (a token for post 5 won't unlock post 6) and **amount >= current price**. No database or network call is involved.

### What is covered

| Surface | Hook |
|---|---|
| Front-end single posts | `template_redirect` (priority 1) |
| `GET /wp-json/wp/v2/posts` and `/posts/{id}` | `rest_pre_dispatch` |
| `/llms.txt` | Served virtually (only if no real file/page exists) |

A paid REST *collection* request costs one default price per request (token resource `rest:wp/v2/posts`).

## Repository layout

```
agenttoll/
+-- agenttoll.php                  # Plugin header, bootstrap, activation
+-- uninstall.php                  # Removes option + log table (ledger optional)
+-- LICENSE                        # GPL-2.0-or-later full text
+-- includes/
|   +-- class-settings.php         # Option access, pricing, exemptions, REST base map
|   +-- class-settlement-adapter.php # Pluggable adapters (x402, experimental L402, dev mock)
|   +-- class-interceptor.php      # Crawler detection + HTTP 402 handler + /llms.txt
|   +-- class-payment-verifier.php # x402 /verify + /settle + HMAC token fallback
|   +-- class-payments.php         # Uncapped payments ledger + reserve/settle/reconcile
|   +-- class-logger.php           # Capped custom-table log (max 500 rows)
|   +-- class-admin.php            # Settings > AgentToll, meta box, CSV export, reconcile
|   +-- class-cli.php              # WP-CLI commands (status, logs, rotate-key, reconcile)
+-- tests/
|   +-- run.php                    # Standalone PHP unit & integration test suite
+-- client-sdk/
|   +-- test_agent.py              # 3-step AI agent simulator
|   +-- requirements.txt
+-- docker-compose.yml             # WordPress + MySQL + WP-CLI test stack
+-- .gitignore
+-- README.md
```

## Quick start: LocalWP

1. Create a site in LocalWP (PHP 8.1+).
2. Put this folder at `.../app/public/wp-content/plugins/agenttoll/` (or symlink it).
3. WP Admin -> **Plugins** -> activate **AgentToll**.
4. **Settings -> Permalinks** -> choose **Post name** (so `/wp-json/...` and the `Authorization` header pass through cleanly).
5. Publish a post, then **Settings -> AgentToll** to review the defaults.
6. Test:

```bash
curl -i -A "GPTBot/1.0" https://yoursite.local/hello-world/ -k      # -> 402 + headers
curl -i -A "Mozilla/5.0"  https://yoursite.local/hello-world/ -k    # -> 200 (human)

pip install -r client-sdk/requirements.txt
python client-sdk/test_agent.py https://yoursite.local/hello-world/ --insecure
```

## Quick start: Docker

```bash
docker compose up -d
# wait ~15s for first boot, then:
docker compose run --rm wpcli core install --url=http://localhost:8080 \
  --title="AgentToll Test" --admin_user=admin --admin_password=admin \
  --admin_email=admin@example.com --skip-email
docker compose run --rm wpcli rewrite structure '/%postname%/' --hard
docker compose run --rm wpcli plugin activate agenttoll
docker compose run --rm wpcli post create --post_title="Hello AI" \
  --post_content="This is the paid article body." --post_status=publish

python client-sdk/test_agent.py http://localhost:8080/hello-ai/
```

Admin UI: <http://localhost:8080/wp-admin> (`admin` / `admin`) -> Settings -> AgentToll.

REST variant: `python client-sdk/test_agent.py http://localhost:8080/wp-json/wp/v2/posts/1 --ua ClaudeBot/1.0`

## Verifying the < 15 ms target

Every 402 and paid response includes `Server-Timing: agenttoll;dur=<ms>`, measured from the start of the interceptor. The DB log write is deferred to `shutdown` (after `fastcgi_finish_request()` on PHP-FPM), so it stays off the response path. Expect well under 1 ms for human requests and low single-digit ms for the 402 path on typical hosting. Measure on your own stack.

### Concurrent duplicate `PAYMENT-SIGNATURE` handling

The current x402 v2 HTTP transport specification is silent on how a resource server should respond when parallel requests carry an identical `PAYMENT-SIGNATURE` while the first request is still settling. Returning a fresh `402` with `PAYMENT-REQUIRED` invites clients such as `@x402/fetch` (`if (response.status !== 402) return response;`) to sign and pay a second time. Instead, AgentToll returns `HTTP 409 Conflict` with `Retry-After: 2`, `Cache-Control: private, no-store`, and **no** `PAYMENT-REQUIRED` header while the `proof_hash` is `reserved` or `pending`. Once settled, same-resource retries within the idempotency TTL receive `200 OK` with the original `PAYMENT-RESPONSE` receipt; different-resource reuse is rejected with `402`.

## Customisation

| Need | How |
|---|---|
| Per-post price | Custom field `_agenttoll_price` |
| Exempt a post | Custom field `_agenttoll_exempt` = `1`, or filter `agenttoll_is_exempt` |
| Protect more post types | Filter `agenttoll_protected_post_types` |
| Dynamic pricing | Filter `agenttoll_price` (`$price, $post_id`) |
| **Plug in a real payment rail** | Use the built-in `x402` v2 adapter (Base Sepolia / Base mainnet USDC), or filter `agenttoll_verify_settlement` (`$settled, $request, $resource, $price, $currency`) |

## Limitations (read before deploying)

1. **Monitor-only by default; dev mock gated.** Fresh installs log AI crawlers without returning `402`. Switching to `Enforce` requires configuring `x402` (EIP-55 `payTo`, HTTPS facilitator `/verify` + `/settle`). `mock` is unavailable unless `WP_DEBUG` and `AGENTTOLL_ALLOW_MOCK` are both `true`. L402 is experimental behind `AGENTTOLL_EXPERIMENTAL`.
2. **User-Agent detection is advisory.** Any scraper can spoof its UA. Treat this as a policy signal for well-behaved crawlers (OpenAI, Anthropic, Perplexity etc. publish their UAs); enable reverse-DNS verification for claimed search bots and add WAF rules for hard enforcement.
3. **Bearer tokens vs. payment proofs.** Each verified payment proof can only be redeemed **once** for one Bearer token (`409 Conflict` on proof replay). Bearer tokens are valid for their short TTL unless **Single-use tokens** (`jti` tracking) is enabled.
4. **Rate limiting on `/verify`.** Built-in per-IP transient rate limiting (`rate_limit_rpm`, default `60/min`) protects `/verify`; add edge/WAF rate limiting behind reverse proxies.
5. **`Google-Extended` is a robots.txt control token, not a User-Agent Google sends.** Google's AI-training crawling uses Googlebot UAs, so blocking it here won't catch anything. Use robots.txt for that opt-out.
6. **Page caches.** A cache can serve a cached 200 to a bot before WordPress runs. Exclude blocked AI user-agents from your page cache / CDN rules (paid responses set `DONOTCACHEPAGE` and `Cache-Control: private`).
7. **Authorization header on some hosts.** Apache + FastCGI can strip it. WordPress's default `.htaccess` rewrite rules forward it; if not, add `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1`.
8. Only protected post types (default `post`), their REST routes, and optionally feeds/search are covered.

## Page Cache & CDN Exclusions (UNVERIFIED)

> **UNVERIFIED:** The cache plugin and CDN rules below have **not** been live-tested against LiteSpeed Cache, WP Rocket, W3 Total Cache, or Cloudflare. Treat them as starting guidance and verify with the two-curl self-test below on your own host.

If a page cache or CDN serves a cached `200 OK` HTML response before PHP runs, AgentToll never sees the request. AgentToll sets `DONOTCACHEPAGE` and `Cache-Control: private, no-store` on paid and `402` responses, but you must also exclude AI crawler User-Agents from full-page cache hits:

- **LiteSpeed Cache (UNVERIFIED):** **LiteSpeed Cache -> Cache -> Excludes -> Do Not Cache User Agents** -- add `GPTBot`, `ClaudeBot`, `PerplexityBot`, `CCBot`, `Google-Extended`, `Bytespider`, `Amazonbot`, `anthropic-ai`.
- **WP Rocket (UNVERIFIED):** **WP Rocket -> Advanced Rules -> Never Cache User Agent(s)** -- add the same crawler User-Agent substrings (one per line).
- **W3 Total Cache (UNVERIFIED):** **Performance -> Page Cache -> Advanced -> Rejected user agents** -- add the same crawler User-Agent strings.
- **Cloudflare (UNVERIFIED):** Create a **Cache Rule** (`Caching -> Cache Rules`): match `(http.user_agent contains "GPTBot") or (http.user_agent contains "ClaudeBot") or (http.user_agent contains "PerplexityBot")` (extend for your blocklist) and set **Cache eligibility -> Bypass cache**.

### Two-curl self-test

After configuring your cache/CDN and switching AgentToll to **Enforce**, verify from another machine that crawlers hit PHP (`402`) while humans still get `200`:

```bash
curl -i -A "GPTBot/1.0"   https://yoursite.example/your-post/   # Expect HTTP 402 + PAYMENT-REQUIRED
curl -i -A "Mozilla/5.0"  https://yoursite.example/your-post/   # Expect HTTP 200 (cached or origin)
```

## Using AgentToll behind Cloudflare or another CDN

- **Edge rules take precedence:** Cloudflare WAF, Bot Fight Mode, and AI Crawl Control run before WordPress. If the edge returns `403`, AgentToll never sees the request. To charge a crawler in AgentToll, it must be **allowed at the edge** and set to **Bypass cache** (UNVERIFIED).
- **Real client IP:** AgentToll ignores `CF-Connecting-IP` and `X-Forwarded-For` unless `REMOTE_ADDR` matches a configured trusted proxy (**Settings -> AgentToll -> Trusted proxy / CDN**, including a **Cloudflare** preset that caches `ips-v4` / `ips-v6`). If proxy headers are present from an untrusted `REMOTE_ADDR`, Googlebot/Bingbot reverse-DNS checks fail open (`unverifiable`).
- **Cloudflare native tools:** Cloudflare offers its own edge AI Crawl Control and Pay Per Crawl (<https://developers.cloudflare.com/ai-crawl-control/>, <https://blog.cloudflare.com/introducing-pay-per-crawl/>). See [docs/cloudflare-cdn.md](docs/cloudflare-cdn.md) for details.

## Tests & WP-CLI

```bash
php tests/run.php                  # Run standalone PHP unit/integration tests
wp agenttoll status                # Show active adapter, pricing, and log counts
wp agenttoll logs --limit=50       # Print recent AI crawler requests
wp agenttoll rotate-key            # Rotate the HMAC signing secret
wp agenttoll reconcile             # Reconcile pending payments with the facilitator
```

## Roadmap

- Interledger / Open Payments adapter
- Crawler identity verification (IP ranges, reverse DNS, signed agents)
- Per-agent allowances / prepaid balances
- Feeds & search route protection

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
