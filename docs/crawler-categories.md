# AI Crawler Categories

AgentToll groups AI User-Agents into four categories so publishers can choose which kinds of automated traffic to meter or challenge. **Fresh installs default to Monitor-only mode** (logging only, no `HTTP 402` sent), and `Googlebot` and `Bingbot` are **never challenged** unless explicitly added by the site owner (or when `Verify claimed Googlebot / Bingbot IPs via reverse DNS` detects a spoofed UA).

---

## Categories

### 1. Training crawlers (`training`)
Automated crawlers or `robots.txt` control tokens used to collect or govern web content for training AI foundation models.

| User-Agent / Token | Vendor | Role | Official Documentation |
|---|---|---|---|
| `GPTBot` | OpenAI | Model training crawler | <https://developers.openai.com/api/docs/bots> |
| `ClaudeBot` | Anthropic | Model training crawler | <https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler> |
| `anthropic-ai` | Anthropic | Legacy Anthropic training crawler identifier | <https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler> |
| `CCBot` | Common Crawl | Open web snapshot repository widely ingested for training | <https://commoncrawl.org/ccbot> |
| `Google-Extended` | Google | `robots.txt` control token for Gemini training / grounding (note: Google does not send this as a separate UA) | <https://developers.google.com/crawling/docs/crawlers-fetchers/google-common-crawlers> |
| `Applebot-Extended` | Apple | `robots.txt` control token for Apple Intelligence model training | <https://support.apple.com/en-us/119829> |
| `Amazonbot` | Amazon | Web crawler for Alexa answers and internal ML training | <https://developer.amazon.com/support/amazonbot> (live curl returned `000` in this environment; role from vendor docs) |
| `cohere-ai` | Cohere | Legacy Cohere crawler identifier (`docs.cohere.com/docs/crawling` returned `404` on check; Cohere states they do not currently deploy active web training crawlers under this profile) | <https://cohere.com> |

### 2. Search / index crawlers (`search`)
> **Note:** Challenging search crawlers can reduce visibility in AI search.

| User-Agent | Vendor | Role | Official Documentation |
|---|---|---|---|
| `OAI-SearchBot` | OpenAI | Indexes pages for ChatGPT search results | <https://developers.openai.com/api/docs/bots> |
| `Claude-SearchBot` | Anthropic | Indexes pages for Claude search responses | <https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler> |
| `PerplexityBot` | Perplexity | Indexes pages for Perplexity search results (not model training) | <https://docs.perplexity.ai/guides/bots> (live curl returned `000` in this environment; role from vendor docs) |

### 3. User-triggered fetchers (`fetcher`)
On-demand fetchers triggered when an end user asks an AI assistant to read or cite a specific URL during a live conversation.

| User-Agent | Vendor | Role | Official Documentation |
|---|---|---|---|
| `ChatGPT-User` | OpenAI | User-initiated fetch in ChatGPT / Custom GPTs | <https://developers.openai.com/api/docs/bots> |
| `Claude-User` | Anthropic | User-initiated fetch during live Claude conversations | <https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler> |
| `Perplexity-User` | Perplexity | On-demand user-triggered fetch in Perplexity | <https://docs.perplexity.ai/guides/bots> |

### 4. Unclassified (`unclassified`)
User-Agents whose current official vendor documentation could not be verified, or legacy/custom entries added to the blocklist.

| User-Agent | Vendor | Reason marked `unclassified` |
|---|---|---|
| `Bytespider` | ByteDance | No verified English official vendor crawler documentation URL |
| `Claude-Web` | Anthropic | Legacy identifier not listed in Anthropic's current 3-bot specification (`ClaudeBot`, `Claude-SearchBot`, `Claude-User`) |
| `Diffbot` | Diffbot | Commercial extraction / knowledge-graph API (`https://www.diffbot.com/docs/`); does not map cleanly to training/search/user-fetcher |
| *(Custom UAs)* | User-configured | Any custom substring added to **Blocked AI user-agents** that is not in the verified lists above |

---

## Search Indexers Never Challenged
`Googlebot` and `Bingbot` are never included in the default blocklist and are never challenged unless you explicitly add them or enable **Verify claimed Googlebot / Bingbot IPs via reverse DNS** (which only challenges spoofed IPs that fail forward-confirmed reverse DNS).
