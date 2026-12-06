import { expect, type Page } from '@playwright/test';
export async function openWithPreferences(
  page: Page,
  path: string,
  locale: 'ar' | 'en',
  appearance: 'light' | 'dark',
) {
  // Route editors trap focus; set ordinary preference cookies before opening them.
  await page.context().addCookies([
    { name: 'athar_locale', value: locale, url: new URL('/', page.url()).href },
    { name: 'athar_appearance', value: appearance, url: new URL('/', page.url()).href },
  ]);
  await page.goto(path);
  await expect(page.locator('html')).toHaveAttribute('lang', locale);
  await expect(page.locator('html')).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr');
  if (appearance === 'dark') await expect(page.locator('html')).toHaveClass(/dark/);
  else await expect(page.locator('html')).not.toHaveClass(/dark/);
}
export async function setTheme(page: Page, theme: 'light' | 'dark') {
  if (
    (await page.locator('html').evaluate((el) => el.classList.contains('dark'))) !==
    (theme === 'dark')
  )
    await page.getByTestId('theme-trigger').click();
  if (theme === 'dark') await expect(page.locator('html')).toHaveClass(/dark/);
  else await expect(page.locator('html')).not.toHaveClass(/dark/);
}
