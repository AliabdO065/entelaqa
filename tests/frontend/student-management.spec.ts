import { test, expect, type Page } from '@playwright/test';
import { setTheme } from './helpers';

async function english(page: Page) {
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
}
async function login(page: Page, admin = false) {
  test.skip(
    !process.env.AUTH_MANAGEMENT_PASSWORD,
    'Requires explicitly provisioned disposable management fixtures.',
  );
  await page.goto(admin ? '/admin/login' : '/sample-alpha/login');
  await english(page);
  await page.getByRole('textbox', { name: 'Mobile number', exact: true }).fill('+9990000000001');
  await page.getByLabel(/^Password\s*\*?$/).fill(process.env.AUTH_MANAGEMENT_PASSWORD!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(admin ? '/admin' : '/sample-alpha/dashboard');
}

test('teacher creates a private student and student changes a one-time password', async ({
  page,
  browser,
}) => {
  await login(page);
  await page.goto('/sample-alpha/students');
  await page.getByRole('button', { name: 'Add', exact: true }).click();
  const dialog = page.getByRole('dialog');
  const mobile = `010${String(Date.now() % 100000000).padStart(8, '0')}`;
  const slug = `browser-learner-${Date.now()}`;
  await dialog.getByLabel('Student name (Arabic)', { exact: false }).fill('طالب اختبار خاص');
  await dialog.getByLabel('Mobile number', { exact: false }).fill(mobile);
  await dialog.getByText('Additional details', { exact: true }).click();
  await dialog.getByLabel('English name · optional', { exact: true }).fill(slug);
  await dialog.getByLabel('Student link', { exact: false }).fill(slug);
  await dialog.getByLabel('Guardian name', { exact: false }).fill('Private browser guardian');
  await dialog.getByRole('button', { name: 'Save student', exact: true }).click();
  await expect(dialog.getByRole('heading', { name: 'Save these credentials now' })).toBeVisible();
  const secret = (await dialog.locator('dd.font-mono').textContent())!;
  expect(secret.length >= 16).toBe(true);
  expect(
    await page.evaluate(
      (value) =>
        JSON.stringify([history.state, { ...localStorage }, { ...sessionStorage }]).includes(value),
      secret,
    ),
  ).toBe(false);
  await dialog.getByRole('button', { name: 'Done', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(page.getByRole('link', { name: slug, exact: true })).toBeVisible();
  await page.getByRole('link', { name: slug, exact: true }).click();
  await page.locator('main nav').getByRole('link', { name: 'Account', exact: true }).click();
  await expect(page.locator('main')).toContainText('Private browser guardian');
  expect(await page.locator('body').textContent()).not.toContain(secret);

  const context = await browser.newContext();
  const studentPage = await context.newPage();
  await studentPage.goto('/sample-alpha/login');
  await english(studentPage);
  await studentPage.getByRole('textbox', { name: 'Mobile number', exact: true }).fill(mobile);
  await studentPage.getByLabel(/^Password\s*\*?$/).fill(secret);
  await studentPage.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(studentPage).toHaveURL('/sample-alpha/change-password');
  await studentPage.getByLabel('Current password', { exact: false }).fill(secret);
  const personal = `${secret.slice(0, 24)}-Personal-9!`;
  await studentPage.getByLabel('New password', { exact: false }).first().fill(personal);
  await studentPage.getByLabel('Confirm new password', { exact: false }).fill(personal);
  await studentPage.getByRole('button', { name: 'Save password', exact: true }).click();
  await expect(studentPage).toHaveURL(`/sample-alpha/${slug}`);
  await studentPage.goto(`/sample-alpha/${slug}/account`);
  await expect(studentPage.locator('main')).not.toContainText('Private browser guardian');
  await studentPage.setViewportSize({ width: 390, height: 844 });
  expect(
    await studentPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
  ).toBe(true);
  await studentPage.screenshot({ path: '.tools/qa/student-private-mobile.png' });
  await context.close();
});

test('CSV previews duplicates before transactional import and clears credentials on dismissal', async ({
  page,
}) => {
  await login(page);
  await page.goto('/sample-alpha/students');
  await page.getByRole('button', { name: 'Import CSV', exact: true }).click();
  const dialog = page.getByRole('dialog');
  const suffix = String(Date.now() % 10000000).padStart(7, '0');
  const mobile = `0101${suffix}`;
  const learnerName = `Imported fictional learner ${suffix}`;
  await dialog.getByLabel('CSV file', { exact: true }).setInputFiles({
    name: 'duplicates.csv',
    mimeType: 'text/csv',
    buffer: Buffer.from(`name_ar,mobile\nOne,${mobile}\nTwo,${mobile}\n`),
  });
  await dialog.getByRole('button', { name: 'Preview file', exact: true }).click();
  await expect(
    dialog.getByText('The mobile number or slug is repeated in this file.', { exact: false }),
  ).toBeVisible();
  await expect(dialog.getByRole('button', { name: 'Confirm import', exact: true })).toBeDisabled();
  await dialog.getByLabel('CSV file', { exact: true }).setInputFiles({
    name: 'students.csv',
    mimeType: 'text/csv',
    buffer: Buffer.from(`name_ar,mobile\n${learnerName},${mobile}\n`),
  });
  await dialog.getByRole('button', { name: 'Preview file', exact: true }).click();
  await expect(dialog.getByRole('button', { name: 'Confirm import', exact: true })).toBeEnabled();
  await dialog.getByRole('button', { name: 'Confirm import', exact: true }).click();
  await expect(dialog.getByRole('heading', { name: 'Save these credentials now' })).toBeVisible();
  const secret = await dialog.locator('dd.font-mono').textContent();
  // A page entering the browser back/forward cache must not retain the one-time view.
  await page.evaluate(() =>
    window.dispatchEvent(new PageTransitionEvent('pagehide', { persisted: true })),
  );
  await expect(dialog).not.toBeVisible();
  expect(await page.locator('body').textContent()).not.toContain(secret);
  await page.reload();
  await expect(page.getByRole('link', { name: learnerName, exact: true })).toBeVisible();
  expect(await page.locator('body').textContent()).not.toContain(secret);
});

test('student staff screens fit Arabic English light dark mobile and desktop', async ({ page }) => {
  await login(page);
  for (const width of [360, 1440]) {
    await page.setViewportSize({ width, height: 950 });
    for (const route of ['/sample-alpha/students', '/sample-alpha/learner-1/account']) {
      await page.goto(route);
      await expect(page.locator('main h1')).toBeVisible();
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
    }
    await page.screenshot({ path: `.tools/qa/student-staff-${width}.png` });
    await page.goto('/sample-alpha/students');
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeVisible();
    expect(
      await page.getByRole('dialog').evaluate((el) => el.scrollWidth <= el.clientWidth + 1),
    ).toBe(true);
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).not.toBeVisible();
  }
});

test('admin must choose an explicit workspace for student mutations', async ({ page }) => {
  await login(page, true);
  await page.goto('/admin/students');
  await expect(
    page.getByText('Choose a workspace to add, import or select students.'),
  ).toBeVisible();
  await expect(page.getByRole('button', { name: 'Add', exact: true })).not.toBeVisible();
});
