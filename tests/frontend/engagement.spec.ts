import { expect, test, type Page } from '@playwright/test';
import { openWithPreferences } from './helpers';
test.use({ trace: 'off' });
async function login(page: Page, role: 'teacher' | 'student' | 'second' = 'teacher') {
  test.skip(!process.env.AUTH_MANAGEMENT_PASSWORD, 'Requires owned disposable fixtures.');
  await page.context().clearCookies();
  await page.goto('/sample-alpha/login');
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
  await page
    .getByRole('textbox', { name: 'Mobile number', exact: true })
    .fill(
      role === 'teacher'
        ? '+9990000000001'
        : role === 'student'
          ? '+9990000000011'
          : '+9990000000012',
    );
  await page.getByLabel(/^Password\s*\*?$/).fill(process.env.AUTH_MANAGEMENT_PASSWORD!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(
    role === 'teacher'
      ? '/sample-alpha/dashboard'
      : `/sample-alpha/learner-${role === 'student' ? '1' : '2'}`,
  );
  await page.goto('/sample-alpha/community');
}
function card(page: Page, title: string) {
  return page
    .locator('article')
    .filter({ has: page.getByRole('button', { name: title, exact: true }) });
}
test('student votes and changes one choice, submits a final private challenge and teacher reviews it', async ({
  page,
}) => {
  await login(page, 'student');
  const poll = card(page, 'Fictional quick poll');
  await expect(poll).toContainText('Results appear after you vote');
  await poll.getByRole('radio', { name: 'Forces', exact: true }).check();
  await poll.getByRole('button', { name: 'Submit vote', exact: true }).click();
  await expect(poll).toContainText('Aggregate results');
  await poll.getByRole('radio', { name: /Energy/ }).check();
  await poll.getByRole('button', { name: 'Change vote', exact: true }).click();
  await expect(poll.getByRole('radio', { name: /Energy/ })).toBeChecked();
  const challenge = card(page, 'Fictional weekly challenge');
  await challenge.getByRole('button', { name: 'Join the challenge' }).click();
  const dialog = page.getByRole('dialog');
  await dialog
    .getByRole('textbox', { name: 'Your answer', exact: true })
    .fill('A fictional pendulum transforms potential energy into kinetic energy.');
  await dialog.getByRole('checkbox').check();
  await dialog.getByRole('button', { name: 'Submit final answer', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(challenge).toContainText('awaiting review');
  await challenge.getByRole('button', { name: 'View my answer' }).click();
  await expect(dialog).toContainText('fictional pendulum');
  await dialog.getByRole('button', { name: 'Close', exact: true }).click();
  await login(page, 'second');
  await expect(card(page, 'Fictional quick poll')).toContainText('Results appear after you vote');
  await expect(
    card(page, 'Fictional weekly challenge').getByRole('button', { name: 'Join the challenge' }),
  ).toBeVisible();
  await login(page);
  await card(page, 'Fictional weekly challenge')
    .getByRole('button', { name: /Review answers/ })
    .click();
  await expect(dialog).toContainText('fictional pendulum');
  await dialog
    .getByRole('combobox', { name: 'Review status', exact: true })
    .selectOption('completed');
  await dialog
    .getByRole('textbox', { name: 'Private feedback', exact: true })
    .fill('A clear explanation.');
  await dialog.getByRole('button', { name: 'Save review', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await login(page, 'student');
  await expect(card(page, 'Fictional weekly challenge')).toContainText('A clear explanation.');
});
test('teacher creates an actual bilingual poll through a bounded centered dialog', async ({
  page,
}) => {
  await login(page);
  await page.getByRole('button', { name: 'New announcement or activity', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('combobox', { name: 'Post type', exact: true }).selectOption('poll');
  await dialog.getByLabel('Title in Arabic', { exact: false }).fill('استطلاع متصفح تجريبي');
  await dialog.getByLabel('Title in English', { exact: false }).fill('Browser poll ' + Date.now());
  await dialog.getByLabel('Details in Arabic', { exact: true }).fill('بيانات اختبار وهمية.');
  await dialog
    .getByLabel('Details in English', { exact: false })
    .fill('Fictional browser choices.');
  const deadline = new Date(Date.now() + 2 * 86400000);
  await dialog
    .getByLabel('Closes at', { exact: true })
    .fill(
      new Date(deadline.getTime() - deadline.getTimezoneOffset() * 60000)
        .toISOString()
        .slice(0, 16),
    );
  for (const n of [1, 2]) {
    await dialog
      .getByLabel(`Option in Arabic ${n}`, { exact: false })
      .fill(n === 1 ? 'اختيار أول' : 'اختيار ثان');
    await dialog
      .getByLabel(`Option in English ${n}`, { exact: false })
      .fill(n === 1 ? 'First' : 'Second');
  }
  await dialog.getByLabel('Visible to students', { exact: true }).check();
  await dialog.getByRole('button', { name: 'Save post', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(page.getByRole('button', { name: /Browser poll/ })).toBeVisible();
});
test('poll and challenge remain usable across languages themes and mobile sizes', async ({
  page,
}) => {
  await login(page, 'student');
  for (const width of [360, 390, 768, 1440])
    for (const locale of ['ar', 'en'] as const)
      for (const theme of ['light', 'dark'] as const) {
        await page.setViewportSize({ width, height: 900 });
        await openWithPreferences(page, '/sample-alpha/community', locale, theme);
        await expect(page.locator('html')).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr');
        expect(
          await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
        ).toBe(true);
        await expect(
          page.getByRole('button', {
            name: locale === 'ar' ? 'استطلاع تجريبي' : 'Fictional quick poll',
            exact: true,
          }),
        ).toBeVisible();
        if ((width === 390 || width === 1440) && theme === (locale === 'ar' ? 'dark' : 'light')) {
          await page.locator('main').evaluate((el) =>
            Promise.all([
              document.fonts.ready,
              new Promise<void>((resolve) => {
                const tick = () =>
                  getComputedStyle(el).opacity === '1' ? resolve() : requestAnimationFrame(tick);
                tick();
              }),
            ]),
          );
          await page.screenshot({
            path: `.tools/qa/engagement-${width}-${locale}-${theme}.png`,
            fullPage: true,
          });
        }
      }
});
