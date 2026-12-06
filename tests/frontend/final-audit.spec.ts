import { test, expect, type Page } from '@playwright/test';
import { setTheme } from './helpers';
async function login(page: Page, admin: boolean) {
  test.skip(!process.env.AUTH_MANAGEMENT_PASSWORD, 'Requires guarded disposable audit fixtures.');
  await page.goto(admin ? '/admin/login' : '/sample-alpha/login');
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
  await page.getByRole('textbox', { name: 'Mobile number', exact: true }).fill('+9990000000001');
  await page.getByLabel(/^Password\s*\*?$/).fill(process.env.AUTH_MANAGEMENT_PASSWORD!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(admin ? '/admin' : '/sample-alpha/dashboard');
}
test('real staff summaries remain scoped and responsive under the production CSP', async ({
  page,
}) => {
  test.setTimeout(180000);
  const errors: string[] = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('console', (m) => {
    if (m.type() === 'error' && /content security policy|refused to|violates/i.test(m.text()))
      errors.push(m.text());
  });
  for (const admin of [true, false]) {
    await login(page, admin);
    const response = await page.reload();
    expect(response?.headers()['x-frame-options']).toBe('DENY');
    expect(response?.headers()['content-security-policy']).toContain("script-src 'self'");
    await expect(page.getByTestId('staff-overview')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Recent activity', exact: true })).toBeVisible();
    if (!admin) {
      await expect(
        page.getByRole('heading', { name: 'Upcoming lessons', exact: true }),
      ).toBeVisible();
      await expect(
        page.getByRole('heading', { name: 'Attendance in the last 30 days', exact: true }),
      ).toBeVisible();
    }
    for (const width of [320, 390, 768, 1440]) {
      await page.setViewportSize({ width, height: 900 });
      for (const locale of ['ar', 'en']) {
        if ((await page.locator('html').getAttribute('lang')) !== locale)
          await page.getByTestId('language-switch').click();
        for (const theme of ['light', 'dark'] as const) {
          await setTheme(page, theme);
          expect(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
          ).toBe(true);
          if (
            (width === 390 || width === 1440) &&
            ((locale === 'ar' && theme === 'dark') || (locale === 'en' && theme === 'light'))
          )
            await page.screenshot({
              path: `.tools/qa/final-${admin ? 'admin' : 'teacher'}-${width}-${locale}.png`,
              fullPage: true,
              animations: 'disabled',
            });
        }
      }
    }
  }
  expect(errors).toEqual([]);
});
