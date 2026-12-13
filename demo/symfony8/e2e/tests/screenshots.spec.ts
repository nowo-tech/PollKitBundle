import { test, expect, type Page } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { FIXTURE_PLAN, login, waitForWebProfiler } from './helpers';

/** REQ-DEMO-013 — README screenshots (captured as PNG, converted to WebP by scripts/to-webp.mjs). */
const outDir = process.env.SCREENSHOT_DIR
  ? resolve(process.env.SCREENSHOT_DIR)
  : resolve(__dirname, '../../../../docs/images/demo');

/** The debug toolbar is fixed to the viewport, so a full-page capture would paint it across the page. */
async function hideDebugToolbar(page: Page): Promise<void> {
  await waitForWebProfiler(page);
  await page.addStyleTag({ content: '.sf-toolbar, .sf-minitoolbar { display: none !important; }' });
}

test.beforeAll(() => {
  mkdirSync(outDir, { recursive: true });
});

test.describe('Poll Kit screenshots', () => {
  test.use({ viewport: { width: 1280, height: 1000 } });

  test('plan page — the polls of a plan with the vote form and the results', async ({ page }) => {
    await login(page, 'member');
    await page.goto(FIXTURE_PLAN);
    const poll = page.getByTestId('poll-kit-card').filter({ has: page.getByRole('heading', { name: 'Where do we eat?' }) });
    if ((await poll.getByTestId('poll-kit-voted').count()) === 0) {
      await poll.getByRole('checkbox', { name: 'Seafood by the harbour', exact: true }).check();
      await poll.getByTestId('poll-kit-vote').click();
    }
    await expect(poll.getByTestId('poll-kit-results')).toBeVisible();
    await hideDebugToolbar(page);
    await page.screenshot({ path: resolve(outDir, 'plan-polls.png'), fullPage: true });
  });

  test('create page — the organiser writes a date poll', async ({ page }) => {
    await login(page, 'organiser');
    await page.goto('/polls/demo.plan/team-dinner/new');
    await page.getByLabel('Question').fill('Which evening works?');
    await page.getByLabel('Days').check();
    await page.getByLabel('Answers', { exact: true }).fill('2027-01-14\n2027-01-15\n2027-01-16');
    await hideDebugToolbar(page);
    await page.screenshot({ path: resolve(outDir, 'create-poll.png'), fullPage: true });
  });
});
