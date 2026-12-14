import { test, expect, type Page } from '@playwright/test';
import { FIXTURE_PLAN, day, login } from './helpers';

/**
 * REQ-DEMO-013 — the main path of the demo with both profiles: the organiser (ROLE_ADMIN) creates a text and a date
 * poll from a plan page and closes one; members (ROLE_USER) vote, change the vote, see results per policy and are
 * refused the manager pages; unknown plans and other subject kinds answer 404. The database is shared between runs,
 * so every assertion targets the polls of the fixtures or the polls this run creates.
 */
test.describe.configure({ mode: 'serial' });

const run = Date.now().toString(36);
const textQuestion = `Starter or dessert? ${run}`;
const dateQuestion = `Which evening? ${run}`;

function card(page: Page, question: string) {
  return page.getByTestId('poll-kit-card').filter({ has: page.getByRole('heading', { name: question }) });
}

test.describe('Poll Kit demo', () => {
  test('the overview lists the plans and the profiles', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByTestId('demo-plan-weekend-trip')).toContainText('demo.plan:weekend-trip');
    await expect(page.getByTestId('demo-plan-team-dinner')).toContainText('demo.plan:team-dinner');
    await expect(page.getByTestId('demo-profiles')).toContainText('organiser');
    await expect(page.getByTestId('demo-profiles')).toContainText('member2');
  });

  test('plan pages and poll pages need a login', async ({ request }) => {
    for (const path of [FIXTURE_PLAN, '/polls/demo.plan/weekend-trip']) {
      const response = await request.get(path, { maxRedirects: 0 });
      expect(response.status()).toBe(302);
      expect(response.headers()['location']).toContain('/login');
    }
  });

  test('sign out is a POST with a CSRF token; GET /logout logs nobody out', async ({ page }) => {
    await login(page, 'member');
    const form = page.getByTestId('demo-logout-form');
    await expect(form).toHaveAttribute('method', /post/i);
    await expect(form.locator('input[name="_csrf_token"]')).toHaveCount(1);
    expect((await page.request.get('/logout', { maxRedirects: 0 })).status()).toBe(405);
    await page.goto(FIXTURE_PLAN);
    await expect(page.getByTestId('demo-logout')).toBeVisible();
    await page.getByTestId('demo-logout').click();
    await expect(page.getByTestId('demo-logout')).toHaveCount(0);
    const response = await page.request.get(FIXTURE_PLAN, { maxRedirects: 0 });
    expect(response.status()).toBe(302);
    expect(response.headers()['location']).toContain('/login');
  });

  test('a wrong password is refused with an error', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Username').fill('organiser');
    await page.getByLabel('Password').fill('wrong');
    await page.getByTestId('login-form').getByRole('button', { name: 'Sign in' }).click();
    await expect(page.getByRole('alert')).toContainText('incorrect');
  });

  test('the organiser sees the demo polls with the manager actions', async ({ page }) => {
    await login(page, 'organiser');
    await page.goto(FIXTURE_PLAN);
    const polls = page.getByTestId('poll-kit-subject-polls');
    await expect(card(page, 'Where do we eat?')).toBeVisible();
    await expect(card(page, 'Which day do we leave?')).toBeVisible();
    await expect(polls.getByTestId('poll-kit-create')).toBeVisible();
    await expect(card(page, 'Where do we eat?').getByTestId('poll-kit-edit')).toBeVisible();
    await expect(card(page, 'Where do we eat?').getByTestId('poll-kit-close')).toBeVisible();
  });

  test('the organiser creates a text poll and a date poll on a plan', async ({ page }) => {
    await login(page, 'organiser');
    await page.goto('/plans/team-dinner');
    await page.getByTestId('poll-kit-subject-polls').getByTestId('poll-kit-create').click();
    await expect(page).toHaveURL(/\/polls\/demo\.plan\/team-dinner\/new/);
    await page.getByLabel('Question').fill(textQuestion);
    await page.getByLabel('Answers', { exact: true }).fill('Starter\nDessert\nBoth');
    await page.getByLabel('Several answers').check();
    await page.getByLabel('Maximum answers per person').fill('2');
    await page.getByRole('button', { name: 'New poll' }).click();
    await expect(page).toHaveURL(/\/polls\/demo\.plan\/team-dinner\/[0-9a-f-]{36}$/);
    await expect(card(page, textQuestion)).toHaveAttribute('data-status', 'open');

    await page.goto('/polls/demo.plan/team-dinner/new');
    await page.getByLabel('Question').fill(dateQuestion);
    await page.getByLabel('Days').check();
    await page.getByLabel('Answers', { exact: true }).fill(`${day(10)}\n${day(11)}`);
    await page.getByLabel('Who sees the results, and when').selectOption('after_close');
    await page.getByRole('button', { name: 'New poll' }).click();
    await expect(card(page, dateQuestion)).toHaveAttribute('data-status', 'open');

    await page.goto('/plans/team-dinner');
    await expect(card(page, textQuestion)).toBeVisible();
    await expect(card(page, dateQuestion)).toBeVisible();
  });

  test('a member votes, changes the vote and sees the results after voting', async ({ page }) => {
    await login(page, 'member');
    await page.goto('/plans/team-dinner');
    const poll = card(page, textQuestion);
    await expect(poll.getByTestId('poll-kit-results-hidden')).toBeVisible();
    await poll.getByRole('checkbox', { name: 'Starter', exact: true }).check();
    await poll.getByTestId('poll-kit-vote').click();
    await expect(page).toHaveURL(/\/plans\/team-dinner$/);
    await expect(poll.getByTestId('poll-kit-voted')).toBeVisible();
    await expect(poll.getByTestId('poll-kit-results')).toBeVisible();
    await expect(poll.getByTestId('poll-kit-result')).toHaveCount(3);
    await expect(poll.getByTestId('poll-kit-voters').first()).toContainText('Marco');

    await poll.getByRole('checkbox', { name: 'Starter', exact: true }).uncheck();
    await poll.getByRole('checkbox', { name: 'Dessert', exact: true }).check();
    await poll.getByRole('checkbox', { name: 'Both', exact: true }).check();
    await poll.getByTestId('poll-kit-vote').click();
    await expect(poll.getByRole('checkbox', { name: 'Starter', exact: true })).not.toBeChecked();
    await expect(poll.getByRole('checkbox', { name: 'Dessert', exact: true })).toBeChecked();
    await expect(poll.getByRole('checkbox', { name: 'Both', exact: true })).toBeChecked();
    await expect(poll.getByTestId('poll-kit-results')).toHaveAttribute('data-final', 'false');
  });

  test('a second member votes on the date poll; results stay hidden until the close', async ({ page }) => {
    await login(page, 'member2');
    await page.goto('/plans/team-dinner');
    const poll = card(page, dateQuestion);
    await poll.getByRole('radio').first().check();
    await poll.getByTestId('poll-kit-vote').click();
    await expect(poll.getByTestId('poll-kit-voted')).toBeVisible();
    await expect(poll.getByTestId('poll-kit-results-hidden')).toBeVisible();
    await expect(poll.getByTestId('poll-kit-results')).toHaveCount(0);
  });

  test('a member votes on the fixture polls of the plan page', async ({ page }) => {
    await login(page, 'member2');
    await page.goto(FIXTURE_PLAN);
    const poll = card(page, 'Where do we eat?');
    await poll.getByRole('checkbox', { name: 'Paella on the beach', exact: true }).check();
    await poll.getByTestId('poll-kit-vote').click();
    await expect(poll.getByTestId('poll-kit-results')).toBeVisible();
    await expect(poll.getByRole('checkbox', { name: 'Paella on the beach', exact: true })).toBeChecked();
  });

  test('members are refused the manager pages and actions', async ({ page }) => {
    await login(page, 'member');
    await page.goto('/plans/team-dinner');
    await expect(page.getByTestId('poll-kit-subject-polls')).toBeVisible();
    await expect(page.getByTestId('poll-kit-create')).toHaveCount(0);
    // A voter only gets "withdraw" in the actions; the manager actions are the organiser's.
    for (const action of ['poll-kit-edit', 'poll-kit-close', 'poll-kit-delete']) {
      await expect(card(page, textQuestion).getByTestId(action)).toHaveCount(0);
    }
    const href = await card(page, textQuestion).getByRole('heading').getByRole('link').getAttribute('href');
    expect(href).toMatch(/\/polls\/demo\.plan\/team-dinner\/[0-9a-f-]{36}$/);

    for (const path of ['/polls/demo.plan/team-dinner/new', `${href}/edit`, `${href}/close`]) {
      const response = await page.request.get(path, { maxRedirects: 0 });
      expect(response.status(), `${path}: ${(await response.text()).match(/<title>[^<]*/)?.[0]}`).toBe(403);
    }
  });

  test('unknown plans and other subject kinds answer 404', async ({ page }) => {
    await login(page, 'organiser');
    expect((await page.request.get('/plans/no-such-plan')).status()).toBe(404);
    expect((await page.request.get('/polls/demo.plan/no-such-plan')).status()).toBe(404);
    expect((await page.request.get('/polls/other.kind/weekend-trip')).status()).toBe(404);
    expect((await page.request.get('/polls/demo.plan/weekend-trip/00000000-0000-7000-8000-000000000000')).status()).toBe(404);
  });

  test('the organiser closes the date poll and the results become final for everyone', async ({ page, browser }) => {
    await login(page, 'organiser');
    await page.goto('/plans/team-dinner');
    const poll = card(page, dateQuestion);
    await poll.getByTestId('poll-kit-close').click();
    const dialog = page.locator('dialog[open]');
    await expect(dialog).toBeVisible();
    await dialog.getByRole('button', { name: 'Close poll' }).click();
    await expect(poll).toHaveAttribute('data-status', 'closed');
    await expect(poll.getByTestId('poll-kit-results')).toHaveAttribute('data-final', 'true');

    const context = await browser.newContext();
    const member = await context.newPage();
    await login(member, 'member2');
    await member.goto('/plans/team-dinner');
    const seen = card(member, dateQuestion);
    await expect(seen).toHaveAttribute('data-status', 'closed');
    await expect(seen.getByTestId('poll-kit-results')).toHaveAttribute('data-final', 'true');
    await expect(seen.getByTestId('poll-kit-ballot')).toHaveCount(0);
    await context.close();
  });
});
