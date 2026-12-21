import { defineConfig, loadEnv } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import fs from 'node:fs';
import path from 'node:path';
import { VERSION, REPO_URL, RELEASE_URL, ZIP_URL } from './src/version';

export default defineConfig(({ command, mode }) => {
  const env = loadEnv(mode, process.cwd(), '');
  const rawSiteUrl = (env.VITE_SITE_URL || process.env.VITE_SITE_URL || '').trim().replace(/\/+$/, '');

  if (command === 'build') {
    if (!rawSiteUrl) {
      throw new Error(
        'Missing VITE_SITE_URL environment variable. Set VITE_SITE_URL (e.g. https://agenttoll.pages.dev) before running vite build.'
      );
    }
    try {
      const parsed = new URL(rawSiteUrl);
      if (parsed.protocol !== 'https:' && parsed.protocol !== 'http:') {
        throw new Error('Invalid protocol');
      }
    } catch {
      throw new Error(`Invalid VITE_SITE_URL "${rawSiteUrl}". Expected an absolute http(s):// URL.`);
    }
  }

  const siteUrl = rawSiteUrl || 'http://localhost:5173';

  return {
    plugins: [
      react(),
      tailwindcss(),
      {
        name: 'agenttoll-site-meta-and-files',
        transformIndexHtml(html) {
          return html
            .replaceAll('__SITE_URL__', siteUrl)
            .replaceAll('__VERSION__', VERSION);
        },
        closeBundle() {
          if (command !== 'build') return;
          const distDir = path.resolve(process.cwd(), 'dist');
          const today = new Date().toISOString().slice(0, 10);

          fs.writeFileSync(
            path.join(distDir, 'robots.txt'),
            `User-agent: *\nAllow: /\n\nSitemap: ${siteUrl}/sitemap.xml\n`,
            'utf8'
          );

          fs.writeFileSync(
            path.join(distDir, 'sitemap.xml'),
            `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>${siteUrl}/</loc>
    <lastmod>${today}</lastmod>
    <changefreq>weekly</changefreq>
    <priority>1.0</priority>
  </url>
  <url>
    <loc>${siteUrl}/llms.txt</loc>
    <lastmod>${today}</lastmod>
    <changefreq>weekly</changefreq>
    <priority>0.6</priority>
  </url>
</urlset>
`,
            'utf8'
          );

          fs.writeFileSync(
            path.join(distDir, 'llms.txt'),
            `# AgentToll

> Open-source WordPress plugin (v${VERSION}, GPL-2.0-or-later) that detects AI crawlers and answers with HTTP 402 Payment Required using the x402 v2 standard.

## Status
- Current release: v${VERSION} (Base Sepolia testnet \`eip155:84532\` verified; mainnet locked behind \`AGENTTOLL_ENABLE_MAINNET\`).
- Fresh installs default to Monitor-only mode (logs AI crawlers without issuing 402 challenges).
- Verified live on Base Sepolia with x402.org, PayAI Network (free tier & \`payai_jwt\`), and Circle Facilitator Service.
- Coinbase CDP is supported in code (\`cdp_jwt\`), not yet live-tested. L402 is experimental (\`AGENTTOLL_EXPERIMENTAL\`), not enabled.

## Links
- Homepage: ${siteUrl}/
- Repository: ${REPO_URL}
- Release v${VERSION}: ${RELEASE_URL}
- Release ZIP: ${ZIP_URL}
`,
            'utf8'
          );
        },
      },
    ],
  };
});
