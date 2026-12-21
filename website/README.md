# AgentToll Marketing Website

Static marketing site for **AgentToll** (`v0.3.1-beta`), built with Vite + React + TypeScript + Tailwind CSS and deployed via **Cloudflare Workers Static Assets** (`wrangler.jsonc`).

## Local Development

```bash
cd website
npm install
npm run dev
```

## Production Build (`VITE_SITE_URL` required)

`VITE_SITE_URL` is required at build time so `index.html` (canonical, `og:url`, `og:image`, `twitter:image`), `dist/sitemap.xml`, `dist/robots.txt`, and `dist/llms.txt` emit exact absolute URLs. The build intentionally fails if `VITE_SITE_URL` is unset.

```bash
cd website
VITE_SITE_URL=https://agenttoll-website.<your-subdomain>.workers.dev npm run build
```

PowerShell:

```powershell
cd website
$env:VITE_SITE_URL = "https://agenttoll-website.<your-subdomain>.workers.dev"
npm run build
```

## Release Version Single Source of Truth

Version and release URLs live in [`src/version.ts`](src/version.ts) (`VERSION`, `REPO_URL`, `RELEASE_URL`, `ZIP_NAME`, `ZIP_URL`) and are shared by both the React app (`src/content.ts`) and the Vite build (`vite.config.ts` -> `dist/llms.txt`).

## Cloudflare Workers Builds (Git Integration)

In the Cloudflare dashboard (**Workers & Pages -> Create -> Import a repository**):

- **Repository:** `TheDanielsdev/AgentToll`
- **Production branch:** `master`
- **Root directory:** `website`
- **Build command:** `npm run build`
- **Deploy command:** `npx wrangler deploy`
- **Build variable (`VITE_SITE_URL`):** set to the exact URL serving the deployment (without a trailing slash).
  - By default, Cloudflare assigns a `<name>.<subdomain>.workers.dev` URL (here `https://agenttoll-website.<your-subdomain>.workers.dev`). `VITE_SITE_URL` **must match whatever address is used** so canonical, Open Graph, `sitemap.xml`, `robots.txt`, and `llms.txt` point to the live origin.
- **Preview URLs:** Non-production branches and pull requests get unique Cloudflare Workers preview URLs (`<version>-<name>.<subdomain>.workers.dev`) posted on the PR; preview builds can set a preview `VITE_SITE_URL` or use a placeholder until merged.
- **Custom domain:** Once deployed, open the Worker in **Workers & Pages -> Settings -> Domains & Routes -> Add -> Custom Domain**, add your domain (Cloudflare automatically provisions DNS + TLS if the zone is on Cloudflare), and update the production `VITE_SITE_URL` build variable to match it and trigger a rebuild.

[`wrangler.jsonc`](wrangler.jsonc) configures Workers Static Assets (`"directory": "./dist"`, `"not_found_handling": "404-page"` matching [`public/404.html`](public/404.html)) and [`public/_headers`](public/_headers) is honoured by Workers Static Assets for `/llms.txt` and `/og.png`.

## Verification Scripts

```bash
# Dry-run Workers Static Assets packaging (no Cloudflare credentials required)
VITE_SITE_URL=https://example.invalid npm run build && npx wrangler deploy --dry-run

# Verify Base Sepolia receipts on-chain via https://sepolia.base.org
node scripts/verify-proofs.mjs

# Verify all external links in built dist/ (run after npm run build)
node scripts/check-links.mjs

# Hero & layout Playwright checks (against vite preview on :4173)
URL=http://localhost:4173 node scripts/check-hero.mjs
URL=http://localhost:4173 node scripts/check-polish.mjs
```
