import { test, expect } from '@playwright/test';

test('student section navigation stays within the viewport and uses Inertia visits', async ({
  page,
}) => {
  await page.goto('/demo/student');
  const navigation = page.locator('nav');
  for (const width of [360, 768, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    for (const locale of ['ar', 'en']) {
      if ((await page.locator('html').getAttribute('lang')) !== locale)
        await page.getByTestId('language-switch').click();
      for (const dark of [false, true]) {
        if ((await page.locator('html').getAttribute('class'))?.includes('dark') !== dark)
          await page.getByTestId('theme-trigger').click();
        expect(
          await navigation.evaluate((element) => element.scrollWidth <= element.clientWidth),
        ).toBe(true);
        for (const link of await navigation.getByRole('link').all()) {
          const box = await link.boundingBox();
          expect(box).not.toBeNull();
          expect(box!.x).toBeGreaterThanOrEqual(0);
          expect(box!.x + box!.width).toBeLessThanOrEqual(width);
        }
      }
    }
  }
  const documents: string[] = [];
  page.on('request', (request) => {
    if (request.isNavigationRequest() && request.frame() === page.mainFrame())
      documents.push(request.url());
  });
  await navigation.locator('a[href="/demo/student/profile"]').click();
  await expect(page).toHaveURL(/\/demo\/student\/profile$/);
  expect(documents).toEqual([]);
  await navigation.locator('a[href="/demo/student"]').click();
  await expect(page).toHaveURL(/\/demo\/student$/);
  expect(documents).toEqual([]);
});
