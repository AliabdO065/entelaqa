import { test, expect, type Page } from '@playwright/test';
import { openWithPreferences, setTheme } from './helpers';

const password = process.env.AUTH_MANAGEMENT_PASSWORD;
test.skip(!password, 'Requires the guarded disposable marketing browser fixture.');

async function english(page: Page) {
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
}
async function login(page: Page, admin = true) {
  await page.goto(admin ? '/admin/login' : '/sample-alpha/login');
  await english(page);
  await page.getByRole('textbox', { name: 'Mobile number', exact: true }).fill('+9990000000001');
  await page.getByLabel(/^Password\s*\*?$/).fill(password!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(admin ? /\/admin$/ : /\/sample-alpha\/dashboard$/);
}
async function send(page: Page, path: string, name: string) {
  await page.goto(path);
  await english(page);
  const form = page.getByTestId('inquiry-form');
  await expect(form.getByTestId('preview-tools')).toHaveCount(0);
  await form.locator('button[type="submit"]').click();
  await expect(page.getByTestId('inquiry-errors')).toBeFocused();
  await form.getByRole('textbox', { name: 'Name', exact: true }).fill(name);
  await form.getByRole('textbox', { name: 'Mobile number', exact: true }).fill('01012345678');
  await form.getByRole('combobox', { name: /reaching out/ }).selectOption('parent');
  await form
    .getByRole('textbox', { name: 'Your message', exact: true })
    .fill('Fictional private inquiry about the available lessons.');
  // Exercise the real server's minimum fill-time protection, not a transport mock.
  await page.waitForTimeout(2100);
  const response = page.waitForResponse(
    (r) => r.request().method() === 'POST' && r.url().endsWith('/contact'),
  );
  await form.locator('button[type="submit"]').click();
  expect((await response).status()).toBe(201);
  await expect(form.getByRole('heading', { name: 'Your inquiry was received.' })).toBeVisible();
  expect(
    await page.evaluate(
      (value) =>
        JSON.stringify([history.state, { ...localStorage }, { ...sessionStorage }]).includes(value),
      name,
    ),
  ).toBe(false);
}

test('platform inquiry is stored, privately reviewed and updated by the admin', async ({
  page,
}) => {
  const name = `Platform Browser Visitor ${Date.now()}`;
  await send(page, '/', name);
  await login(page);
  await page.goto('/admin/contact');
  const card = page
    .locator('article')
    .filter({ has: page.getByRole('heading', { name, exact: true }) });
  await expect(card).toBeVisible();
  await card.getByRole('button').click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('combobox').selectOption('contacted');
  await dialog.getByRole('textbox').fill('Fictional staff-only follow-up note.');
  await dialog.getByRole('button', { name: 'Save status and notes' }).click();
  await expect(dialog).not.toBeVisible();
  await expect(card).toContainText('Contacted');
  await page.reload();
  await card.getByRole('button').click();
  await expect(page.getByRole('dialog').getByRole('textbox')).toHaveValue(
    'Fictional staff-only follow-up note.',
  );
});

test('teacher inquiry reaches the owner inbox and never the platform inbox', async ({ page }) => {
  const name = `Teacher Browser Visitor ${Date.now()}`;
  await send(page, '/sample-alpha', name);
  await login(page, false);
  await page.goto('/sample-alpha/contact');
  const card = page
    .locator('article')
    .filter({ has: page.getByRole('heading', { name, exact: true }) });
  await card.getByRole('button').click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('combobox').selectOption('converted');
  await dialog.getByRole('button', { name: 'Save status and notes' }).click();
  await expect(dialog).not.toBeVisible();
  await expect(card).toContainText('Converted');
  await login(page);
  await page.goto('/admin/contact');
  await expect(page.getByRole('heading', { name, exact: true })).toHaveCount(0);
});

test('admin saves bilingual public branding and contacts without exposing account contacts', async ({
  page,
}) => {
  await login(page);
  await page.goto('/admin/settings');
  const englishName = page.getByRole('textbox').nth(1);
  await englishName.fill('Fictional Public Platform');
  await page
    .getByRole('textbox', { name: 'Subtitle in English', exact: true })
    .fill('Learning with a clear path forward');
  await page
    .getByRole('textbox', { name: 'Public contact email', exact: true })
    .fill('public-browser@example.test');
  await page.getByRole('combobox', { name: 'Brand accent' }).selectOption('emerald');
  await page.getByRole('combobox', { name: 'Default public appearance' }).selectOption('dark');
  const response = page.waitForResponse(
    (r) => r.request().method() === 'POST' && r.url().endsWith('/admin/settings'),
  );
  await page.locator('button[type="submit"]').click();
  expect((await response).status()).toBe(200);
  await expect(page.getByRole('status').filter({ hasText: 'Settings saved.' })).toBeVisible();
  await page.goto('/');
  await expect(page.locator('html')).toHaveClass(/dark/);
  await page.getByTestId('theme-trigger').click();
  await page.reload();
  await expect(page.locator('html')).not.toHaveClass(/dark/);
  await expect(page.getByRole('heading', { level: 1 })).toContainText(
    'Learning with a clear path forward',
  );
  await expect(page.locator('footer')).toContainText('public-browser@example.test');
  await expect(page.locator('[data-accent="emerald"]')).toBeVisible();
  await expect(page.locator('meta[name="description"]')).toHaveAttribute('content', /.+/);
  await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href', /\/$/);
  await expect(page.locator('main')).not.toContainText('+9990000000001');
});

test('connected pages fit mobile and desktop in both languages and appearances', async ({
  page,
}) => {
  test.setTimeout(180000);
  const errors: string[] = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await login(page);
  for (const width of [320, 390, 768, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    for (const path of ['/', '/sample-alpha', '/admin/contact', '/admin/settings']) {
      await page.goto(path);
      if (path === '/admin/contact' && width < 640) {
        const search = await page.getByRole('searchbox').boundingBox();
        expect(search?.width).toBeGreaterThan(200);
      }
      for (const locale of ['en', 'ar']) {
        if (
          path !== '/admin/settings' &&
          (await page.locator('html').getAttribute('lang')) !== locale
        )
          await page.getByTestId('language-switch').click();
        if (path !== '/admin/settings')
          await expect(page.locator('html')).toHaveAttribute(
            'dir',
            locale === 'ar' ? 'rtl' : 'ltr',
          );
        for (const theme of ['light', 'dark'] as const) {
          if (path === '/admin/settings')
            await openWithPreferences(page, path, locale as 'ar' | 'en', theme);
          else await setTheme(page, theme);
          expect(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
            `${path} ${width} ${locale} ${theme}`,
          ).toBe(true);
          if (
            (width === 390 || width === 1440) &&
            ((locale === 'en' && theme === 'light') || (locale === 'ar' && theme === 'dark'))
          ) {
            await page.screenshot({
              path: `.tools/qa/connected-${path.replaceAll('/', '') || 'home'}-${width}-${locale}.png`,
              fullPage: true,
              animations: 'disabled',
            });
          }
        }
      }
      if (width === 390 && path === '/sample-alpha') {
        await english(page);
        await page.getByTestId('marketing-menu').click();
        const dialog = page.getByRole('dialog');
        await dialog.getByRole('link', { name: 'Get in touch', exact: true }).click();
        await expect(dialog).not.toBeVisible();
        await expect(page.locator('#contact')).toBeFocused();
        await expect(
          page.getByTestId('inquiry-form').getByRole('textbox').first(),
        ).toBeInViewport();
      }
    }
  }
  expect(errors).toEqual([]);
});
