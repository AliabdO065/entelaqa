import { test, expect, type Page } from '@playwright/test';
import { setTheme } from './helpers';

async function login(page: Page, area = 'admin') {
  test.skip(
    !process.env.AUTH_MANAGEMENT_PASSWORD,
    'Requires explicitly provisioned disposable management fixtures.',
  );
  await page.goto(`/${area}/login`);
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
  await page.getByRole('textbox', { name: 'Mobile number', exact: true }).fill('+9990000000001');
  await page.getByLabel(/^Password\s*\*?$/).fill(process.env.AUTH_MANAGEMENT_PASSWORD!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(area === 'admin' ? '/admin' : '/sample-alpha/dashboard');
}

test('administrator provisions a real teacher and clears one-time credentials on close', async ({
  page,
}) => {
  const workspaceName = `Browser Management Space ${Date.now()}`;
  await login(page);
  await page.getByRole('button', { name: 'Add', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await dialog
    .getByLabel('Workspace name in Arabic', { exact: false })
    .fill('مساحة اختبار الواجهة');
  await dialog.getByLabel('Workspace name in English', { exact: false }).fill(workspaceName);
  await dialog.getByLabel(/^Name in Arabic\s*\*?$/).fill('معلّم اختبار');
  await dialog.getByLabel(/^Name in English\s*\*?$/).fill('Browser Teacher');
  await dialog.getByLabel('Mobile number', { exact: false }).fill('01098765432');
  await dialog.getByLabel('Workspace slug', { exact: false }).fill(`browser-managed-${Date.now()}`);
  await dialog.getByRole('button', { name: 'Add', exact: true }).click();
  await expect(dialog.getByRole('heading', { name: 'Teacher account created' })).toBeVisible();
  const secret = await dialog.locator('dd.font-mono').textContent();
  expect(!!secret && secret.length >= 16).toBe(true);
  expect(
    await page.evaluate(
      (value) =>
        JSON.stringify([history.state, { ...localStorage }, { ...sessionStorage }]).includes(
          value!,
        ),
      secret,
    ),
  ).toBe(false);
  await dialog.getByRole('button', { name: 'Done', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(page.getByRole('link', { name: workspaceName, exact: true })).toBeVisible();
  await page.getByRole('link', { name: workspaceName, exact: true }).click();
  await expect(
    page.getByText('You are managing this tenant as a platform administrator.'),
  ).toBeVisible();
  await expect(page.locator('body')).not.toContainText(secret!);
});

test('teacher edits their own public branding through the real settings form', async ({ page }) => {
  await login(page, 'sample-alpha');
  await page
    .locator('main')
    .getByRole('link', { name: 'Public profile & branding', exact: true })
    .click();
  await page.getByLabel('Workspace name in English', { exact: false }).fill('Updated Alpha Studio');
  await page.getByLabel('Publish public page', { exact: true }).check();
  const response = page.waitForResponse(
    (r) => r.request().method() === 'POST' && r.url().endsWith('/sample-alpha/settings'),
  );
  await page.getByRole('button', { name: 'Save changes', exact: true }).click();
  expect((await response).ok()).toBe(true);
  await page.goto('/sample-alpha');
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  await expect(page.locator('main')).toContainText('Updated Alpha Studio');
});

test('real management layouts and dialogs fit mobile and desktop in both directions and themes', async ({
  page,
}) => {
  await login(page);
  for (const width of [390, 1440]) {
    await page.setViewportSize({ width, height: 950 });
    await page.goto('/admin/teachers');
    for (const language of ['ar', 'en']) {
      if ((await page.locator('html').getAttribute('lang')) !== language)
        await page.getByTestId('language-switch').click();
      for (const theme of ['light', 'dark'] as const) {
        await setTheme(page, theme);
        expect(
          await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
        ).toBe(true);
      }
    }
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    expect(await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await page.screenshot({ path: `.tools/qa/management-dialog-${width}.png` });
    await page.keyboard.press('Escape');
    await expect(dialog).not.toBeVisible();
  }
});
