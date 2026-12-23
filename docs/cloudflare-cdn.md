# Using AgentToll behind Cloudflare or another CDN

> **Note:** Behaviors described for Cloudflare edge rules, AI Crawl Control, and CDN cache rules below are **UNVERIFIED** in live production tests unless explicitly noted.

## 1. Edge rules take precedence
CDNs and reverse proxies (Cloudflare, Fastly, Akamai, etc.) terminate requests **before** traffic reaches WordPress. For example, if Cloudflare blocks `GPTBot/1.0` with HTTP `403` at the edge, AgentToll never receives the request and cannot issue an `HTTP 402` challenge or collect payment.

## 2. Allow-at-the-edge requirement (UNVERIFIED)
To meter or charge an AI crawler through AgentToll behind Cloudflare:
- Ensure the crawler is **allowed** (not challenged or blocked) in **Cloudflare AI Crawl Control**, **WAF Custom Rules**, and **Bot Fight Mode / Super Bot Fight Mode**.
- If you want Cloudflare to block certain crawlers for free while letting AgentToll charge others, configure your Cloudflare rules to allow only the crawlers you intend to monetize in AgentToll.

## 3. Cache-bypass guidance (UNVERIFIED)
If Cloudflare serves a cached `200 OK` HTML response from the edge, AgentToll never runs. Create a Cloudflare **Cache Rule** (`Caching -> Cache Rules`) that matches your protected AI crawler User-Agents (`GPTBot`, `ClaudeBot`, `PerplexityBot`, etc.) and sets **Cache eligibility -> Bypass cache**.

## 4. Real client IP
AgentToll never trusts `CF-Connecting-IP` or `X-Forwarded-For` headers by default, because any client can spoof them when connecting directly to your origin.

In **Settings -> AgentToll -> Trusted proxy / CDN**:
- **None (default):** Uses `REMOTE_ADDR` only.
- **Cloudflare:** Fetches and caches (12 hours) Cloudflare's published IPv4 and IPv6 ranges from `https://www.cloudflare.com/ips-v4` and `https://www.cloudflare.com/ips-v6` (filterable via `agenttoll_cloudflare_ip_ranges` and `agenttoll_trusted_proxy_ranges`), and only reads `CF-Connecting-IP` / `X-Forwarded-For` when `REMOTE_ADDR` falls inside those ranges.
- **Custom CIDRs:** Trust `X-Forwarded-For` / `CF-Connecting-IP` only when `REMOTE_ADDR` matches your configured CIDR list.

### Fail-open for search engines
If **Verify claimed Googlebot / Bingbot IPs via reverse DNS** is enabled and a request arrives with proxy headers (`CF-Connecting-IP`, `X-Forwarded-For`, or `CF-RAY`) from an **untrusted** `REMOTE_ADDR` (i.e. proxy detected but not configured/trusted), AgentToll cannot determine the real client IP with confidence. Rather than falsely blocking a search indexer, AgentToll logs the request as `unverifiable` (`Unverifiable (allowed)`) and lets it pass through untouched.

## 5. Cloudflare's native crawler tools
Cloudflare also provides its own edge-level AI crawler management and **Pay Per Crawl** (private beta) features. If you prefer to handle crawler blocking or monetization directly at the Cloudflare edge instead of inside WordPress, see Cloudflare's official documentation:
- <https://developers.cloudflare.com/ai-crawl-control/>
- <https://blog.cloudflare.com/introducing-pay-per-crawl/>
