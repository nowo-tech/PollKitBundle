import { expect, type Page } from '@playwright/test';

/** The demo users (config/packages/security.yaml); every one has the password "demo". */
export type DemoUser = 'organiser' | 'member' | 'member2';

/** Plan of the fixtures: one text poll and one date poll (bin/console app:demo:fixtures). */
export const FIXTURE_PLAN = '/plans/weekend-trip';

/** Wait until the Symfony Web Debug Toolbar has finished loading (dev chrome; optional outside dev). */
export async function waitForWebProfiler(page: Page): Promise<void> {
  await page.waitForSelector('.sf-toolbar', { state: 'visible', timeout: 20000 }).catch(() => undefined);
  await page
    .waitForFunction(
      () => {
        const bar = document.querySelector('.sf-toolbar') as HTMLElement | null;
        return !bar || bar.offsetParent === null || !!document.querySelector('.sf-toolbar-block');
      },
      { timeout: 25000, polling: 250 },
    )
    .catch(() => undefined);
}

/** Signs in through the FormKit login form. */
export async function login(page: Page, user: DemoUser): Promise<void> {
  await page.goto('/login');
  await page.getByLabel('Username').fill(user);
  await page.getByLabel('Password').fill('demo');
  await page.getByTestId('login-form').getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByTestId('demo-plans')).toBeVisible();
}

/** Local date (Y-m-d) `days` days from today. */
export function day(days: number): string {
  const d = new Date();
  d.setDate(d.getDate() + days);
  return d.toISOString().slice(0, 10);
}
