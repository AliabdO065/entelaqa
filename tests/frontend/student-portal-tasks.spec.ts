import { test, expect, type Page } from '@playwright/test';
import { setTheme } from './helpers';
async function login(page: Page, student = true) {
  test.skip(
    !process.env.AUTH_MANAGEMENT_PASSWORD,
    'Requires explicitly guarded disposable portal fixtures.',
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
test('student dashboard shows only personal learning, QR and real account navigation', async ({
  page,
}) => {
  await login(page);
  await expect(page.locator('main h1')).toContainText('Fictional Learner 1');
  await expect(page.locator('main')).not.toContainText('Fictional Learner 2');
  await expect(page.getByRole('heading', { name: 'Recent grades', exact: true })).toBeVisible();
  await expect(page.getByText('Browser upcoming revision', { exact: true })).toBeVisible();
  await expect(page.getByRole('img', { name: 'Student QR card', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Refresh dashboard', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Refresh dashboard', exact: true })).toBeEnabled();
  await page
    .locator('main')
    .getByRole('link', { name: 'Account settings', exact: true })
    .first()
    .click();
  await expect(page).toHaveURL('/sample-alpha/learner-1/account');
  await page
    .locator('main')
    .getByRole('link', { name: 'Choose a new password', exact: true })
    .click();
  await expect(page).toHaveURL('/sample-alpha/change-password');
});
test('student updates own task and sees a persistent server history after refresh', async ({
  page,
}) => {
  await login(page);
  await page.goto('/sample-alpha/tasks');
  await page.getByRole('link', { name: 'Browser revision task', exact: true }).click();
  await expect(page.locator('main')).not.toContainText('Fictional Learner 2');
  await page.getByRole('button', { name: 'Start task', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Mark as done', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Mark as done', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Start again', exact: true })).toBeVisible();
  await page.reload();
  await expect(page.getByRole('button', { name: 'Mark as done', exact: true })).not.toBeVisible();
  await page.getByRole('button', { name: 'Progress history', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.getByText('In Progress', { exact: true }).first()).toBeVisible();
  await expect(dialog.getByText('Done', { exact: true })).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(dialog).not.toBeVisible();
});
test('teacher creates a group task and inspects student completion without editing it', async ({
  page,
}) => {
  await login(page, false);
  await page.goto('/sample-alpha/tasks/create');
  await page.getByLabel('Title in Arabic', { exact: false }).fill('واجب مراجعة المجموعة');
  await page.getByLabel('Title in English', { exact: false }).fill('Browser group task');
  await page.getByLabel('Description in Arabic', { exact: true }).fill('راجع مسائل الدرس.');
  await page
    .getByLabel('Description in English', { exact: true })
    .fill('Review the lesson problems.');
  await page
    .getByRole('group', { name: 'Assign groups', exact: true })
    .getByRole('checkbox')
    .first()
    .check();
  await page.getByRole('button', { name: 'Save draft', exact: true }).click();
  await expect(page.locator('main h1')).toHaveText('Browser group task');
  await page.getByRole('button', { name: 'Publish task', exact: true }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(page.getByText('Fictional Learner 1', { exact: true })).toBeVisible();
  await expect(page.getByText('Fictional Learner 2', { exact: true })).toBeVisible();
  await expect(
    page.getByRole('button', { name: 'Update progress', exact: true }),
  ).not.toBeVisible();
  await page.goto('/sample-alpha/tasks');
  await page.getByRole('link', { name: 'Browser revision task', exact: true }).click();
  await expect(page.locator('main')).toContainText('Done');
  await expect(page.locator('main')).not.toContainText('Fictional Learner 2');
});
test('dashboard and task pages support Arabic English light dark mobile desktop and empty filters', async ({
  page,
}) => {
  await login(page);
  for (const width of [360, 1440]) {
    await page.setViewportSize({ width, height: 950 });
    for (const path of ['/sample-alpha/learner-1', '/sample-alpha/tasks']) {
      await page.goto(path);
      await expect(page.locator('main h1')).toBeVisible();
      for (const language of ['ar', 'en']) {
        if ((await page.locator('html').getAttribute('lang')) !== language)
          await page.getByTestId('language-switch').click();
        await expect(page.locator('html')).toHaveAttribute(
          'dir',
          language === 'ar' ? 'rtl' : 'ltr',
        );
        for (const theme of ['light', 'dark'] as const) {
          await setTheme(page, theme);
          expect(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
          ).toBe(true);
          if (
            path.endsWith('learner-1') &&
            ((language === 'ar' && theme === 'light') || (language === 'en' && theme === 'dark'))
          )
            await page.screenshot({
              path: `.tools/qa/student-portal-${language}-${width}.png`,
              fullPage: true,
              animations: 'disabled',
            });
        }
      }
    }
  }
  await page
    .getByRole('searchbox', { name: 'Search tasks', exact: true })
    .fill('unmatched-task-example');

  await expect(page.getByRole('heading', { name: 'No tasks found.', exact: true })).toBeVisible();
  await page.keyboard.press('Tab');
  await expect(page.locator(':focus')).toBeVisible();
});
