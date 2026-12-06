import { test, expect, type Page } from '@playwright/test';
import { setTheme } from './helpers';

test.use({ trace: 'off' });
async function english(page: Page) {
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
}
async function usernameLogin(page: Page, username: string) {
  test.skip(!process.env.AUTH_USERNAME_PASSWORD, 'Requires guarded disposable username fixtures.');
  await page.goto('/sample-alpha/login');
  await english(page);
  await page.getByRole('button', { name: 'Username', exact: true }).click();
  await page.getByRole('textbox', { name: 'Username', exact: true }).fill(username);
  await page.getByLabel(/^Password\s*\*?$/).fill(process.env.AUTH_USERNAME_PASSWORD!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
}

test('phone country selector submits canonical numbers, accepts paste and preserves optional empty fields (stubbed inquiry transport)', async ({
  page,
}) => {
  test.setTimeout(120000);
  await page.goto('/');
  await english(page);
  const form = page.getByTestId('inquiry-form');
  let posted: Record<string, string> = {};
  await page.route('**/contact', async (route) => {
    posted = route.request().postDataJSON();
    await route.fulfill({
      status: 201,
      contentType: 'application/json',
      body: '{"received":true}',
    });
  });
  const cases = [
    { country: 'EG', number: '٠١٠١٢٣٤٥٦٧٨', expected: '+201012345678' },
    { country: 'SA', number: '0501234567', expected: '+966501234567' },
    { country: 'GB', number: '07700900123', expected: '+447700900123' },
    { country: 'IT', number: '0669821234', expected: '+390669821234' },
    { country: 'US', number: '2025550123', expected: '+12025550123' },
    { country: 'OTHER', code: '999', number: '0000001003', expected: '+9990000001003' },
    { country: 'EG', number: '0044 7700 900123', expected: '+447700900123', detected: 'GB' },
  ];
  for (const item of cases) {
    await form
      .getByRole('textbox', { name: 'Name', exact: true })
      .fill('Fictional country selector visitor');
    await form.getByTestId('phone-country').selectOption(item.country);
    if (item.code)
      await form.getByRole('textbox', { name: 'Calling code', exact: true }).fill(item.code);
    await form.getByRole('textbox', { name: 'Mobile number', exact: true }).fill(item.number);
    await expect(form.getByTestId('phone-country')).toHaveValue(item.detected ?? item.country);
    await form.getByRole('combobox', { name: /reaching out/ }).selectOption('student');
    await form
      .getByRole('textbox', { name: 'Your message', exact: true })
      .fill('A fictional inquiry for country selection QA.');
    await form.locator('button[type=submit]').click();
    await expect(form.getByRole('heading', { name: 'Your inquiry was received.' })).toBeVisible();
    expect(posted.mobile).toBe(item.expected);
    expect(posted.email).toBe('');
    await form.getByRole('button', { name: 'Write another message' }).click();
    await expect(form.getByRole('textbox', { name: 'Mobile number', exact: true })).toHaveValue('');
  }
});

test('teacher and student username logins reach their own pages and student permissions remain enforced', async ({
  page,
  browser,
}) => {
  await usernameLogin(page, '  QA.TEACHER  ');
  await expect(page).toHaveURL('/sample-alpha/dashboard');
  const context = await browser.newContext();
  const student = await context.newPage();
  await usernameLogin(student, 'qa.student');
  await expect(student).toHaveURL('/sample-alpha/learner-1');
  await student.goto('/sample-alpha/learner-1/account');
  await expect(student.locator('main')).toContainText('qa.student');
  expect((await student.goto('/sample-alpha/dashboard'))?.status()).toBe(403);
  expect((await student.goto('/sample-alpha/learner-2'))?.status()).toBe(404);
  expect(
    await student.evaluate(
      (value) =>
        JSON.stringify([history.state, { ...localStorage }, { ...sessionStorage }]).includes(value),
      process.env.AUTH_USERNAME_PASSWORD!,
    ),
  ).toBe(false);
  await context.close();
});

test('staff create a named student using a separate international code and the generated credential supports username login', async ({
  page,
  browser,
}) => {
  await usernameLogin(page, 'qa.teacher');
  await expect(page).toHaveURL('/sample-alpha/dashboard');
  await page.goto('/sample-alpha/students');
  await page.getByRole('button', { name: 'Add', exact: true }).click();
  const dialog = page.getByRole('dialog');
  const username = `browser.learner.${Date.now()}`;
  await dialog
    .getByLabel('Student name (Arabic)', { exact: false })
    .fill('طالب اختبار اسم المستخدم');
  await dialog.getByTestId('phone-country').first().selectOption('GB');
  await dialog.getByLabel('Mobile number', { exact: false }).fill('07700900111');
  await dialog.getByRole('textbox', { name: 'Username', exact: true }).fill(username);
  await dialog.getByRole('button', { name: 'Save student', exact: true }).click();
  await expect(dialog.getByRole('heading', { name: 'Save these credentials now' })).toBeVisible();
  await expect(dialog.locator('dd').filter({ hasText: username })).toBeVisible();
  await expect(dialog.locator('dd').filter({ hasText: '+447700900111' })).toBeVisible();
  const secret = (await dialog.locator('dd.font-mono').textContent())!;
  expect(
    await page.evaluate(
      (value) =>
        JSON.stringify([history.state, { ...localStorage }, { ...sessionStorage }]).includes(value),
      secret,
    ),
  ).toBe(false);
  await dialog.getByRole('button', { name: 'Done', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  expect(await page.locator('body').textContent()).not.toContain(secret);
  const context = await browser.newContext();
  const learner = await context.newPage();
  await learner.goto('/sample-alpha/login');
  await english(learner);
  await learner.getByRole('button', { name: 'Username', exact: true }).click();
  await learner.getByRole('textbox', { name: 'Username', exact: true }).fill(username);
  await learner.getByLabel(/^Password\s*\*?$/).fill(secret);
  await learner.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(learner).toHaveURL('/sample-alpha/change-password');
  await context.close();
});

test('phone selector and sign-in modes fit both directions and themes while full contact remains visible', async ({
  page,
}) => {
  test.setTimeout(180000);
  for (const width of [320, 390, 768, 1440]) {
    await page.setViewportSize({ width, height: 844 });
    for (const path of ['/sample-alpha/login', '/']) {
      await page.goto(path);
      await page.getByTestId(path === '/' ? 'inquiry-form' : 'login-form').waitFor();
      for (const locale of ['ar', 'en']) {
        if ((await page.locator('html').getAttribute('lang')) !== locale)
          await page.getByTestId('language-switch').click();
        await page.evaluate(() => document.fonts.ready);
        for (const theme of ['light', 'dark'] as const) {
          await setTheme(page, theme);
          expect(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
          ).toBe(true);
          if (path === '/') {
            await page.evaluate(() =>
              document.getElementById('contact')?.scrollIntoView({ behavior: 'instant' }),
            );
            expect(
              await page.locator('#contact').evaluate((el) => el.getBoundingClientRect().bottom),
            ).toBeLessThanOrEqual(844);
          } else {
            await page
              .getByRole('button', {
                name: locale === 'ar' ? 'اسم المستخدم' : 'Username',
                exact: true,
              })
              .click();
            await expect(page.getByTestId('login-form').getByTestId('phone-country')).toHaveCount(
              0,
            );
            await expect(
              page.getByTestId('login-form').getByRole('textbox', {
                name: locale === 'ar' ? 'اسم المستخدم' : 'Username',
                exact: true,
              }),
            ).toBeVisible();
            await expect(
              page.getByTestId('login-form').locator('input[autocomplete=current-password]'),
            ).toHaveAttribute('type', 'password');
            await page
              .getByRole('button', {
                name: locale === 'ar' ? 'رقم الموبايل' : 'Mobile number',
                exact: true,
              })
              .click();
            await page.getByTestId('phone-country').focus();
            await expect(page.getByTestId('phone-country')).toBeFocused();
          }
          if (width === 390 && locale === 'ar' && theme === 'dark')
            await page.screenshot({
              path: `.tools/qa/phone-${path === '/' ? 'contact' : 'login'}-mobile.png`,
            });
          if (width === 1440 && locale === 'en' && theme === 'light')
            await page.screenshot({
              path: `.tools/qa/phone-${path === '/' ? 'contact' : 'login'}-desktop.png`,
            });
        }
      }
    }
  }
});
