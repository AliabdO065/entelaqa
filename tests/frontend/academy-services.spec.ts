import { test, expect, type Page } from '@playwright/test';
// Presentation-only fictional props; authorization is tested separately against MySQL.
const name = { ar: 'حساب تجريبي', en: 'Demo Account' };
function serverPage(data: unknown[]) {
  return {
    data,
    current_page: 1,
    last_page: 1,
    total: data.length,
    prev_page_url: null,
    next_page_url: null,
  };
}
async function fixture(page: Page, component: string, role: 'owner' | 'student' | 'instructor') {
  await page.route('**/fixture/resources/reports/candidates*', (route) =>
    route.fulfill({ json: serverPage([{ id: 1, name }]) }),
  );
  await page.route('**/demo/dashboard', async (route) => {
    const response = await route.fetch();
    const html = await response.text();
    const match = html.match(
      /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/,
    );
    if (!match) throw Error('Missing page');
    const data = JSON.parse(match[2]!);
    data.component = component;
    const staff = role !== 'student';
    data.props = {
      ...data.props,
      management: {
        admin: false,
        base: '/fixture',
        name,
        student_base: staff ? null : '/fixture/learner',
      },
      workspaceRole: role,
      accountViewer: { name },
      base: '/fixture',
    };
    if (component === 'StudentReports')
      Object.assign(data.props, {
        records: serverPage([
          {
            id: 1,
            title: 'تقرير متابعة تجريبي',
            reported_on: '2026-12-01',
            filename: 'progress.pdf',
            size: 2048,
            archived: false,
            student: name,
            guardian: staff ? { name: 'ولي أمر تجريبي', mobile: '+201000000001' } : null,
            download_url: '/fixture/resources/reports/1/download',
          },
        ]),
        filters: {},
        canManage: staff,
        maxUploadBytes: 5242880,
      });
    if (component === 'InstructorSalary')
      Object.assign(data.props, {
        teachers: serverPage([{ id: 1, name }]),
        teacher: { id: 1, name },
        quote: {
          basis: 'percentage',
          rate: '15.00',
          units: 6,
          basis_amount: '3000.00',
          amount: '450.00',
          quote: 'a'.repeat(64),
          effective_month: '2026-11',
          revision: 1,
        },
        statement: null,
        plan: null,
        month: '2026-11',
        closedMonth: true,
        canManage: role === 'owner',
      });
    await route.fulfill({
      response,
      body: html.replace(
        match[0],
        match[1] + JSON.stringify(data).replace(/</g, '\u003c') + match[3],
      ),
    });
  });
  await page.goto('/demo/dashboard');
}
for (const component of ['StudentReports', 'InstructorSalary'])
  for (const mobile of [false, true])
    test(component + ' responsive ' + (mobile ? 'mobile' : 'desktop'), async ({ page }, info) => {
      const errors: string[] = [];
      page.on('pageerror', (error) => errors.push(error.message));
      await page.setViewportSize({ width: mobile ? 390 : 1440, height: 900 });
      await fixture(page, component, 'owner');
      await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(
        true,
      );
      await page.screenshot({ path: info.outputPath('rtl-light.png') });
      if (component === 'StudentReports') {
        await page.getByRole('button', { name: 'رفع تقرير', exact: true }).click();
        await expect(page.getByRole('dialog')).toBeVisible();
        await expect(
          page.getByRole('dialog').getByRole('button', { name: 'حساب تجريبي' }),
        ).toBeVisible();
        await page.getByRole('dialog').getByRole('button', { name: 'حساب تجريبي' }).click();
        await page.getByRole('textbox', { name: 'عنوان التقرير' }).fill('تقرير نموذجي');
      } else {
        await page.getByRole('button', { name: 'نظام الراتب', exact: true }).click();
        await expect(page.getByRole('dialog').locator('select')).toHaveCount(1);
        await page.getByRole('dialog').locator('select').selectOption('session');
      }
      await page.screenshot({ path: info.outputPath('dialog.png') });
      await page.keyboard.press('Escape');
      await page.getByRole('alertdialog').getByRole('button').last().click();
      await expect(page.getByRole('dialog')).toHaveCount(0);
      await page.getByTestId('language-switch').click();
      await page.getByTestId('theme-trigger').click();
      await expect(page.locator('html')).toHaveClass(/dark/);
      await page.screenshot({ path: info.outputPath('ltr-dark.png') });
      expect(errors).toEqual([]);
    });
test('student report view omits guardian contacts and staff upload', async ({ page }) => {
  await fixture(page, 'StudentReports', 'student');
  await expect(page.getByRole('button', { name: 'رفع تقرير', exact: true })).toHaveCount(0);
  await expect(page.getByText('ولي أمر تجريبي')).toHaveCount(0);
  await expect(page.locator('a[href="/fixture/resources/reports/1/download"]')).toBeVisible();
});
test('assistant salary is read only', async ({ page }) => {
  await fixture(page, 'InstructorSalary', 'instructor');
  await expect(page.getByRole('button', { name: 'نظام الراتب', exact: true })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'تأكيد صرف الراتب' })).toHaveCount(0);
  await page.getByTestId('language-switch').click();
  await expect(page.getByText('450.00', { exact: true })).toBeVisible();
});
