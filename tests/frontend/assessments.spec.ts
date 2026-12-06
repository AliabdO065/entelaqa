import { test, expect, type Page } from '@playwright/test';
import { openWithPreferences, setTheme } from './helpers';
async function login(page: Page, student = false) {
  test.skip(
    !process.env.AUTH_MANAGEMENT_PASSWORD,
    'Requires guarded disposable assessment fixtures.',
  );
  await page.goto('/sample-alpha/login');
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
  await page
    .getByRole('textbox', { name: 'Mobile number', exact: true })
    .fill(student ? '+9990000000011' : '+9990000000001');
  await page
    .getByLabel(/^Password\s*\*?$/)
    .fill(student ? process.env.AUTH_STUDENT_PASSWORD! : process.env.AUTH_MANAGEMENT_PASSWORD!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(student ? '/sample-alpha/learner-1' : '/sample-alpha/dashboard');
}
async function openExam(page: Page) {
  await page.goto('/sample-alpha/exams');
  await page.getByRole('link', { name: 'Browser assessment fixture', exact: true }).click();
  await expect(page.locator('main h1')).toHaveText('Browser assessment fixture');
}
test('teacher creates an offline assessment, records a decimal grade and publishes results', async ({
  page,
}) => {
  await login(page);
  await page.goto('/sample-alpha/exams/create');
  await page.getByLabel('Title in Arabic', { exact: false }).fill('تقييم متصفح ورقي');
  await page.getByLabel('Title in English', { exact: false }).fill('Browser manual assessment');
  await page.getByLabel('Instructions in Arabic', { exact: true }).fill('تقييم ورقي مصحح.');
  await page
    .getByLabel('Instructions in English', { exact: true })
    .fill('A marked classroom paper.');
  await page.getByRole('combobox', { name: 'Assessment type', exact: true }).selectOption('manual');
  await page.getByLabel('Maximum score', { exact: false }).fill('20.00');
  await page
    .getByRole('group', { name: 'Assign groups', exact: true })
    .getByRole('checkbox')
    .first()
    .check();
  await page.getByRole('button', { name: 'Save draft', exact: true }).click();
  await expect(page.locator('main h1')).toHaveText('Browser manual assessment');
  await page.getByRole('button', { name: 'Publish assessment', exact: true }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm', exact: true }).click();
  const row = page
    .locator('article')
    .filter({ has: page.getByText('Fictional Learner 1', { exact: true }) });
  await row.getByRole('button', { name: 'Save grade', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Awarded score / 20.00', { exact: true }).fill('18.75');
  await dialog
    .getByLabel('Feedback', { exact: true })
    .fill('Careful calculations and clear reasoning.');
  await dialog.getByRole('button', { name: 'Save grade', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(page.locator('main')).toContainText('18.75 / 20.00');
  await page.getByRole('button', { name: 'Publish results', exact: true }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Hide results', exact: true })).toBeVisible();
});
test('student saves and submits an assigned exam without receiving any answer key', async ({
  page,
}) => {
  await login(page, true);
  await openExam(page);
  await page.getByRole('button', { name: 'Start attempt', exact: true }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(page).toHaveURL(/\/attempts\/\d+$/);
  const props = await page.evaluate(() =>
    JSON.stringify(
      JSON.parse(document.getElementById('app')?.getAttribute('data-page') ?? '{}').props ?? {},
    ),
  );
  expect(props).not.toContain('is_correct');
  expect(props).not.toContain('grading_notes');
  await page.locator('fieldset').nth(0).getByRole('radio').first().check();
  await page.locator('fieldset').nth(1).getByRole('radio').first().check();
  await page
    .getByRole('textbox', { name: 'Short answer', exact: true })
    .fill('Force changes momentum over time.');
  await expect(page.getByText('Saved to server', { exact: true }).first()).toBeVisible();
  await page.getByRole('button', { name: 'Save answers', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Submit answers', exact: true })).toBeEnabled();
  await page.getByRole('button', { name: 'Submit answers', exact: true }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(page.getByText('Awaiting review', { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Submit answers', exact: true })).not.toBeVisible();
  await page.reload();
  await expect(page.getByRole('textbox', { name: 'Short answer', exact: true })).toHaveValue(
    'Force changes momentum over time.',
  );
  await expect(page.locator('main')).not.toContainText('Awarded score');
});
test('teacher grades the written answer, closes the exam and releases its final result', async ({
  page,
}) => {
  await login(page);
  await openExam(page);
  await page.getByRole('link', { name: 'Review attempt', exact: true }).first().click();
  await page.getByLabel('Awarded score / 5.00', { exact: true }).fill('4.25');
  await page.getByRole('button', { name: 'Complete grading', exact: true }).click();
  await expect(page.getByText('Graded', { exact: true })).toBeVisible();
  await openExam(page);
  await page.getByRole('button', { name: 'Close exam', exact: true }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Close exam', exact: true })).not.toBeVisible();
  await page.getByRole('button', { name: 'Publish results', exact: true }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Hide results', exact: true })).toBeVisible();
  await expect(page.locator('main')).toContainText('9.25 / 10.00');
});
test('assessment screens preserve both languages, themes, mobile desktop and keyboard controls', async ({
  page,
}) => {
  await login(page);
  await openExam(page);
  const path = new URL(page.url()).pathname;
  for (const width of [360, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    for (const route of ['/sample-alpha/exams', '/sample-alpha/exams/create', path]) {
      await page.goto(route);
      await expect(page.locator('main h1')).toBeVisible();
      for (const language of ['ar', 'en']) {
        if (
          !route.endsWith('/create') &&
          (await page.locator('html').getAttribute('lang')) !== language
        )
          await page.getByTestId('language-switch').click();
        if (!route.endsWith('/create'))
          await expect(page.locator('html')).toHaveAttribute(
            'dir',
            language === 'ar' ? 'rtl' : 'ltr',
          );
        for (const theme of ['light', 'dark'] as const) {
          if (route.endsWith('/create'))
            await openWithPreferences(page, route, language as 'ar' | 'en', theme);
          else await setTheme(page, theme);
          expect(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
          ).toBe(true);
          if (language === 'ar' && theme === 'light' && route === path)
            await page.screenshot({
              path: `.tools/qa/assessment-ar-${width}.png`,
              fullPage: true,
              animations: 'disabled',
            });
        }
      }
      if (route === path)
        await page.screenshot({
          path: `.tools/qa/assessment-en-${width}.png`,
          fullPage: true,
          animations: 'disabled',
        });
    }
  }
  await page.goto(`${path}/edit`);
  await expect(page.getByRole('dialog')).toContainText('Published content is fixed.');
  await page.keyboard.press('Tab');
  await expect(page.locator(':focus')).toBeVisible();
});
test('student sees the released score and may never manage or export an exam', async ({ page }) => {
  await login(page, true);
  await openExam(page);
  await expect(page.locator('main')).toContainText('9.25 / 10.00');
  await expect(
    page.getByRole('button', { name: 'Publish results', exact: true }),
  ).not.toBeVisible();
  const response = await page.request.get(`${new URL(page.url()).pathname}/export`);
  expect(response.status()).toBe(403);
});
