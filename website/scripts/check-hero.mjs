import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const URL = process.env.URL || 'http://localhost:5173';
const OUT_DIR = path.resolve('screenshots');
fs.mkdirSync(OUT_DIR, { recursive: true });

const VIEWPORTS = [
  [1920, 1080],
  [1440, 900],
  [1363, 680],
  [1280, 720],
  [1024, 768],
  [820, 1180],
  [390, 844],
];

function intersects(a, b, pad = 0) {
  return !(
    a.right <= b.left + pad ||
    a.left >= b.right - pad ||
    a.bottom <= b.top + pad ||
    a.top >= b.bottom - pad
  );
}

const browser = await chromium.launch({ channel: 'chromium' });
let failures = 0;

for (const [width, height] of VIEWPORTS) {
  const page = await browser.newPage({ viewport: { width, height } });
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('console', (msg) => {
    if (msg.type() === 'error') errors.push(msg.text());
  });

  await page.goto(URL, { waitUntil: 'networkidle' });
  await page.waitForTimeout(450);

  const report = await page.evaluate((isDesktop) => {
    const visible = (el) => {
      const r = el.getBoundingClientRect();
      return r.width > 0 && r.height > 0 && getComputedStyle(el).display !== 'none';
    };

    const textEl = document.querySelector(
      isDesktop
        ? '[data-textzone="desktop"], [data-textzone="hero"]'
        : '[data-textzone="mobile"], [data-textzone="hero"]'
    );
    const textRect = textEl ? textEl.getBoundingClientRect() : null;

    const avoidEls = Array.from(document.querySelectorAll('[data-avoid]')).filter(visible);
    const avoids = avoidEls.map((el) => ({
      name: el.getAttribute('data-avoid'),
      rect: el.getBoundingClientRect(),
    }));

    const labelEls = Array.from(document.querySelectorAll('[data-diagram-label]')).filter(visible);
    const labels = labelEls.map((el) => ({
      text: el.textContent.trim(),
      rect: el.getBoundingClientRect(),
    }));

    const svgEl =
      document.querySelector('[data-hero-diagram] svg') ||
      document.querySelector(isDesktop ? '.lg\\:block svg' : '.lg\\:hidden svg');
    const svgRect = svgEl ? svgEl.getBoundingClientRect() : null;

    return {
      h1Count: document.querySelectorAll('h1').length,
      textRect: textRect ? textRect.toJSON() : null,
      avoids: avoids.map((a) => ({ name: a.name, rect: a.rect.toJSON() })),
      labels: labels.map((l) => ({ text: l.text, rect: l.rect.toJSON() })),
      svgRect: svgRect ? svgRect.toJSON() : null,
      scrollWidth: document.documentElement.scrollWidth,
      clientWidth: document.documentElement.clientWidth,
    };
  }, width >= 1024);

  const shotPath = path.join(OUT_DIR, `hero-${width}x${height}.png`);
  await page.screenshot({ path: shotPath });

  const issues = [];
  if (errors.length) issues.push(`console/page errors: ${errors.join('; ')}`);
  if (report.h1Count !== 1) issues.push(`expected 1 <h1>, found ${report.h1Count}`);
  if (report.scrollWidth > report.clientWidth) {
    issues.push(`horizontal overflow (${report.scrollWidth} > ${report.clientWidth})`);
  }
  if (!report.textRect) {
    issues.push('missing [data-textzone]');
  } else if (width >= 1024) {
    for (const a of report.avoids) {
      if (intersects(report.textRect, a.rect, 2)) {
        issues.push(
          `[data-textzone] intersects [data-avoid="${a.name}"] (text=${JSON.stringify(report.textRect)} vs avoid=${JSON.stringify(a.rect)})`
        );
      }
    }
    if (report.textRect.bottom > height) {
      issues.push(`textzone bottom (${Math.round(report.textRect.bottom)}) exceeds viewport height (${height})`);
    }
  } else {
    if (report.svgRect && report.textRect.top < report.svgRect.bottom - 1) {
      issues.push(`mobile textzone top (${report.textRect.top}) above diagram bottom (${report.svgRect.bottom})`);
    }
  }

  for (let i = 0; i < report.labels.length; i++) {
    for (let j = i + 1; j < report.labels.length; j++) {
      if (intersects(report.labels[i].rect, report.labels[j].rect, 1)) {
        issues.push(`label "${report.labels[i].text}" intersects "${report.labels[j].text}"`);
      }
    }
  }

  if (issues.length) {
    failures++;
    console.error(`FAIL ${width}x${height}: ${issues.join(' | ')}`);
  } else {
    console.log(`PASS ${width}x${height} -> ${shotPath}`);
  }

  await page.close();
}

await browser.close();
process.exit(failures > 0 ? 1 : 0);
