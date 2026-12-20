import { chromium } from 'playwright';
import path from 'node:path';

const PUB = path.resolve('public');
const browser = await chromium.launch({ channel: 'chromium' });

// 1. OG image (1200x630)
const ogPage = await browser.newPage({ viewport: { width: 1200, height: 630 } });
await ogPage.setContent(`
<!doctype html>
<html>
<body style="margin:0;width:1200px;height:630px;background:#161616;color:#f2f2f2;font-family:system-ui,-apple-system,sans-serif;display:flex;align-items:center;justify-content:center;">
  <div style="width:1104px;height:534px;border:1px solid rgba(255,255,255,0.16);background:#1b1b1b;position:relative;padding:56px 64px;box-sizing:border-box;display:flex;flex-direction:column;justify-content:space-between;">
    <div style="display:flex;align-items:center;justify-content:space-between;">
      <div style="display:flex;align-items:center;gap:14px;">
        <span style="display:inline-flex;align-items:center;justify-content:center;width:42px;height:42px;border:1.5px solid #FFB224;color:#FFB224;font-family:monospace;font-size:16px;font-weight:700;border-radius:3px;">402</span>
        <span style="font-size:24px;font-weight:700;letter-spacing:-0.02em;">AgentToll</span>
      </div>
      <span style="font-family:monospace;font-size:14px;color:#FFB224;border:1px solid rgba(255,178,36,0.45);background:rgba(255,178,36,0.1);padding:6px 12px;border-radius:3px;">Open-source beta · testnet</span>
    </div>
    <div>
      <p style="font-family:monospace;font-size:16px;color:#FFB224;margin:0 0 14px;">// HTTP 402 · x402 v2 · BASE SEPOLIA</p>
      <h1 style="font-size:60px;line-height:1.05;letter-spacing:-0.03em;margin:0 0 18px;max-width:880px;">Make AI crawlers pay for your content.</h1>
      <p style="font-size:22px;line-height:1.45;color:#a4a4ad;margin:0;max-width:840px;">Open-source WordPress middleware. Answers AI crawlers with HTTP 402 Payment Required and settles x402 v2 payments before serving posts.</p>
    </div>
    <div style="display:flex;align-items:center;justify-content:space-between;border-top:1px solid rgba(255,255,255,0.12);padding-top:20px;font-family:monospace;font-size:15px;color:#8d8d96;">
      <span>GPL-2.0-or-later · WordPress 6.0+ · PHP 8.1+</span>
      <span style="color:#4ADE9C;">Verified on Base Sepolia (x402.org · PayAI · Circle)</span>
    </div>
  </div>
</body>
</html>
`);
await ogPage.screenshot({ path: path.join(PUB, 'og.png') });
await ogPage.close();

// 2. Favicons (32x32 and 180x180)
for (const [name, size, fs] of [
  ['favicon-32x32.png', 32, 11.5],
  ['apple-touch-icon.png', 180, 62],
]) {
  const p = await browser.newPage({ viewport: { width: size, height: size } });
  await p.setContent(`
    <body style="margin:0;width:${size}px;height:${size}px;background:#161616;display:flex;align-items:center;justify-content:center;">
      <div style="width:${size - 4}px;height:${size - 4}px;border:${size > 40 ? 6 : 2}px solid #FFB224;border-radius:${size > 40 ? 16 : 3}px;display:flex;align-items:center;justify-content:center;font-family:monospace;font-weight:700;font-size:${fs}px;color:#FFB224;box-sizing:border-box;">402</div>
    </body>
  `);
  await p.screenshot({ path: path.join(PUB, name) });
  await p.close();
}

await browser.close();
console.log('Generated og.png, favicon-32x32.png, apple-touch-icon.png');
