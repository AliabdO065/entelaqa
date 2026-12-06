import { test, expect, type Page } from '@playwright/test';
import { setTheme } from './helpers';

test.use({ trace: 'off' });
async function login(page: Page, admin = true) {
  test.skip(!process.env.AUTH_MANAGEMENT_PASSWORD, 'Requires disposable scalability fixtures.');
  await page.goto(admin ? '/admin/login' : '/sample-alpha/login');
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
  await page.getByRole('textbox', { name: 'Mobile number', exact: true }).fill('+9990000000001');
  await page.getByLabel(/^Password\s*\*?$/).fill(process.env.AUTH_MANAGEMENT_PASSWORD!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(admin ? '/admin' : '/sample-alpha/dashboard', { timeout: 15000 });
}

test('admin workspace choices page, search and retain the selected management context', async ({
  page,
}) => {
  await login(page);
  await page.goto('/admin/students');
  const picker = page.getByRole('combobox', { name: 'Teachers & workspaces', exact: true });
  await expect(picker.locator('option')).toHaveCount(21);
  await page
    .getByTestId('workspace-choice-pages')
    .getByRole('link', { name: 'Next page', exact: true })
    .click();
  await expect(page).toHaveURL(/workspace_page=2/);
  await picker.selectOption({ index: 1 });
  const chosen = await picker.inputValue();
  await expect(page).toHaveURL(new RegExp(`workspace=${chosen}`));
  await page
    .getByRole('searchbox', { name: 'Find a teacher or workspace', exact: true })
    .fill('Directory fixture 45');

  await expect(picker.locator('option')).toHaveCount(3);
  await expect(picker).toHaveValue(chosen);
  await expect(
    picker.getByRole('option', { name: 'Directory fixture 45', exact: true }),
  ).toBeAttached();
});

test('identifier modes remain usable on mobile desktop Arabic English light dark', async ({
  page,
}) => {
  test.setTimeout(120000);
  await login(page, false);
  await page.goto('/sample-alpha/students');
  await page.getByRole('combobox', { name: 'Search by', exact: true }).selectOption('mobile');
  await expect(page.locator('main input[type="search"]').first()).toHaveAttribute('dir', 'ltr');
  await page
    .getByRole('searchbox', { name: 'Name, mobile, link, group or grade level', exact: true })
    .fill('+9990000000011');

  await expect(page.getByRole('link', { name: 'Fictional Learner 1', exact: true })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Fictional Learner 2', exact: true })).toHaveCount(0);
  for (const width of [320, 768, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    for (const locale of ['ar', 'en']) {
      if ((await page.locator('html').getAttribute('lang')) !== locale)
        await page.getByTestId('language-switch').click();
      for (const theme of ['light', 'dark'] as const) {
        await setTheme(page, theme);
        expect(
          await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
        ).toBe(true);
        if (width === 320 && locale === 'ar' && theme === 'dark')
          await page.screenshot({ path: '.tools/qa/scalability-student-320-ar.png' });
      }
    }
  }
});
