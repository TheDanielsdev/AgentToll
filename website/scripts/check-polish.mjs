import { chromium } from 'playwright';
import path from 'node:path';

const URL = process.env.URL || 'http://localhost:5173';
const OUT_DIR = path.resolve('screenshots');
const VIEWPORTS = [
  [1440, 900],
  [1024, 768],
  [820, 1180],
  [390, 844],
];

const browser = await chromium.launch({ channel: 'chromium' });
let failures = 0;

for (const [w, h] of VIEWPORTS) {
  const page = await browser.newPage({ viewport: { width: w, height: h } });
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('console', (m) => {
    if (m.type() === 'error') errors.push(m.text());
  });

  await page.goto(URL, { waitUntil: 'networkidle' });
  await page.waitForTimeout(350);

  // 1. Horizontal page overflow
  const overflow = await page.evaluate(() => ({
    sw: document.documentElement.scrollWidth,
    cw: document.documentElement.clientWidth,
  }));
  if (overflow.sw > overflow.cw) {
    failures++;
    console.error(`FAIL ${w}x${h}: horizontal page overflow (${overflow.sw} > ${overflow.cw})`);
  }

  // 2. Clipped code blocks (outside hero)
  const clipped = await page.evaluate(() => {
    const pres = Array.from(document.querySelectorAll('main section:not([aria-label="Hero"]) pre'));
    return pres
      .filter((p) => getComputedStyle(p.closest('[role="tabpanel"]') || p).visibility !== 'hidden')
      .map((p) => ({ sw: p.scrollWidth, cw: p.clientWidth, text: p.textContent?.slice(0, 40) }))
      .filter((x) => x.sw > x.cw + 2);
  });
  if (clipped.length) {
    failures++;
    console.error(`FAIL ${w}x${h}: clipped code block(s): ${JSON.stringify(clipped)}`);
  }

  // 3. Tab layout shift on #see-402 and #quickstart
  for (const [secId, nextSel] of [
    ['#see-402', '#features'],
    ['#quickstart', '#limits'],
  ]) {
    const beforeY = await page.locator(nextSel).evaluate((el) => el.getBoundingClientRect().top + window.scrollY);
    const tabs = page.locator(`${secId} [role="tab"]`);
    const count = await tabs.count();
    for (let i = 0; i < count; i++) {
      await tabs.nth(i).click();
      const afterY = await page.locator(nextSel).evaluate((el) => el.getBoundingClientRect().top + window.scrollY);
      if (Math.abs(afterY - beforeY) > 1) {
        failures++;
        console.error(`FAIL ${w}x${h}: layout shift on ${secId} tab ${i} (${beforeY} -> ${afterY})`);
      }
    }
  }

  // 4. Scroll-spy check
  await page.locator('#features').scrollIntoViewIfNeeded();
  await page.waitForTimeout(150);
  const spyActive = await page.evaluate(() => {
    const active = document.querySelector('header nav a[aria-current="location"]');
    return active ? active.getAttribute('href') : null;
  });
  if (w >= 1024 && !spyActive) {
    failures++;
    console.error(`FAIL ${w}x${h}: scroll-spy did not mark an active nav link`);
  }

  if (w === 1440 || w === 390) {
    await page.locator('#see-402').scrollIntoViewIfNeeded();
    await page.waitForTimeout(150);
    await page.screenshot({ path: path.join(OUT_DIR, `polish-402-${w}x${h}.png`) });

    await page.locator('footer').scrollIntoViewIfNeeded();
    await page.waitForTimeout(150);
    await page.screenshot({ path: path.join(OUT_DIR, `polish-closing-${w}x${h}.png`) });

    await page.locator('text=Built for both sides').scrollIntoViewIfNeeded();
    await page.waitForTimeout(150);
    await page.screenshot({ path: path.join(OUT_DIR, `polish-sides-${w}x${h}.png`) });
  }

  if (errors.length) {
    failures++;
    console.error(`FAIL ${w}x${h}: console/page errors: ${errors.join('; ')}`);
  } else {
    console.log(`PASS ${w}x${h}: no overflow, no clipped code, 0px tab shift, scroll-spy=${spyActive}`);
  }

  await page.close();
}

await browser.close();
process.exit(failures > 0 ? 1 : 0);
