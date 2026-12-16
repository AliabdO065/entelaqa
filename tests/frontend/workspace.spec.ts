import { openWithPreferences, setTheme } from './helpers';
import { test, expect, type Page } from '@playwright/test';
async function english(page: Page) {
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
}
async function openEnglish(page: Page, path: string) {
  if (path === '/demo/exams/builder') {
    await page.goto('/demo/dashboard/exams');
    await english(page);
  }
  await page.goto(path);
  if (path !== '/demo/exams/builder') await english(page);
}
async function closeDialog(page: Page) {
  await page.keyboard.press('Escape');
  const discard = page
    .getByRole('alertdialog')
    .getByRole('button', { name: 'Discard changes', exact: true });
  if (await discard.isVisible()) await discard.click();
  await expect(page.getByRole('dialog')).toHaveCount(0);
}

test('admin directory filters work and teacher provisioning remains a demo', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openEnglish(page, '/demo/admin/students');
  await page
    .getByRole('combobox', { name: 'All workspaces', exact: true })
    .selectOption({ label: 'The Mathematics Studio' });
  await expect(page.getByRole('cell', { name: /Sara Emad/ })).toBeVisible();
  await expect(page.getByRole('cell', { name: /Mariam Ahmed/ })).toHaveCount(0);
  await page.goto('/demo/admin/teachers');
  await page.getByRole('combobox', { name: 'All statuses' }).selectOption({ label: 'Draft' });
  await expect(page.getByRole('cell', { name: 'Karim Nabil', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Add teacher', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('button', { name: 'Review demo', exact: true }).click();
  await expect(dialog.getByRole('alert')).toContainText('required');
  for (const [name, value] of [
    ['Name in English', 'Sample Teacher'],
    ['Name in Arabic', 'معلّم تجريبي'],
    ['Workspace name in English', 'Sample Studio'],
    ['Workspace name in Arabic', 'مساحة تجريبية'],
    ['Mobile number', '+201000000099'],
    ['Workspace slug', 'sample-studio'],
  ])
    await dialog.getByRole('textbox', { name, exact: true }).fill(value);
  await dialog.getByRole('button', { name: 'Review demo', exact: true }).click();
  await expect(dialog.getByRole('status')).toContainText('No record was created');
  await closeDialog(page);
  await page.reload();
  await expect(page.getByRole('cell', { name: 'Sample Teacher', exact: true })).toHaveCount(0);
});

test('student drawer validates and sample credentials clear on close and navigation', async ({
  page,
}) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await openEnglish(page, '/demo/dashboard/students');
  const posts: string[] = [];
  page.on('request', (r) => {
    if (r.method() !== 'GET') posts.push(r.url());
  });
  const add = page.getByRole('button', { name: 'Add', exact: true });
  await add.click();
  let dialog = page.getByRole('dialog');
  await dialog.getByRole('button', { name: 'Review demo', exact: true }).click();
  await expect(dialog.getByRole('alert')).toBeFocused();
  await closeDialog(page);
  await expect(add).toBeFocused();
  await page.getByRole('button', { name: 'Edit: Mariam Ahmed', exact: true }).click();
  dialog = page.getByRole('dialog');
  await dialog
    .getByRole('textbox', { name: 'Name in English', exact: true })
    .fill('Changed sample');
  await dialog.getByRole('button', { name: 'Review demo', exact: true }).click();
  await expect(dialog.getByRole('status')).toContainText('No record');
  await closeDialog(page);
  await expect(page.locator('main')).toContainText('Mariam Ahmed');
  await page.getByRole('button', { name: 'Reset password: Mariam Ahmed', exact: true }).click();
  await page.getByRole('button', { name: 'Show sample credential' }).click();
  const value = await page.getByTestId('sample-credential').inputValue();
  expect(value).toMatch(/^DEMO-[A-F0-9]{12}$/);
  await closeDialog(page);
  await page.getByRole('button', { name: 'Reset password: Mariam Ahmed', exact: true }).click();
  await expect(page.getByTestId('sample-credential')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Show sample credential' })).toBeVisible();
  await closeDialog(page);
  await page.getByRole('link', { name: 'Mariam Ahmed', exact: true }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Mariam Ahmed');
  expect(posts).toEqual([]);
});

test('grade editing and result release never change fixtures', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await openEnglish(page, '/demo/dashboard/grades');
  await page
    .getByRole('button', { name: /Preview grade edit: Electric charges/ })
    .first()
    .click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('spinbutton', { name: 'Score', exact: true }).fill('999');
  await dialog.getByRole('button', { name: 'Review demo' }).click();
  await expect(dialog.getByRole('alert')).toContainText('maximum');
  await dialog.getByRole('spinbutton').fill('19');
  await dialog.getByRole('button', { name: 'Review demo' }).click();
  await expect(dialog.getByRole('status')).toContainText('No record');
  await closeDialog(page);
  await expect(page.getByRole('cell', { name: '18 / 20', exact: true })).toBeVisible();
  await page
    .getByRole('button', { name: /Preview result release/ })
    .first()
    .click();
  await page.getByRole('dialog').getByRole('button', { name: 'Review demo' }).click();
  await expect(page.getByRole('dialog').getByRole('status')).toContainText('No record');
  await closeDialog(page);
  await expect(page.getByRole('cell', { name: 'Not released', exact: true }).first()).toBeVisible();
});

test('scanner simulation checks a session roster and provides a manual fallback', async ({
  page,
}) => {
  await openEnglish(page, '/demo/dashboard/attendance');
  await page.getByRole('button', { name: 'Scanner preview', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toContainText('No camera permission');
  await dialog.getByRole('textbox', { name: 'Use a student reference instead' }).fill('ST-9999');
  await dialog.getByRole('button', { name: 'Look up sample' }).click();
  await expect(dialog.getByRole('alert')).toContainText('No sample student');
  await dialog.getByRole('textbox', { name: 'Use a student reference instead' }).fill('ST-0002');
  await dialog.getByRole('button', { name: 'Look up sample' }).click();
  await expect(dialog.getByRole('alert')).toContainText('not on');
  await expect(dialog.getByRole('button', { name: 'Preview attendance confirmation' })).toHaveCount(
    0,
  );
  await dialog.getByRole('textbox', { name: 'Use a student reference instead' }).fill('ST-0001');
  await dialog.getByRole('button', { name: 'Look up sample' }).click();
  const confirm = dialog.getByRole('button', { name: 'Preview attendance confirmation' });
  await expect(confirm).toBeDisabled();
  await dialog.getByRole('checkbox').check();
  await confirm.click();
  await expect(dialog.getByRole('status')).toContainText('No attendance was recorded');
  await closeDialog(page);
  await expect(page.getByRole('cell', { name: 'Unmarked', exact: true }).first()).toBeVisible();
});

test('task drafts and local checklists do not persist; student profile stays personal', async ({
  page,
}) => {
  await openEnglish(page, '/demo/student');
  await expect(page.locator('main')).not.toContainText('Nour Ibrahim');
  const checkbox = page.getByRole('checkbox').first();
  await checkbox.check();
  await page
    .getByRole('button', { name: /Task preview:/ })
    .first()
    .click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('textbox', { name: 'Draft response' }).fill('Local answer only');
  await dialog.getByRole('button', { name: 'Review a local draft' }).click();
  await expect(dialog.getByRole('status')).toContainText('No homework');
  await closeDialog(page);
  await page
    .getByRole('button', { name: /Task preview:/ })
    .first()
    .click();
  await expect(page.getByRole('dialog').getByRole('textbox')).toHaveValue('');
  await closeDialog(page);
  await page.reload();
  await expect(page.getByRole('checkbox').first()).not.toBeChecked();
  await page.goto('/demo/student/profile');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Mariam Ahmed');
  await expect(
    page.getByRole('img', { name: 'Illustrative QR layout — not scannable' }),
  ).toBeVisible();
  await expect(page.getByRole('button', { name: 'Reset password', exact: true })).toHaveCount(0);
});

test('builder validates a bilingual draft and exam attempt discards answers without grading', async ({
  page,
}) => {
  await openEnglish(page, '/demo/exams/builder');
  await page.getByRole('button', { name: 'Review exam draft', exact: true }).click();
  await expect(page.getByRole('alert')).toContainText('choose a draft answer');
  for (const select of await page
    .getByRole('combobox', { name: 'Draft answer choice', exact: true })
    .all())
    await select.selectOption({ index: 1 });
  await page.getByRole('button', { name: 'Add question', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Question 4', exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Remove question 4', exact: true }).click();
  await page.getByRole('button', { name: 'Review exam draft', exact: true }).click();
  const review = page.getByRole('dialog', { name: 'Exam draft preview', exact: true });
  await expect(review).toContainText('No exam was saved');
  await page.keyboard.press('Escape');
  await expect(review).toHaveCount(0);
  await expect(page.getByRole('dialog')).toBeVisible();
  await closeDialog(page);
  await expect(page).toHaveURL('/demo/dashboard/exams');
  await page.goto('/demo/exams/take');
  await expect(page.getByText('Draft answer choice', { exact: true })).toHaveCount(0);
  await page.getByRole('button', { name: 'Start demo attempt' }).click();
  await page.getByRole('radio').first().check();
  await page.getByRole('button', { name: 'Mark for review', exact: true }).click();
  await page.getByRole('button', { name: 'Next question', exact: true }).click();
  await page.getByRole('radio').last().check();
  await page.getByRole('button', { name: 'Finish demo attempt', exact: true }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Cancel', exact: true }).click();
  await expect(page.getByRole('radio').last()).toBeChecked();
  await page.getByRole('button', { name: 'Finish demo attempt', exact: true }).click();
  await page
    .getByRole('alertdialog')
    .getByRole('button', { name: 'Finish demo attempt', exact: true })
    .click();
  await expect(page.getByRole('status')).toContainText('No exam was submitted or graded');
  await page.getByRole('button', { name: 'Start again' }).click();
  await expect(page.getByRole('radio').first()).not.toBeChecked();
});

test('state designs recover without changing access or data', async ({ page }) => {
  await openEnglish(page, '/demo/states');
  const select = page.getByRole('combobox', { name: 'Display state · demo' });
  for (const state of ['empty', 'loading', 'error', 'forbidden']) {
    await select.selectOption(state);
    if (state === 'loading') await expect(page.locator('[aria-busy="true"]')).toBeVisible();
    else
      await expect(page.locator('main')).toContainText(
        state === 'empty'
          ? 'A fresh space'
          : state === 'error'
            ? 'Something needs'
            : 'needs permission',
      );
  }
  await page.getByRole('button', { name: 'Return to content' }).click();
  await select.selectOption('error');
  await page.getByRole('button', { name: 'Preview retry' }).click();
  await expect(page.getByRole('table')).toBeVisible();
});

test('RTL dialogs fit narrow screens and preserve language changes and keyboard focus', async ({
  page,
}) => {
  test.setTimeout(120000);
  for (const width of [320, 390, 1440]) {
    await page.setViewportSize({ width, height: 844 });
    await page.goto('/demo/admin/students');
    for (const locale of ['ar', 'en']) {
      if ((await page.locator('html').getAttribute('lang')) !== locale)
        await page.getByTestId('language-switch').click();
      const add = page.getByRole('button', {
        name: locale === 'ar' ? 'إضافة' : 'Add',
        exact: true,
      });
      await add.click();
      const dialog = page.getByRole('dialog');
      await expect(dialog).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr');
      await expect(
        dialog.getByRole('textbox', {
          name: locale === 'ar' ? 'الاسم بالإنجليزية' : 'Name in English',
          exact: true,
        }),
      ).toHaveAttribute('dir', 'ltr');
      await expect(
        dialog.getByRole('textbox', {
          name: locale === 'ar' ? 'الاسم بالعربية' : 'Name in Arabic',
          exact: true,
        }),
      ).toHaveAttribute('dir', 'rtl');
      await dialog
        .getByRole('button', {
          name: locale === 'ar' ? 'مراجعة المعاينة' : 'Review demo',
          exact: true,
        })
        .click();
      await expect(dialog.getByRole('alert')).toBeFocused();
      expect(await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
      for (let i = 0; i < 12; i++) {
        await page.keyboard.press('Tab');
        expect(await dialog.evaluate((el) => el.contains(document.activeElement))).toBe(true);
      }
      await closeDialog(page);
      await expect(add).toBeFocused();
    }
  }
  await openEnglish(page, '/demo/dashboard/students/03');
  await expect(page.locator('#exams')).not.toContainText('18 / 20');
  await page.goto('/demo/dashboard/students/01');
  await expect(page.locator('#exams')).toContainText('18 / 20');
});

test('workspace screens and overlays fit Arabic/English light/dark across breakpoints', async ({
  page,
}) => {
  test.setTimeout(360000);
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));
  const paths = [
    '/demo/admin',
    '/demo/admin/teachers',
    '/demo/admin/students',
    '/demo/admin/activity',
    '/demo/dashboard',
    '/demo/dashboard/students',
    '/demo/dashboard/groups',
    '/demo/dashboard/schedule',
    '/demo/dashboard/exams',
    '/demo/dashboard/grades',
    '/demo/dashboard/attendance',
    '/demo/dashboard/tasks',
    '/demo/dashboard/students/01',
    '/demo/student',
    '/demo/student/profile',
    '/demo/exams/builder',
    '/demo/exams/take',
    '/demo/states/forbidden',
  ];
  for (const width of [320, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: 1000 });
    for (const path of paths) {
      await page.goto(path);
      await expect(page.locator('main h1')).toBeVisible();
      for (const locale of ['ar', 'en']) {
        if (
          path !== '/demo/exams/builder' &&
          (await page.locator('html').getAttribute('lang')) !== locale
        )
          await page.getByTestId('language-switch').click();
        for (const theme of ['light', 'dark']) {
          if (path === '/demo/exams/builder')
            await openWithPreferences(page, path, locale as 'ar' | 'en', theme as 'light' | 'dark');
          else await setTheme(page, theme as 'light' | 'dark');
          expect(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
            `${width} ${path} ${locale} ${theme}`,
          ).toBe(true);
        }
      }
    }
  }
  expect(errors).toEqual([]);
});

test('capture staff, student, exam and scanner previews for visual review', async ({ page }) => {
  test.setTimeout(180000);
  for (const [width, height, label] of [
    [1440, 1000, 'desktop'],
    [390, 844, 'mobile'],
  ] as const) {
    await page.setViewportSize({ width, height });
    for (const [name, path] of [
      ['admin', '/demo/admin'],
      ['student-profile', '/demo/student/profile'],
      ['builder', '/demo/exams/builder'],
      ['attendance', '/demo/dashboard/attendance'],
    ] as const) {
      await openEnglish(page, path);
      for (const theme of ['light', 'dark']) {
        if (name === 'builder')
          await openWithPreferences(
            page,
            path,
            theme === 'dark' ? 'ar' : 'en',
            theme as 'light' | 'dark',
          );
        else {
          await setTheme(page, theme as 'light' | 'dark');
          if (theme === 'dark') await page.getByTestId('language-switch').click();
        }
        if (name === 'attendance')
          await page
            .getByRole('button', {
              name: theme === 'dark' ? 'معاينة الماسح' : 'Scanner preview',
              exact: true,
            })
            .click();
        await page.evaluate(async () => {
          await document.fonts.ready;
          (document.activeElement as HTMLElement | null)?.blur();
          scrollTo({ top: 0, behavior: 'instant' });
          await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
        });
        await page.screenshot({
          path: `.tools/qa/workspace-${name}-${label}-${theme}.png`,
          fullPage: name !== 'attendance',
        });
        if (name === 'attendance') await closeDialog(page);
      }
    }
  }
});

test('capture focused student and question screens', async ({ page }) => {
  for (const [width, height] of [
    [390, 844],
    [1440, 1000],
  ] as const) {
    await page.setViewportSize({ width, height });
    for (const path of ['/demo/student', '/demo/exams/take']) {
      await openEnglish(page, path);
      if (path.endsWith('/take'))
        await page.getByRole('button', { name: 'Start demo attempt' }).click();
      for (const theme of ['light', 'dark']) {
        await setTheme(page, theme as 'light' | 'dark');
        if (theme === 'dark') await page.getByTestId('language-switch').click();
        await page.evaluate(async () => {
          await document.fonts.ready;
          (document.activeElement as HTMLElement | null)?.blur();
          scrollTo({ top: 0, behavior: 'instant' });
          await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
        });
        await page.screenshot({
          path: `.tools/qa/workspace-${path.endsWith('/take') ? 'question' : 'student-top'}-${width}-${theme}.png`,
        });
      }
    }
  }
});
