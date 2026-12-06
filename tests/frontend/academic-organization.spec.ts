import { test, expect, type Page } from '@playwright/test';
import { setTheme } from './helpers';
async function login(page: Page, role: 'teacher' | 'student' | 'admin' = 'teacher') {
  test.skip(
    !process.env.AUTH_MANAGEMENT_PASSWORD,
    'Requires explicit disposable academic fixtures.',
  );
  await page.goto(role === 'admin' ? '/admin/login' : '/sample-alpha/login');
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
  await page
    .getByRole('textbox', { name: 'Mobile number', exact: true })
    .fill(role === 'student' ? '+9990000000011' : '+9990000000001');
  await page
    .getByLabel(/^Password\s*\*?$/)
    .fill(
      role === 'student'
        ? process.env.AUTH_STUDENT_PASSWORD!
        : process.env.AUTH_MANAGEMENT_PASSWORD!,
    );
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(
    role === 'admin'
      ? '/admin'
      : role === 'student'
        ? '/sample-alpha/learner-1'
        : '/sample-alpha/dashboard',
  );
}
test('teacher creates academic structure, enrolls a student and generates actual weekly lessons', async ({
  page,
}) => {
  await login(page);
  const suffix = Date.now(),
    groupName = `Browser academic group ${suffix}`,
    subjectName = `Browser subject ${suffix}`;
  let groupPath: string | null = null;
  try {
    await page.goto('/sample-alpha/academics?kind=subjects');
    await page.getByRole('button', { name: 'Add entry', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Name in Arabic', { exact: false }).fill('مادة اختبار');
    await dialog.getByLabel('Name in English', { exact: false }).fill(subjectName);
    await dialog.getByLabel('Code', { exact: false }).fill(`browser-${suffix}`);
    await dialog.getByRole('button', { name: 'Save changes', exact: true }).click();
    await expect(dialog).not.toBeVisible();
    await expect(page.getByRole('heading', { name: subjectName, exact: true })).toBeVisible();
    await page.goto('/sample-alpha/groups');
    await page.getByRole('button', { name: 'Create group', exact: true }).click();
    await dialog.getByLabel('Name in Arabic', { exact: false }).fill('مجموعة اختبار خاصة');
    await dialog.getByLabel('Name in English', { exact: false }).fill(groupName);
    for (const label of ['Academic year', 'Grade level'])
      await dialog.getByLabel(label, { exact: false }).selectOption({ index: 1 });
    await dialog.getByLabel('Subject', { exact: false }).selectOption({ label: subjectName });
    await dialog.getByLabel('Capacity', { exact: false }).fill('10');
    await dialog.getByLabel('Classroom location', { exact: false }).fill(`Browser room ${suffix}`);
    await dialog.getByRole('button', { name: 'Save changes', exact: true }).click();
    await expect(dialog).not.toBeVisible();
    await page.getByRole('link', { name: groupName, exact: true }).click();
    await expect(page.locator('main h1')).toHaveText(groupName);
    groupPath = new URL(page.url()).pathname;
    const enrollSection = page
      .locator('section')
      .filter({ has: page.getByRole('heading', { name: 'Enroll students', exact: true }) });
    await enrollSection.getByRole('checkbox').first().check();
    await enrollSection.getByRole('button', { name: /Enroll students/ }).click();
    const roster = page
      .locator('section')
      .filter({ has: page.getByRole('heading', { name: 'Group students', exact: true }) });
    await expect(
      roster.getByRole('link', { name: 'Fictional Learner 1', exact: true }),
    ).toBeVisible();
    const parts = Object.fromEntries(
      new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Africa/Cairo',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
      })
        .formatToParts(new Date())
        .map((p) => [p.type, p.value]),
    );
    const next = new Date(`${parts.year}-${parts.month}-${parts.day}T12:00:00Z`);
    next.setUTCDate(next.getUTCDate() + ((8 - next.getUTCDay()) % 7 || 7));
    const from = next.toISOString().slice(0, 10);
    next.setUTCDate(next.getUTCDate() + 14);
    const until = next.toISOString().slice(0, 10);
    await page.getByRole('button', { name: 'Add recurring entry', exact: true }).click();
    await dialog.getByLabel('Start time', { exact: false }).fill('18:00');
    await dialog.getByLabel('End time', { exact: false }).fill('19:00');
    await dialog.getByLabel('From', { exact: false }).fill(from);
    await dialog.getByLabel('Until', { exact: false }).fill(until);
    await dialog.getByLabel('Lesson topic in Arabic', { exact: false }).fill('مراجعة اختبار');
    await dialog
      .getByLabel('Lesson topic in English', { exact: false })
      .fill(`Browser revision ${suffix}`);
    await dialog.getByRole('button', { name: 'Save changes', exact: true }).click();
    await expect(dialog).not.toBeVisible();
    await page.getByRole('button', { name: 'Generate lessons', exact: true }).click();
    await dialog.getByLabel('From', { exact: false }).fill(from);
    await dialog.getByLabel('Until', { exact: false }).fill(until);
    await dialog.getByRole('button', { name: 'Generate lessons', exact: true }).click();
    await expect(dialog).not.toBeVisible();
    await expect(page.getByRole('status')).toContainText('Lessons generated: 3');
    await page.goto(`/sample-alpha/sessions?month=${from.slice(0, 7)}&view=calendar`);
    await page.getByRole('link', { name: new RegExp(`^${from}:`) }).click();
    await expect(page).toHaveURL(new RegExp(`day=${from}`));
    await expect(
      page.getByRole('heading', { name: `Browser revision ${suffix}`, exact: true }),
    ).toHaveCount(1);
    await expect(
      page.getByRole('heading', { name: `Browser revision ${suffix}`, exact: true }),
    ).toBeVisible();
  } finally {
    if (groupPath) {
      const token = (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value;
      await page.request.post(`${groupPath}/archive`, {
        form: { confirmed: '1' },
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token ?? '') },
      });
    }
  }
});
test('academic pages preserve Arabic English light dark and mobile desktop layouts', async ({
  page,
}) => {
  await login(page);
  for (const width of [360, 1440]) {
    await page.setViewportSize({ width, height: 950 });
    for (const path of [
      '/sample-alpha/academics',
      '/sample-alpha/groups',
      '/sample-alpha/sessions',
    ]) {
      await page.goto(path);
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
    await expect(page.locator('main')).toHaveCSS('opacity', '1');
    await page.screenshot({ path: `.tools/qa/academic-calendar-${width}.png` });
  }
});
test('student calendar and groups contain only private learning views', async ({ page }) => {
  test.skip(!process.env.AUTH_STUDENT_PASSWORD, 'Requires a disposable student credential.');
  await login(page, 'student');
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/sample-alpha/groups');
  await expect(page.getByRole('button', { name: 'Create group', exact: true })).not.toBeVisible();
  await page.locator('main').getByRole('link', { name: 'Sample Group a', exact: true }).click();
  await expect(page.getByRole('link', { name: 'Groups', exact: true }).first()).toHaveAttribute(
    'aria-current',
    'location',
  );
  await expect(
    page.getByRole('heading', { name: 'Group students', exact: true }),
  ).not.toBeVisible();
  await expect(
    page.getByRole('heading', { name: 'Enroll students', exact: true }),
  ).not.toBeVisible();
  await page.goto('/sample-alpha/sessions');
  await page.getByTestId('language-switch').click();
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
    true,
  );
  await expect(page.locator('main')).toHaveCSS('opacity', '1');
  await page.screenshot({ path: '.tools/qa/academic-student-ar-mobile.png' });
});
test('admin manages a target workspace without receiving teacher authentication', async ({
  page,
}) => {
  await login(page, 'admin');
  await page.goto('/admin/teachers');
  const target = await page
    .getByRole('link', { name: 'Fictional alpha Studio', exact: true })
    .getAttribute('href');
  await page.goto(`${target}/groups`);
  await expect(page.getByText('Platform management · administrator identity')).toBeVisible();
  await page.goto('/sample-alpha/groups');
  await expect(page).toHaveURL('/sample-alpha/login');
});
