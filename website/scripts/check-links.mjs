import fs from 'node:fs';
import path from 'node:path';

const distDir = path.resolve('dist');
if (!fs.existsSync(distDir)) {
  console.error('dist/ does not exist. Run npm run build first.');
  process.exit(1);
}

const urls = new Set();

// 1. Real metadata/link tags from dist/index.html (skip rel="preconnect")
const indexHtml = fs.readFileSync(path.join(distDir, 'index.html'), 'utf8');
for (const m of indexHtml.matchAll(/<(?:link|meta|a)\b[^>]*?(?:href|content)=["'](https?:\/\/[^"']+)["'][^>]*>/gi)) {
  if (/rel=["']preconnect["']/i.test(m[0])) continue;
  urls.add(m[1]);
}

// 2. Links from dist/llms.txt, dist/robots.txt, dist/sitemap.xml
for (const file of ['llms.txt', 'robots.txt', 'sitemap.xml']) {
  const p = path.join(distDir, file);
  if (!fs.existsSync(p)) continue;
  for (const m of fs.readFileSync(p, 'utf8').matchAll(/https?:\/\/[^\s"'<>`\\)]+/g)) {
    const u = m[0].replace(/[.,;]+$/, '');
    if (u.includes('sitemaps.org/schemas')) continue;
    urls.add(u);
  }
}

// 3. External links in the built JS bundle (from content.ts / version.ts)
const assetsDir = path.join(distDir, 'assets');
if (fs.existsSync(assetsDir)) {
  for (const f of fs.readdirSync(assetsDir)) {
    if (!f.endsWith('.js')) continue;
    const js = fs.readFileSync(path.join(assetsDir, f), 'utf8');
    for (const m of js.matchAll(/https:\/\/github\.com\/[^\s"'`\\)]+/g)) {
      urls.add(m[0].replace(/[.,;]+$/, ''));
    }
  }
}

const filtered = [...urls].filter((u) => {
  if (u.startsWith('https://sepolia.basescan.org/')) return false;
  if (process.env.VITE_SITE_URL && u.startsWith(process.env.VITE_SITE_URL.replace(/\/+$/, ''))) return false;
  return true;
});

let failures = 0;
for (const u of filtered.sort()) {
  try {
    const res = await fetch(u, { method: 'HEAD', redirect: 'manual' });
    const status = res.status;
    if (status === 405 || status === 501) {
      const resGet = await fetch(u, { method: 'GET', redirect: 'manual' });
      console.log(`${resGet.status} GET  ${u}`);
      if (resGet.status < 200 || resGet.status >= 400) failures++;
    } else {
      console.log(`${status} HEAD ${u}`);
      if (status < 200 || status >= 400) failures++;
    }
  } catch (err) {
    console.error(`ERR  ${u}: ${err.message}`);
    failures++;
  }
}

if (failures > 0) {
  console.error(`Link check failed: ${failures} failing URL(s).`);
  process.exit(1);
}
console.log(`Link check passed (${filtered.length} URLs verified).`);
