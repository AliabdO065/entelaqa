import { test, expect } from '@playwright/test';
test('desktop sidebar collapses without overflow in RTL and LTR', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/demo/dashboard');
  for (let i = 0; i < 2; i++) {
    const sidebar = page.locator('.app-sidebar:visible');
    await expect(sidebar).toHaveCSS('width', '252px');
    await sidebar
      .getByRole('button', {
        name: /Collapse sidebar|\u062a\u0635\u063a\u064a\u0631 \u0627\u0644\u0642\u0627\u0626\u0645\u0629/,
      })
      .click();
    await expect(sidebar).toHaveCSS('width', '80px');
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth),
    ).toBe(true);
    await sidebar
      .getByRole('button', {
        name: /Expand sidebar|\u062a\u0648\u0633\u064a\u0639 \u0627\u0644\u0642\u0627\u0626\u0645\u0629/,
      })
      .click();
    await expect(sidebar).toHaveCSS('width', '252px');
    await page.getByTestId('language-switch').click();
  }
  await page.setViewportSize({ width: 390, height: 844 });
  await expect(page.locator('.app-sidebar:visible')).toHaveCount(0);
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(
    true,
  );
});
