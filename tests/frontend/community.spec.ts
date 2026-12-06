import { expect, test, type Page } from '@playwright/test';
import { openWithPreferences } from './helpers';

test.use({ trace: 'off' });
async function login(page: Page, role: 'teacher' | 'student' | 'second' = 'teacher') {
  await page.context().clearCookies();
  test.skip(
    !process.env.AUTH_MANAGEMENT_PASSWORD || !process.env.AUTH_STUDENT_PASSWORD,
    'Requires guarded disposable community fixtures.',
  );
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
  await page
    .getByLabel(/^Password\s*\*?$/)
    .fill(
      role === 'teacher'
        ? process.env.AUTH_MANAGEMENT_PASSWORD!
        : process.env.AUTH_STUDENT_PASSWORD!,
    );
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(
    role === 'teacher'
      ? '/sample-alpha/dashboard'
      : `/sample-alpha/learner-${role === 'student' ? '1' : '2'}`,
    { timeout: 15000 },
  );
  await page.goto('/sample-alpha/community');
}
function activity(page: Page) {
  return page
    .locator('article')
    .filter({ has: page.getByRole('button', { name: 'Community capacity fixture', exact: true }) });
}

test('teacher creates and archives a real bilingual activity through the centered form', async ({
  page,
}) => {
  const title = `Browser teacher activity ${Date.now()}`;
  await login(page);
  await page.getByRole('button', { name: 'New announcement or activity', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('combobox', { name: 'Post type', exact: true }).selectOption('activity');
  await dialog.getByLabel('Title in Arabic', { exact: false }).fill('نشاط اختبار المتصفح');
  await dialog.getByLabel('Title in English', { exact: false }).fill(title);
  await dialog
    .getByLabel('Details in Arabic', { exact: true })
    .fill('دعوة تجريبية ببيانات خيالية.');
  await dialog
    .getByLabel('Details in English', { exact: false })
    .fill('A fictional browser test invitation.');
  const future = new Date(Date.now() + 3 * 86400000);
  await dialog
    .getByLabel('Activity date & time', { exact: true })
    .fill(
      new Date(future.getTime() - future.getTimezoneOffset() * 60000).toISOString().slice(0, 16),
    );
  await dialog.getByLabel('Number of places · optional', { exact: true }).fill('5');
  await dialog.getByLabel('Visible to students', { exact: true }).check();
  await dialog.getByRole('button', { name: 'Save post', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  const card = page
    .locator('article')
    .filter({ has: page.getByRole('button', { name: title, exact: true }) });
  await expect(card).toContainText('Published');
  await card.getByRole('button', { name: 'Archive post', exact: true }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(card).toHaveCount(0);
  await page
    .getByRole('combobox', { name: 'Filter by status', exact: true })
    .selectOption('archived');
  await page.getByRole('button', { name: 'Search', exact: true }).click();
  await expect(card).toContainText('Archived');
});

test('students change only their own RSVP, full places remain protected and staff see the private roster', async ({
  page,
  browser,
}) => {
  await login(page, 'student');
  await expect(page.locator('body')).not.toContainText('Private community draft');
  await expect(page.getByRole('link', { name: 'Call teacher', exact: true })).toHaveAttribute(
    'href',
    'tel:+201012345678',
  );
  await activity(page).getByRole('button', { name: 'Going', exact: true }).click();
  await expect(activity(page).getByRole('button', { name: 'Going', exact: true })).toHaveAttribute(
    'aria-pressed',
    'true',
  );
  const id = await activity(page).getAttribute('data-post-id');
  expect((await page.request.get(`/sample-alpha/community/${id}/participants`)).status()).toBe(403);
  await expect(page.locator('body')).not.toContainText('Fictional Learner 2');
  const context = await browser.newContext();
  const other = await context.newPage();
  await login(other, 'second');
  await expect(activity(other).getByRole('button', { name: 'Going', exact: true })).toBeDisabled();
  await activity(other).getByRole('button', { name: 'Interested', exact: true }).click();
  await expect(
    activity(other).getByRole('button', { name: 'Interested', exact: true }),
  ).toHaveAttribute('aria-pressed', 'true');
  await activity(page).getByRole('button', { name: 'Cannot make it', exact: true }).click();
  await expect(
    activity(page).getByRole('button', { name: 'Cannot make it', exact: true }),
  ).toHaveAttribute('aria-pressed', 'true');
  await other.reload();
  await activity(other).getByRole('button', { name: 'Going', exact: true }).click();
  await expect(activity(other).getByRole('button', { name: 'Going', exact: true })).toHaveAttribute(
    'aria-pressed',
    'true',
  );
  await context.close();
  await login(page);
  await activity(page).getByRole('button', { name: 'Participants', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toContainText('Fictional Learner 2');
  await expect(dialog).toContainText('Fictional Learner 1');
  await expect(dialog).not.toContainText('+999');
  await page.evaluate(() =>
    window.dispatchEvent(new PageTransitionEvent('pagehide', { persisted: true })),
  );
  await expect(dialog).not.toBeVisible();
});

test('community fits both roles, directions and appearances with accessible mobile dialogs', async ({
  page,
  browser,
}) => {
  test.setTimeout(180000);
  const errors: string[] = [];
  page.on('pageerror', (e) => errors.push(e.message));
  for (const role of ['teacher', 'student'] as const) {
    const context = role === 'teacher' ? null : await browser.newContext();
    const view = context ? await context.newPage() : page;
    await login(view, role);
    for (const width of [320, 390, 768, 1440]) {
      await view.setViewportSize({ width, height: 900 });
      for (const locale of ['ar', 'en'] as const)
        for (const theme of ['light', 'dark'] as const) {
          await openWithPreferences(view, '/sample-alpha/community', locale, theme);
          await expect(view.locator('main')).toHaveCSS('opacity', '1');
          await view.evaluate(() => document.fonts.ready);
          expect(
            await view.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
          ).toBe(true);
          if (
            (width === 390 || width === 1440) &&
            ((locale === 'ar' && theme === 'dark') || (locale === 'en' && theme === 'light'))
          )
            await view.screenshot({
              path: `.tools/qa/community-${role}-${width}-${locale}.png`,
              fullPage: true,
            });
        }
    }
    if (role === 'teacher') {
      await view.setViewportSize({ width: 390, height: 844 });
      const add = view.getByRole('button', { name: 'New announcement or activity', exact: true });
      await add.click();
      const dialog = view.getByRole('dialog');
      const bounds = (await dialog.boundingBox())!;
      expect(Math.abs(bounds.x + bounds.width / 2 - 195)).toBeLessThan(2);
      await view.keyboard.press('Tab');
      expect(await dialog.evaluate((el) => el.contains(document.activeElement))).toBe(true);
      await view.keyboard.press('Escape');
      await expect(dialog).not.toBeVisible();
      await expect(add).toBeFocused();
    }
    await context?.close();
  }
  expect(errors).toEqual([]);
});
