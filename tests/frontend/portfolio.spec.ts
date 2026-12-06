import { expect, test, type Page } from '@playwright/test';
import { openWithPreferences } from './helpers';
test.use({ trace: 'off' });
async function login(page: Page, student = false) {
  test.skip(!process.env.AUTH_MANAGEMENT_PASSWORD, 'Requires isolated fictional portfolios.');
  await page.context().clearCookies();
  await page.goto('/sample-alpha/login');
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
  await page
    .getByRole('textbox', { name: 'Mobile number', exact: true })
    .fill(student ? '+9990000000011' : '+9990000000001');
  await page.getByLabel(/^Password\s*\*?$/).fill(process.env.AUTH_MANAGEMENT_PASSWORD!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(student ? '/sample-alpha/learner-1' : '/sample-alpha/dashboard');
  await page.goto('/sample-alpha/portfolio/settings');
}
test('student edits own independent portfolio in a centered dialog and guest sees only public content', async ({
  page,
}) => {
  await login(page, true);
  await page.getByRole('button', { name: 'Customize portfolio', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  await dialog.getByLabel('Public name in English', { exact: false }).fill('Nour Creative');
  await dialog.getByLabel('Short name or initials', { exact: false }).fill('NC');
  await dialog.getByRole('button', { name: 'Save portfolio', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(page.getByRole('status')).toContainText('saved');
  await page.context().clearCookies();
  await openWithPreferences(page, '/p/fictional-nour', 'en', 'light');
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Nour Creative');
  await expect(page.getByRole('main')).not.toContainText('sample-alpha');
  await expect(page.getByText('Clear digital experiences', { exact: true })).toBeVisible();
});
test('public teacher/student portfolios fit both languages and themes at mobile tablet and desktop sizes', async ({
  page,
}) => {
  test.setTimeout(180000);
  await page.goto('/sample-alpha');
  test.skip(!process.env.AUTH_MANAGEMENT_PASSWORD, 'Requires isolated fictional portfolios.');
  for (const path of ['/sample-alpha', '/p/fictional-nour'])
    for (const width of [360, 768, 1440])
      for (const locale of ['ar', 'en'] as const)
        for (const theme of ['light', 'dark'] as const) {
          await page.setViewportSize({ width, height: 900 });
          await openWithPreferences(page, path, locale, theme);
          await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
          await expect(page.locator('html')).toHaveAttribute(
            'dir',
            locale === 'ar' ? 'rtl' : 'ltr',
          );
          expect(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
          ).toBe(true);
          if (width !== 768 && theme === (locale === 'ar' ? 'dark' : 'light')) {
            await page.evaluate(() => document.fonts.ready);
            await page.waitForTimeout(1000);
            await page.screenshot({
              path: `.tools/qa/portfolio-${path.includes('/p/') ? 'student' : 'teacher'}-${width}-${locale}.png`,
              fullPage: true,
            });
          }
        }
});
test('teacher contact anchor, keyboard editor footer and reduced motion remain accessible on mobile', async ({
  page,
}) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/sample-alpha');
  await openWithPreferences(page, '/sample-alpha', 'en', 'light');
  await page.getByRole('link', { name: 'Get in touch', exact: true }).first().click();
  await expect(page.locator('#contact')).toBeInViewport();
  await login(page);
  await page.getByRole('button', { name: 'Customize portfolio', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(
    dialog.getByRole('button', { name: 'Save portfolio', exact: true }),
  ).toBeInViewport();
  await page.keyboard.press('Escape');
  await expect(dialog).not.toBeVisible();
  await expect(
    page.getByRole('button', { name: 'Customize portfolio', exact: true }),
  ).toBeFocused();
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/p/fictional-nour');
  expect(
    await page
      .locator('.pf-float')
      .first()
      .evaluate((el) => getComputedStyle(el).animationName),
  ).toBe('none');
});
