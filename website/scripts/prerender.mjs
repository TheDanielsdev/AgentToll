import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const rootDir = process.cwd();
const distHtmlPath = path.join(rootDir, 'dist', 'index.html');
const ssrDir = path.join(rootDir, 'dist-ssr');
const ssrEntryPath = path.join(ssrDir, 'entry-server.js');

if (!fs.existsSync(distHtmlPath)) {
  throw new Error(`Missing ${distHtmlPath}. Run vite build first.`);
}
if (!fs.existsSync(ssrEntryPath)) {
  throw new Error(`Missing ${ssrEntryPath}. Run vite build --ssr first.`);
}

const { render } = await import(pathToFileURL(ssrEntryPath).href);
const appHtml = render();

if (!appHtml || !appHtml.includes('<h1')) {
  throw new Error('Prerendered HTML is empty or missing <h1>.');
}

const template = fs.readFileSync(distHtmlPath, 'utf8');
const placeholder = '<div id="root"></div>';
if (!template.includes(placeholder)) {
  throw new Error(`Expected ${placeholder} in dist/index.html`);
}

const outHtml = template.replace(placeholder, () => `<div id="root">${appHtml}</div>`);
fs.writeFileSync(distHtmlPath, outHtml, 'utf8');
fs.rmSync(ssrDir, { recursive: true, force: true });

console.log(`Prerendered dist/index.html (${appHtml.length} bytes of HTML)`);
