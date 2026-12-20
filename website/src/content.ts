export const SITE = {
  name: 'AgentToll WP',
  version: 'v0.2.0',
  githubUrl: 'https://github.com/your-username/agenttoll-wp',
  docsUrl: '#see-402',
  quickstartUrl: '#quickstart',
  license: 'GPL-2.0-or-later',
  requirements: 'GPL-2.0 · WordPress 6.0+ · PHP 8.1+',
};

export const NAV = {
  links: [
    { label: 'Product', href: '#features' },
    { label: 'How it works', href: '#how-it-works' },
    { label: 'Docs', href: '#quickstart' },
    { label: 'GitHub', href: SITE.githubUrl, external: true },
  ],
  docsCta: { label: 'Docs', href: '#quickstart' },
  primaryCta: { label: 'Get the plugin', href: '#quickstart' },
};

export const HERO = {
  headline: 'Make AI crawlers pay for your content.',
  subtext:
    'AgentToll WP detects AI crawlers and answers with HTTP 402 Payment Required, then serves your posts only after a signed payment token. Open standards, no middleman.',
  primaryCta: { label: 'Get the plugin', href: '#quickstart' },
  secondaryCta: { label: 'Read the docs', href: '#see-402' },
  meta: 'GPL-2.0 · WordPress 6.0+ · PHP 8.1+',
  liveSnippet: [
    { kind: 'cmd', text: '$ curl -i -A "GPTBot/1.0" https://site.com/post/' },
    { kind: 'status', text: 'HTTP/1.1 402 Payment Required' },
    { kind: 'header', key: 'X-Payment-Required', val: 'true' },
    { kind: 'header', key: 'X-Price-Amount', val: '0.005' },
    { kind: 'header', key: 'X-Price-Currency', val: 'USD' },
    { kind: 'header', key: 'X-Payment-Protocol', val: 'x402-mock' },
    { kind: 'header', key: 'X-Payment-Endpoint', val: '/wp-json/agenttoll/v1/verify' },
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
      body: 'An AI User-Agent (GPTBot, ClaudeBot, PerplexityBot) hits a post without a token. WordPress responds with HTTP 402, price headers, and JSON licensing terms.',
    },
    {
      num: '02',
      tag: 'settle',
      title: 'Agent pays via settlement adapter',
      body: 'The agent posts payment proof to /wp-json/agenttoll/v1/verify. The active adapter (mock, x402, or l402) validates it and issues a signed HMAC-SHA256 Bearer token.',
    },
    {
      num: '03',
      tag: 'unlock',
      title: 'Agent retries with Bearer token',
      body: 'The agent re-requests the URL with Authorization: Bearer <token>. Verification is pure CPU—no database or network call—and WordPress serves the normal post.',
    },
  ],
};

export const CODE_SHOWCASE = {
  eyebrow: '// PROTOCOL IN ACTION',
  title: 'See the 402 for yourself',
  subtitle:
    'Every 402 and paid response includes Server-Timing: agenttoll;dur=… so you can measure plugin overhead directly on their own stack.',
  tabs: [
    {
      id: 'request',
      label: 'Request',
      lang: 'bash',
      code: `curl -i -A "GPTBot/1.0" https://yoursite.com/hello-world/`,
    },
    {
      id: 'response-402',
      label: '402 Response',
      lang: 'http',
      code: `HTTP/1.1 402 Payment Required
Content-Type: application/json; charset=utf-8
X-Payment-Required: true
X-Price-Amount: 0.005
X-Price-Currency: USD
X-Payment-Protocol: x402-mock
X-Payment-Endpoint: /wp-json/agenttoll/v1/verify
X-Payment-Resource: post:123
Server-Timing: agenttoll;dur=0.40

{
  "error": "payment_required",
  "resource": "post:123",
  "price": { "amount": "0.005", "currency": "USD" },
  "payment": {
    "protocol": "x402-mock",
    "endpoint": "https://yoursite.com/wp-json/agenttoll/v1/verify",
    "method": "POST"
  }
}`,
    },
    {
      id: 'agent',
      label: 'Agent script',
      lang: 'bash',
      code: `# Verify and run the 3-step Python simulator
pip install -r client-sdk/requirements.txt
python client-sdk/test_agent.py https://yoursite.com/hello-world/

# Or target the REST API directly
python client-sdk/test_agent.py https://yoursite.com/wp-json/wp/v2/posts/1 --ua ClaudeBot/1.0`,
    },
    {
      id: 'paid',
      label: 'Paid response',
      lang: 'http',
      code: `GET /hello-world/ HTTP/1.1
User-Agent: GPTBot/1.0
Authorization: Bearer eyJ2IjoxLCJpc3MiOiJodHRwczovL3lvdXJzaXRlLmNvbSIs...

HTTP/1.1 200 OK
Cache-Control: private, no-store
Vary: User-Agent, Authorization
X-Payment-Status: paid
Server-Timing: agenttoll;dur=0.35`,
    },
  ],
};

export const FEATURES = {
  eyebrow: '// CAPABILITIES',
  title: 'Built for WordPress, shaped for open protocols.',
  items: [
    {
      tag: 'settlement',
      title: 'Pluggable settlement rails',
      body: 'Switch between mock (local testing), x402 (USDC/EVM facilitator), and l402 (Lightning preimage) or hook agenttoll_verify_settlement.',
      icon: 'rail',
    },
    {
      tag: 'tokens',
      title: 'Stateless HMAC-SHA256 tokens',
      body: 'Zero DB lookup on verify. Tokens are constant-time checked, bound to a single resource, and validated against the current price.',
      icon: 'key',
    },
    {
      tag: 'meta-box',
      title: 'Per-post pricing & exemptions',
      body: 'Set custom prices or exempt individual posts from the editor meta box, or via _agenttoll_price and _agenttoll_exempt custom fields.',
      icon: 'sliders',
    },
    {
      tag: 'filters',
      title: 'Dynamic pricing hooks',
      body: 'Compute prices per post, category, or age using the agenttoll_price filter, and expand coverage with agenttoll_protected_post_types.',
      icon: 'code',
    },
    {
      tag: 'surfaces',
      title: 'Posts, REST API & /llms.txt',
      body: 'Protects singular posts, /wp-json/wp/v2/posts routes, and serves a virtual /llms.txt policy file when no physical file exists.',
      icon: 'globe',
    },
    {
      tag: 'security',
      title: 'Built-in /verify rate limiting',
      body: 'Per-IP transient rate limiting on the public verification endpoint returns HTTP 429 with Retry-After, configurable or filterable.',
      icon: 'shield',
    },
    {
      tag: 'observability',
      title: 'Request log & CSV export',
      body: 'Deferred shutdown logging to a capped 500-row table stays off the response path, with one-click CSV export in WP Admin.',
      icon: 'table',
    },
    {
      tag: 'cli',
      title: 'WP-CLI management',
      body: 'Inspect active adapters, tail recent crawler requests, and rotate your HMAC signing secret with wp agenttoll status | logs | rotate-key.',
      icon: 'terminal',
    },
    {
      tag: 'quality',
      title: 'Automated PHP test suite',
      body: 'Standalone unit and integration tests cover token signing, expiry, tampering, adapters, rate limits, and REST interception.',
      icon: 'check',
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
      'Install and activate AgentToll WP in WordPress.',
      'Set a default price per post and review the AI User-Agent list.',
      'Choose a settlement adapter (x402, L402, or mock for testing) and monitor requests in Settings -> AgentToll WP.',
    ],
    snippetTitle: 'Per-post controls',
    snippet: `Meta Box: AgentToll WP Pricing
  Custom price (USD): [ 0.010 ]
  [ ] Exempt this post (free for AI crawlers)`,
  },
  developers: {
    tag: 'FOR AGENT DEVELOPERS',
    title: 'Standard HTTP 402. No proprietary SDK.',
    steps: [
      'Read X-Payment-Endpoint, X-Payment-Resource, and X-Price-Amount from the 402 response.',
      'Settle via the advertised protocol and POST payment_proof to /wp-json/agenttoll/v1/verify.',
      'Retry the GET request with Authorization: Bearer <token> within the advertised TTL.',
    ],
    snippetTitle: '3-step client flow',
    snippet: `# 1. Request post -> 402 + headers
r1 = requests.get(url, headers={"User-Agent": "GPTBot/1.0"})
ep = r1.headers["X-Payment-Endpoint"]
res = r1.headers["X-Payment-Resource"]

# 2. Settle & fetch signed Bearer token
tok = requests.post(
  urljoin(url, ep),
  json={"resource": res, "payment_proof": proof},
).json()["token"]

# 3. Retry with Authorization: Bearer
r2 = requests.get(url, headers={"Authorization": f"Bearer {tok}"})`,
  },
};

export const QUICK_START = {
  eyebrow: '// QUICK START',
  title: 'Run it locally in under two minutes.',
  tabs: [
    {
      id: 'localwp',
      label: 'LocalWP',
      steps: [
        'Create a site in LocalWP with PHP 8.1+.',
        'Copy or symlink this folder to …/app/public/wp-content/plugins/agenttoll-wp/.',
        'Activate AgentToll WP in Plugins, then set Settings -> Permalinks to Post name.',
      ],
      code: `curl -i -A "GPTBot/1.0" https://yoursite.local/hello-world/ -k
curl -i -A "Mozilla/5.0" https://yoursite.local/hello-world/ -k

pip install -r client-sdk/requirements.txt
python client-sdk/test_agent.py https://yoursite.local/hello-world/ --insecure`,
    },
    {
      id: 'docker',
      label: 'Docker',
      steps: [
        'Boot the WordPress + MySQL + WP-CLI stack with docker compose.',
        'Install WordPress core, set permalinks, activate the plugin, and publish a test post.',
      ],
      code: `docker compose up -d
docker compose run --rm wpcli core install --url=http://localhost:8080 \\
  --title="AgentToll Test" --admin_user=admin --admin_password=admin \\
  --admin_email=admin@example.com --skip-email
docker compose run --rm wpcli rewrite structure '/%postname%/' --hard
docker compose run --rm wpcli plugin activate agenttoll-wp
docker compose run --rm wpcli post create --post_title="Hello AI" \\
  --post_content="This is the paid article body." --post_status=publish

python client-sdk/test_agent.py http://localhost:8080/hello-ai/`,
    },
  ],
};

export const LIMITS_AND_ROADMAP = {
  eyebrow: '// TRANSPARENCY',
  title: 'What it is today',
  intro:
    'AgentToll WP v0.2.0 is open-source middleware. It enforces payment for well-behaved crawlers using open standards—without pretending to be a silver bullet.',
  limitsTitle: 'Current boundaries',
  limits: [
    'Mock settlement is the default for local testing; configure x402, L402, or agenttoll_verify_settlement before collecting real payments.',
    'User-Agent detection is advisory and can be spoofed. Combine with reverse-DNS checks, IP verification, and WAF rules for hard enforcement.',
    'Page caches and CDNs can serve cached 200 responses before WordPress runs—exclude blocked AI User-Agents from your page cache rules.',
    'Only singular posts and protected posts REST routes are covered in the core path by default.',
  ],
  roadmapTitle: 'On the roadmap',
  roadmap: [
    'Interledger / Open Payments settlement adapter',
    'Built-in crawler identity verification (IP ranges, reverse DNS, signed agents)',
    'Per-agent allowances and prepaid balances',
    'RSS feed and search route protection',
  ],
};

export const FINAL_CTA = {
  eyebrow: '// OPEN SOURCE · GPL-2.0',
  title: 'Start charging for your content',
  subtitle: 'Inspect the code, test the 402 flow locally, or plug in your own settlement rail.',
  installPath: 'Download -> Activate -> Set a price',
  primaryCta: { label: 'Get the plugin', href: '#quickstart' },
  secondaryCta: { label: 'Read the docs', href: '#see-402' },
  githubLabel: 'View on GitHub',
};

export const FOOTER = {
  tagline: 'Built on HTTP 402 and llms.txt.',
  license: 'GPL-2.0-or-later',
  columns: [
    {
      heading: '// PRODUCT',
      links: [
        { label: 'How it works', href: '#how-it-works' },
        { label: 'Capabilities', href: '#features' },
        { label: 'Limits & roadmap', href: '#limits' },
      ],
    },
    {
      heading: '// RESOURCES',
      links: [
        { label: 'HTTP 402 examples', href: '#see-402' },
        { label: 'Quick start', href: '#quickstart' },
        { label: 'llms.txt spec', href: '#see-402' },
      ],
    },
    {
      heading: '// PROJECT',
      links: [
        { label: 'GitHub repository', href: SITE.githubUrl, external: true },
        { label: 'Report an issue', href: `${SITE.githubUrl}/issues`, external: true },
        { label: 'License (GPL-2.0)', href: `${SITE.githubUrl}/blob/master/LICENSE`, external: true },
      ],
    },
  ],
};
