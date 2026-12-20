export const SITE = {
  name: 'AgentToll',
  version: 'v0.3.0-beta',
  badge: 'Open-source beta · testnet',
  url: 'https://agenttoll.dev',
  githubUrl: 'https://github.com/TheDanielsdev/AgentToll',
  releaseUrl: 'https://github.com/TheDanielsdev/AgentToll/releases/tag/v0.3.0-beta',
  releaseZipUrl: 'https://github.com/TheDanielsdev/AgentToll/releases/download/v0.3.0-beta/agenttoll-0.3.0-beta.zip',
  docsUrl: '#see-402',
  quickstartUrl: '#install',
  license: 'GPL-2.0-or-later',
  requirements: 'GPL-2.0 · WordPress 6.0+ · PHP 8.1+',
};

export const NAV = {
  links: [
    { label: 'Product', href: '#features' },
    { label: 'How it works', href: '#how-it-works' },
    { label: 'Facilitators', href: '#facilitators' },
    { label: 'Install', href: '#install' },
    { label: 'GitHub', href: SITE.githubUrl, external: true },
  ],
  docsCta: { label: 'Docs', href: '#see-402' },
  primaryCta: { label: 'Get v0.3.0-beta', href: '#install' },
};

export const HERO = {
  badge: SITE.badge,
  headline: 'Make AI crawlers pay for your content.',
  subtext:
    'AgentToll detects AI crawlers and answers with HTTP 402 Payment Required, then settles x402 payments before serving your WordPress posts. Open standards, no middleman.',
  testnetNotice: 'Verified on Base Sepolia testnet. Mainnet settlement is not enabled yet.',
  primaryCta: { label: 'Get v0.3.0-beta', href: '#install' },
  secondaryCta: { label: 'See the 402', href: '#see-402' },
  meta: 'GPL-2.0 · WordPress 6.0+ · PHP 8.1+ · Base Sepolia',
  liveSnippet: [
    { kind: 'cmd', text: '$ curl -i -A "GPTBot/1.0" https://site.com/hello-ai/' },
    { kind: 'status', text: 'HTTP/1.1 402 Payment Required' },
    { kind: 'header', key: 'PAYMENT-REQUIRED', val: 'eyJ4NDAyVmVyc2lvbiI6MiwiYWNjZXB0cyI6...' },
    { kind: 'header', key: 'x402Version', val: '2' },
    { kind: 'header', key: 'network', val: 'eip155:84532 (Base Sepolia)' },
    { kind: 'header', key: 'amount', val: '5000 (0.005 USDC)' },
    { kind: 'header', key: 'payTo', val: '0xYourWalletAddress' },
  ],
};

export const PROOF_STRIP = {
  eyebrow: '// ON-CHAIN PROOF · BASE SEPOLIA',
  title: 'Real test payments, settled on-chain',
  explorerBase: 'https://sepolia.basescan.org/tx/',
  items: [
    {
      facilitator: 'x402.org',
      network: 'eip155:84532 · 0.005 USDC',
      tx: '0x7c399f1d14ca81a9b33de7847e09d07a7fa4329f3ba9e728fe6cf8838de5ef73',
    },
    {
      facilitator: 'PayAI',
      network: 'eip155:84532 · 0.005 USDC',
      tx: '0xa44198042227c782c559f3c723c23dc6dbab0720b477ed8f7d94f1eefb8e5817',
    },
    {
      facilitator: 'Circle',
      network: 'eip155:84532 · 0.005 USDC',
      tx: '0xc62ebb549de9733367a7c1fc4b3f504d704bd2b066345c5651a05e19a9ce0b26',
    },
  ],
};

export const HOW_IT_WORKS = {
  eyebrow: '// HOW IT WORKS',
  title: 'Three requests from challenge to content.',
  note: 'Humans and non-listed bots (such as Googlebot and Bingbot) exit the interceptor after a header read and pass straight through untouched.',
  steps: [
    {
      num: '01',
      tag: 'challenge',
      title: 'Crawler requests a post -> 402',
      body: 'An AI User-Agent (GPTBot, ClaudeBot, PerplexityBot) hits a protected post without payment. WordPress answers HTTP 402 with a base64-encoded PAYMENT-REQUIRED header.',
    },
    {
      num: '02',
      tag: 'settle',
      title: 'Agent signs & facilitator settles',
      body: 'The agent signs an EIP-3009 USDC authorization and retries with PAYMENT-SIGNATURE. AgentToll reserves the proof atomically and settles via the configured x402 facilitator before serving content.',
    },
    {
      num: '03',
      tag: 'unlock',
      title: '200 OK + PAYMENT-RESPONSE receipt',
      body: 'Once settled, WordPress serves the post with Cache-Control: private, no-store and a PAYMENT-RESPONSE receipt. Concurrent in-flight duplicates get 409 Retry-After instead of double-paying.',
    },
  ],
};

export const CODE_SHOWCASE = {
  eyebrow: '// PROTOCOL IN ACTION',
  title: 'See the 402 for yourself',
  subtitle:
    'Captured from our Base Sepolia e2e runs. Every 402 and paid response includes Server-Timing: agenttoll;dur=… so you can measure plugin overhead on your own stack.',
  tabs: [
    {
      id: 'request',
      label: 'Request',
      lang: 'bash',
      code: `curl -i -A "GPTBot/1.0" https://yoursite.com/hello-ai/`,
    },
    {
      id: 'response-402',
      label: '402 Response',
      lang: 'http',
      code: `HTTP/1.1 402 Payment Required
Content-Type: application/json; charset=utf-8
PAYMENT-REQUIRED: eyJ4NDAyVmVyc2lvbiI6MiwiZXJyb3IiOiJQYXltZW50IHJlcXVpcmVkIi...
Cache-Control: no-store, max-age=0
Server-Timing: agenttoll;dur=0.40

// Decoded PAYMENT-REQUIRED JSON:
{
  "x402Version": 2,
  "error": "Payment required",
  "resource": {
    "url": "https://yoursite.com/hello-ai/",
    "description": "Access to post:4",
    "mimeType": "text/html"
  },
  "accepts": [{
    "scheme": "exact",
    "network": "eip155:84532",
    "amount": "5000",
    "asset": "0x036CbD53842c5426634e7929541eC2318f3dCF7e",
    "payTo": "0xYourWalletAddress",
    "maxTimeoutSeconds": 300,
    "extra": { "name": "USDC", "version": "2" }
  }]
}`,
    },
    {
      id: 'agent',
      label: 'x402 Agent',
      lang: 'js',
      code: `import { wrapFetchWithPayment, x402Client } from "@x402/fetch";
import { ExactEvmScheme } from "@x402/evm/exact/client";

const client = new x402Client().register("eip155:84532", new ExactEvmScheme(account));
const paidFetch = wrapFetchWithPayment(fetch, client);

const res = await paidFetch("https://yoursite.com/hello-ai/", {
  headers: { "User-Agent": "GPTBot/1.0" },
});`,
    },
    {
      id: 'paid',
      label: 'Paid response',
      lang: 'http',
      code: `GET /hello-ai/ HTTP/1.1
User-Agent: GPTBot/1.0
PAYMENT-SIGNATURE: eyJ4NDAyVmVyc2lvbiI6MiwicGF5bG9hZCI6eyJhdXRob3JpemF0aW9uIjp7...

HTTP/1.1 200 OK
Cache-Control: private, no-store
Vary: User-Agent, Authorization, PAYMENT-SIGNATURE
X-Payment-Status: paid
PAYMENT-RESPONSE: eyJzdWNjZXNzIjp0cnVlLCJ0cmFuc2FjdGlvbiI6IjB4N2MzOTlmMWQuLi4ifQ==
Server-Timing: agenttoll;dur=1.20`,
    },
  ],
};

export const FACILITATORS = {
  eyebrow: '// SETTLEMENT FACILITATORS',
  title: 'Pluggable x402 facilitators, honestly graded.',
  note: 'Facilitator fees vary; the plugin shows a live estimate inside Settings -> AgentToll.',
  items: [
    {
      name: 'x402.org',
      status: 'Testnet only',
      tone: 'mint' as const,
      detail: 'Verified live on Base Sepolia (eip155:84532). Refused automatically on mainnet.',
    },
    {
      name: 'PayAI Network',
      status: 'Verified on testnet',
      tone: 'mint' as const,
      detail: 'Verified live on Base Sepolia in both free-tier and Ed25519 API-key (payai_jwt) modes, with /free-credits guard.',
    },
    {
      name: 'Circle Facilitator',
      status: 'Verified on testnet',
      tone: 'mint' as const,
      detail: 'Verified live on Base Sepolia with AGENTTOLL_CIRCLE_API_KEY and pending status polling.',
    },
    {
      name: 'Coinbase CDP',
      status: 'Supported in code, not yet live-tested',
      tone: 'amber' as const,
      detail: 'Per-request Ed25519/ES256 JWT signing is unit-tested; live settlement is unverified.',
    },
    {
      name: 'L402 (Lightning)',
      status: 'Experimental, not enabled',
      tone: 'muted' as const,
      detail: 'Gated behind AGENTTOLL_EXPERIMENTAL in wp-config.php; not enabled by default.',
    },
  ],
};

export const FEATURES = {
  eyebrow: '// CAPABILITIES',
  title: 'Built for WordPress, hardened for real settlement.',
  items: [
    {
      tag: 'ledger',
      title: 'Payments ledger & CSV export',
      body: 'Uncapped {prefix}agenttoll_payments table records every reservation, transaction hash, and status with formula-safe CSV export.',
      icon: 'table',
    },
    {
      tag: 'replay',
      title: 'Atomic replay protection',
      body: 'UNIQUE(proof_hash) reserves proofs before calling /settle. In-flight duplicates get 409 Retry-After; cross-resource reuse is rejected.',
      icon: 'shield',
    },
    {
      tag: 'money',
      title: 'Exact decimal prices',
      body: '6-decimal string-to-atomic parsing avoids float rounding bugs on prices like $0.005 USDC, with a configurable price-floor warning.',
      icon: 'sliders',
    },
    {
      tag: 'settlement',
      title: 'Settle-before-serve',
      body: 'Content is served only after on-chain settlement succeeds. Facilitator timeouts mark rows pending for WP-Cron reconciliation.',
      icon: 'rail',
    },
    {
      tag: 'safe-default',
      title: 'Monitor-only default',
      body: 'Fresh installs log AI crawlers without issuing 402 challenges until you configure an x402 payTo address and switch to Enforce.',
      icon: 'key',
    },
    {
      tag: 'mainnet-lock',
      title: 'Explicit mainnet lock',
      body: 'Mainnet settlement is refused unless AGENTTOLL_ENABLE_MAINNET is explicitly defined as true in wp-config.php.',
      icon: 'check',
    },
    {
      tag: 'pricing',
      title: 'Per-post pricing & exemptions',
      body: 'Override prices or exempt posts via the editor meta box, _agenttoll_price / _agenttoll_exempt, or the agenttoll_price filter.',
      icon: 'code',
    },
    {
      tag: 'surfaces',
      title: 'Posts, REST API & /llms.txt',
      body: 'Protects singular posts, /wp-json/wp/v2/posts routes, feeds/search when enabled, and serves a virtual /llms.txt policy.',
      icon: 'globe',
    },
    {
      tag: 'cli',
      title: 'WP-CLI & PHP test suite',
      body: 'Manage status, logs, and key rotation via wp agenttoll, backed by unit tests, PHPCS (WPCS), PHPStan level 5, and Plugin Check.',
      icon: 'terminal',
    },
  ],
};

export const TWO_SIDES = {
  eyebrow: '// TWO AUDIENCES, ONE STANDARD',
  title: 'Built for both sides of the request.',
  publishers: {
    tag: 'FOR PUBLISHERS',
    title: 'Keep humans free. Meter AI crawlers.',
    steps: [
      'Upload the release zip and activate AgentToll in WordPress (starts in Monitor-only mode).',
      'Set your EIP-55 payTo address, Base Sepolia testnet preset, and default price.',
      'Switch to Enforce when ready and inspect settled payments in Settings -> AgentToll.',
    ],
    snippetTitle: 'Per-post controls',
    snippet: `Meta Box: AgentToll Pricing
  Custom price (USD): [ 0.005 ]
  [ ] Exempt this post (free for AI crawlers)`,
  },
  developers: {
    tag: 'FOR AGENT DEVELOPERS',
    title: 'Standard x402 v2. No proprietary SDK.',
    steps: [
      'Decode the base64 PAYMENT-REQUIRED header from the 402 response.',
      'Sign the EIP-3009 authorization for network eip155:84532 and exact atomic amount.',
      'Retry with PAYMENT-SIGNATURE; back off on 409 Retry-After if an identical proof is in flight.',
    ],
    snippetTitle: 'x402 v2 flow',
    snippet: `const r1 = await fetch(url, { headers: { "User-Agent": "GPTBot/1.0" } });
const req = decodePaymentRequiredHeader(r1.headers.get("PAYMENT-REQUIRED"));
const sig = await signExactEvmPayload(req.accepts[0], account);

const r2 = await fetch(url, {
  headers: { "User-Agent": "GPTBot/1.0", "PAYMENT-SIGNATURE": sig },
});`,
  },
};

export const INSTALL = {
  eyebrow: '// INSTALL · v0.3.0-BETA',
  title: 'Install from the GitHub release zip',
  steps: [
    'Download agenttoll-0.3.0-beta.zip from the GitHub release.',
    'In WP Admin go to Plugins -> Add New -> Upload Plugin, upload the zip, and activate.',
    'Leave it in Monitor-only mode to observe crawler traffic, then configure Base Sepolia and switch to Enforce.',
  ],
  tabs: [
    {
      id: 'wp-admin',
      label: 'WP Admin / CLI',
      code: `# Or install via WP-CLI from the downloaded release zip:
wp plugin install agenttoll-0.3.0-beta.zip --activate
wp agenttoll status`,
    },
    {
      id: 'docker',
      label: 'Docker (Local)',
      code: `docker compose up -d
docker compose run --rm wpcli core install --url=http://localhost:8080 \\
  --title="AgentToll Test" --admin_user=admin --admin_password=admin \\
  --admin_email=admin@example.com --skip-email
docker compose run --rm wpcli rewrite structure '/%postname%/' --hard
docker compose run --rm wpcli plugin activate agenttoll`,
    },
  ],
};

export const LIMITS_AND_ROADMAP = {
  eyebrow: '// TRANSPARENCY',
  title: 'What it is today',
  intro:
    'AgentToll v0.3.0-beta is open-source testnet beta middleware. It enforces payment for well-behaved crawlers using open standards—without pretending to be a silver bullet.',
  worksTitle: 'Works today',
  works: [
    'HTTP 402 + x402 v2 (PAYMENT-REQUIRED / PAYMENT-SIGNATURE / PAYMENT-RESPONSE) on Base Sepolia.',
    'Verified live against x402.org, PayAI (free tier + payai_jwt), and Circle.',
    'Monitor-only default, atomic payments ledger, replay & 409 in-flight guards, and CSV export.',
  ],
  comingTitle: 'Coming next',
  coming: [
    'Small-value Base Mainnet smoke test before lifting AGENTTOLL_ENABLE_MAINNET in v0.9.',
    'Live Coinbase CDP verification and page-cache / CDN compatibility benchmarks.',
    'Signed agent identity verification and per-agent allowances.',
  ],
  limitsTitle: 'Known limits',
  limits: [
    'User-Agent detection is advisory and can be spoofed; pair with reverse-DNS checks or WAF rules for hard enforcement.',
    'Page caches and CDNs can serve cached 200 responses before WordPress runs—exclude AI User-Agents from cache rules.',
    'Coverage is singular posts, protected posts REST routes, /llms.txt, and optional feeds/search protection.',
  ],
};

export const FINAL_CTA = {
  eyebrow: '// OPEN SOURCE · GPL-2.0 · TESTNET BETA',
  title: 'Test AgentToll on Base Sepolia',
  subtitle: 'Download the v0.3.0-beta release zip, inspect the source, or verify the on-chain testnet transactions yourself.',
  installPath: 'Download zip -> Activate (Monitor-only) -> Test on Base Sepolia',
  primaryCta: { label: 'Download v0.3.0-beta', href: SITE.releaseZipUrl, external: true },
  secondaryCta: { label: 'View release notes', href: SITE.releaseUrl, external: true },
  githubLabel: 'View on GitHub',
};

export const FOOTER = {
  tagline: 'Built on HTTP 402, x402 v2, and llms.txt.',
  license: 'GPL-2.0-or-later',
  columns: [
    {
      heading: '// PRODUCT',
      links: [
        { label: 'How it works', href: '#how-it-works' },
        { label: 'Facilitators', href: '#facilitators' },
        { label: 'Capabilities', href: '#features' },
        { label: 'What it is today', href: '#limits' },
      ],
    },
    {
      heading: '// RESOURCES',
      links: [
        { label: 'HTTP 402 examples', href: '#see-402' },
        { label: 'Install v0.3.0-beta', href: '#install' },
        { label: 'Site /llms.txt', href: '/llms.txt', external: false },
      ],
    },
    {
      heading: '// PROJECT',
      links: [
        { label: 'GitHub repository', href: SITE.githubUrl, external: true },
        { label: 'v0.3.0-beta release', href: SITE.releaseUrl, external: true },
        { label: 'Report an issue', href: `${SITE.githubUrl}/issues`, external: true },
        { label: 'License (GPL-2.0)', href: `${SITE.githubUrl}/blob/master/LICENSE`, external: true },
      ],
    },
  ],
};
