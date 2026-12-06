import { expect, test, type Locator, type Page } from '@playwright/test';
import { setTheme } from './helpers';

test.use({ trace: 'off' });

async function english(page: Page) {
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
}

async function centered(dialog: Locator, width: number, height: number) {
  await expect(dialog).toBeVisible();
  const box = (await dialog.boundingBox())!;
  expect(Math.abs(box.x + box.width / 2 - width / 2)).toBeLessThan(2);
  expect(Math.abs(box.y + box.height / 2 - height / 2)).toBeLessThan(2);
  expect(box.y).toBeGreaterThanOrEqual(15);
  expect(box.y + box.height).toBeLessThanOrEqual(height - 15);
  expect(await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
}

async function login(page: Page, admin = false) {
  test.skip(!process.env.AUTH_MANAGEMENT_PASSWORD, 'Requires owned disposable fixtures.');
  await page.goto(admin ? '/admin/login' : '/sample-alpha/login');
  await english(page);
  await page.getByRole('textbox', { name: 'Mobile number', exact: true }).fill('+9990000000001');
  await page.getByLabel(/^Password\s*\*?$/).fill(process.env.AUTH_MANAGEMENT_PASSWORD!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(admin ? '/admin' : '/sample-alpha/dashboard', { timeout: 15000 });
}

test('student forms are centered in both directions, themes and narrow viewports', async ({
  page,
}) => {
  test.setTimeout(90000);
  await page.goto('/demo/dashboard/students');
  const writes: string[] = [];
  page.on('request', (request) => {
    if (request.method() !== 'GET') writes.push(request.url());
  });
  for (const width of [320, 390, 768, 1440]) {
    const height = width === 320 ? 568 : 900;
    await page.setViewportSize({ width, height });
    for (const locale of ['ar', 'en']) {
      if ((await page.locator('html').getAttribute('lang')) !== locale)
        await page.getByTestId('language-switch').click();
      for (const theme of ['light', 'dark'] as const) {
        await setTheme(page, theme);
        const add = page.getByRole('button', {
          name: locale === 'ar' ? 'إضافة' : 'Add',
          exact: true,
        });
        await add.click();
        const dialog = page.getByRole('dialog');
        await centered(dialog, width, height);
        await expect(dialog).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr');
        await page.keyboard.press('Tab');
        expect(await dialog.evaluate((el) => el.contains(document.activeElement))).toBe(true);
        if (width === 390 && locale === 'ar' && theme === 'dark')
          await page.screenshot({ path: '.tools/qa/modal-student-390-ar-dark.png' });
        if (width === 1440 && locale === 'en' && theme === 'light')
          await page.screenshot({ path: '.tools/qa/modal-student-1440-en-light.png' });
        await page.keyboard.press('Escape');
        await expect(dialog).toHaveCount(0);
        await expect(add).toBeFocused();
      }
    }
  }
  expect(writes).toEqual([]);
});

test('route editors retain fixed actions and nested preview closes before its parent', async ({
  page,
}) => {
  await login(page);
  for (const width of [390, 1440]) {
    await page.setViewportSize({ width, height: 844 });
    for (const module of ['tasks', 'exams']) {
      await page.goto(`/sample-alpha/${module}/create`);
      const editor = page.getByRole('dialog');
      await centered(editor, width, 844);
      const save = editor.getByRole('button', { name: 'Save draft', exact: true });
      await expect(save).toBeInViewport();
      const scroll = editor.locator('div.overflow-y-auto').first();
      await scroll.evaluate((el) => (el.scrollTop = el.scrollHeight));
      await expect(save).toBeInViewport();
      await page.screenshot({ path: `.tools/qa/modal-${module}-${width}.png` });
      if (module === 'exams') {
        const preview = editor.getByRole('button', { name: 'Preview exam', exact: true });
        await preview.click();
        const child = page.getByRole('dialog', { name: 'Preview exam', exact: true });
        await centered(child, width, 844);
        const layers = await page
          .getByTestId('management-dialog')
          .evaluateAll((els) => els.map((el) => Number(getComputedStyle(el).zIndex)));
        expect(layers).toEqual([50, 70]);
        await page.keyboard.press('Escape');
        await expect(child).toHaveCount(0);
        await expect(editor).toBeVisible();
        await expect(preview).toBeFocused();
      }
      await page.keyboard.press('Escape');
      await expect(page).toHaveURL(`/sample-alpha/${module}`);
      await expect(page.getByRole('dialog')).toHaveCount(0);
    }
  }
});

test('row archive targets only that student and can be restored without losing the profile', async ({
  page,
}) => {
  await login(page);
  await page.goto('/sample-alpha/students');
  await page
    .getByRole('checkbox', { name: 'Select student Fictional Learner 1', exact: true })
    .check();
  const profile = page.getByRole('link', { name: 'Fictional Learner 2', exact: true });
  const profileUrl = await profile.getAttribute('href');
  await page.getByRole('button', { name: 'Archive: Fictional Learner 2', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.getByText('1 selected on this page', { exact: true })).toBeVisible();
  const response = page.waitForResponse(
    (r) => r.url().endsWith('/students/bulk') && r.request().method() === 'POST',
  );
  await dialog.getByRole('button', { name: 'Confirm action', exact: true }).click();
  expect((await response).ok()).toBe(true);
  await expect(dialog).toHaveCount(0);
  await expect(
    page.getByRole('button', { name: 'Archive: Fictional Learner 1', exact: true }),
  ).toBeVisible();
  await page
    .getByRole('combobox', { name: 'Filter by status', exact: true })
    .selectOption('archived');
  await page.getByRole('button', { name: 'Restore: Fictional Learner 2', exact: true }).click();
  await page
    .getByRole('dialog')
    .getByRole('button', { name: 'Confirm action', exact: true })
    .click();
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await page
    .getByRole('combobox', { name: 'Filter by status', exact: true })
    .selectOption('active');
  await expect(
    page.getByRole('link', { name: 'Fictional Learner 2', exact: true }),
  ).toHaveAttribute('href', profileUrl!);
});
