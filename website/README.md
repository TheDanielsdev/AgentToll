# AgentToll Marketing Website

Static marketing site for **AgentToll** (`v0.3.1-beta`), built with Vite + React + TypeScript + Tailwind CSS.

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
VITE_SITE_URL=https://agenttoll.pages.dev npm run build
```

PowerShell:

```powershell
cd website
$env:VITE_SITE_URL = "https://agenttoll.pages.dev"
npm run build
```

## Release Version Single Source of Truth

Version and release URLs live in [`src/version.ts`](src/version.ts) (`VERSION`, `REPO_URL`, `RELEASE_URL`, `ZIP_NAME`, `ZIP_URL`) and are shared by both the React app (`src/content.ts`) and the Vite build (`vite.config.ts` -> `dist/llms.txt`).

## Cloudflare Pages Deployment

In the Cloudflare Pages dashboard (**Workers & Pages -> Create -> Pages -> Connect to Git**):

- **Repository:** `TheDanielsdev/AgentToll`
- **Production branch:** `master`
- **Root directory:** `website`
- **Build command:** `npm run build`
- **Build output directory:** `dist`
- **Environment variable (Production & Preview):** `VITE_SITE_URL` = `https://your-domain.example` (or your `*.pages.dev` URL, without a trailing slash)

`wrangler.jsonc` (`pages_build_output_dir: "dist"`) and `public/_headers` (UTF-8 `text/plain` for `/llms.txt` and cache headers for `/og.png`) match these settings.

## Verification Scripts

```bash
# Verify Base Sepolia receipts on-chain via https://sepolia.base.org
node scripts/verify-proofs.mjs

# Verify all external links in built dist/ (run after npm run build)
node scripts/check-links.mjs

# Hero & layout Playwright checks (against vite preview on :4173)
URL=http://localhost:4173 node scripts/check-hero.mjs
URL=http://localhost:4173 node scripts/check-polish.mjs
```
