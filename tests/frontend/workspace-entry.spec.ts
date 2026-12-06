import { test, expect } from '@playwright/test';
import { setTheme } from './helpers';

test('teacher workspace navigation opens the real sign-in page on desktop and mobile', async ({
  page,
}) => {
  for (const width of [1440, 390]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/physics-studio');
    if ((await page.locator('html').getAttribute('lang')) !== 'en')
      await page.getByTestId('language-switch').click();
    const response = page.waitForResponse(
      (r) => r.request().method() === 'GET' && r.url().endsWith('/physics-studio/login'),
    );
    if (width < 1024) {
      await page.getByTestId('marketing-menu').click();
      await page
        .getByRole('dialog')
        .getByRole('link', { name: 'Workspace login', exact: true })
        .click();
    } else {
      await page
        .locator('header')
        .getByRole('link', { name: 'Workspace login', exact: true })
        .click();
    }
    expect((await response).status()).toBe(200);
    await expect(page).toHaveURL('/physics-studio/login');
    await expect(page.getByTestId('login-form')).toBeVisible();
    await expect(page.locator('iframe')).toHaveCount(0);
    await page.getByTestId('language-switch').click();
    await setTheme(page, 'dark');
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
      true,
    );
    await page.screenshot({ path: `.tools/qa/teacher-entry-${width}.png` });
  }
});

test('unavailable workspaces show a bilingual branded error with the correct status', async ({
  page,
}) => {
  const response = await page.goto('/not-an-active-space/login');
  expect(response?.status()).toBe(404);
  await expect(page.locator('iframe')).toHaveCount(0);
  await expect(page.locator('main')).toContainText('404');
  for (const language of ['ar', 'en']) {
    if ((await page.locator('html').getAttribute('lang')) !== language)
      await page.getByTestId('language-switch').click();
    await expect(page.getByRole('heading')).toHaveText(
      language === 'ar' ? 'هذه الصفحة غير متاحة' : 'This page is unavailable',
    );
    await expect(
      page.getByRole('link', {
        name: language === 'ar' ? 'زيارة الموقع' : 'Visit website',
        exact: true,
      }),
    ).toBeVisible();
  }
});
