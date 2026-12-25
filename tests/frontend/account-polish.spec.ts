import { test, expect, type Page } from '@playwright/test';
// Browser-only props: no account creation, authorization bypass or persistence.
async function fixture(page: Page, role: string, component = 'Dashboard', manage = false) {
  const name = {
    ar: '\u062d\u0633\u0627\u0628 \u062a\u062c\u0631\u064a\u0628\u064a',
    en: 'Demo Account',
  };
  const management = {
    admin: role === 'admin',
    base: role === 'admin' ? '/admin' : '/fixture',
    name,
    avatar_url: '/favicon.svg',
    student_base: role === 'student' ? '/fixture/learner' : null,
  };
  await page.route('**/demo/dashboard*', async (route) => {
    const response = await route.fetch();
    const html = await response.text();
    const match = html.match(
      /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/,
    );
    if (!match) throw new Error('Missing Inertia page');
    const data = JSON.parse(match[2]!);
    data.component = component;
    data.props = {
      ...data.props,
      management,
      workspaceRole: role,
      accountViewer: { name },
      studentViewer: role === 'student' ? { name, avatar_url: null } : null,
    };
    if (component === 'ChangePassword')
      Object.assign(data.props, {
        teacher: { slug: 'fixture', displayName: name, hasPublicPage: false },
        action: '/fixture/change-password',
        logoutUrl: '/fixture/logout',
      });
    if (component === 'TeacherTeam')
      Object.assign(data.props, {
        base: '/fixture',
        canManage: true,
        enabled: true,
        members: {
          data: [
            {
              id: 7,
              name,
              username: 'demo-assistant',
              mobile: '+999000000007',
              status: 'active',
              archived: false,
              version: 1,
              students_count: 2,
            },
          ],
          total: 1,
          current_page: 1,
          last_page: 1,
          from: 1,
          to: 1,
          links: [],
        },
        students: { data: [], total: 0, current_page: 1, last_page: 1, links: [] },
        teachers: [],
        filters: {},
      });
    if (component === 'AcademicOrganization')
      Object.assign(data.props, {
        base: '/fixture',
        section: 'catalog',
        kind: 'school_years',
        staff: true,
        canManage: false,
        records: { data: [], total: 0, current_page: 1, last_page: 1, links: [] },
        calendar: [],
        filters: { month: '2026-12' },
        options: null,
        timezone: 'Africa/Cairo',
        kinds: ['school_years', 'terms', 'grade_levels', 'subjects'],
        structure: {
          preset: 'school',
          layers: Object.fromEntries(
            ['school_years', 'terms', 'grade_levels', 'subjects', 'groups'].map((layer) => [
              layer,
              { on: true, one: { ar: layer, en: layer }, many: { ar: layer, en: layer } },
            ]),
          ),
        },
        presets: null,
      });
    if (component === 'StudentManagement')
      Object.assign(data.props, {
        students: {
          data: [],
          links: [],
          total: 0,
          from: null,
          to: null,
          current_page: 1,
          last_page: 1,
        },
        filters: {},
        options: { groups: [], grade_levels: [] },
        workspaces: [],
        workspacePagination: null,
        workspace: manage ? { id: 1, name } : null,
        canManage: manage,
        base: '/fixture/students',
      });
    if (component === 'PortfolioSettings')
      Object.assign(data.props, {
        portfolio: {
          handle: 'demo-account',
          name_ar: name.ar,
          name_en: name.en,
          headline_ar: name.ar,
          headline_en: 'Learning, one step at a time.',
          bio_ar: name.ar,
          bio_en: '',
          interests: [],
          team: [],
          skills: [],
          services: [],
          brand_mode: 'photo',
          brand_label: '',
          published: false,
          revision: 1,
        },
        imageUrl: '/favicon.svg',
        base: '/fixture/portfolio/settings',
      });
    if (route.request().headers()['x-inertia'])
      await route.fulfill({ json: data, headers: { 'X-Inertia': 'true' } });
    else
      await route.fulfill({
        response,
        body: html.replace(
          match[0],
          match[1] + JSON.stringify(data).replace(/</g, '\\u003c') + match[3],
        ),
      });
  });
  await page.goto('/demo/dashboard');
}
for (const role of ['owner', 'student', 'instructor', 'admin']) {
  test('account identity and menu remain stable: ' + role, async ({ page }, info) => {
    await page.setViewportSize({ width: role === 'student' ? 390 : 1280, height: 844 });
    await fixture(page, role);
    const trigger = page.locator('.account-trigger');
    await expect(trigger).toBeVisible();
    if (role === 'student' || role === 'instructor' || role === 'admin')
      await expect(trigger.locator('img')).toHaveCount(0);
    else await expect(trigger.locator('img')).toHaveAttribute('src', '/favicon.svg');
    const before = await page.locator('header').boundingBox();
    await trigger.click();
    const menu = page.getByRole('menu');
    await expect(menu).toBeVisible();
    const profile = menu
      .getByRole('menuitem')
      .filter({ hasText: /\u0627\u0644\u0628\u0631\u0648\u0641\u0627\u064a\u0644|Profile/ });
    await expect(profile).toHaveCount(role === 'instructor' ? 0 : 1);
    if (role !== 'instructor')
      await expect(profile).toHaveAttribute(
        'href',
        role === 'admin' ? '/admin/settings' : '/fixture/portfolio/settings',
      );
    expect((await page.locator('header').boundingBox())?.x).toBe(before?.x);
    expect((await page.locator('header').boundingBox())?.width).toBe(before?.width);
    await page.screenshot({ path: info.outputPath(role + '.png') });
    await page.keyboard.press('Escape');
    await expect(menu).toHaveCount(0);
    await expect(trigger).toBeFocused();
    await page.getByTestId('language-switch').click();
    await trigger.click();
    await expect(page.getByRole('menu')).toBeVisible();
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth),
    ).toBe(true);
  });
}
test('student directory uses one live search without group and grade selects', async ({ page }) => {
  await fixture(page, 'owner', 'StudentManagement');
  const filters = page.getByTestId('directory-filters');
  await expect(filters.locator('input[type="search"]')).toHaveCount(1);
  await expect(filters.locator('select')).toHaveCount(1);
  const request = page.waitForRequest(
    (req) => req.url().includes('search=') && req.headers()['x-inertia'] === 'true',
  );
  await filters.locator('input[type="search"]').fill('Demo');
  const url = new URL((await request).url());
  expect(url.searchParams.get('search')).toBe('Demo');
  expect(url.searchParams.get('search_by')).toBe('all');
  expect(url.searchParams.has('group')).toBe(false);
  expect(url.searchParams.has('grade_level')).toBe(false);
});

for (const role of ['owner', 'student']) {
  test('profile editor identity is responsive: ' + role, async ({ page }, info) => {
    await page.setViewportSize({ width: role === 'student' ? 390 : 1280, height: 844 });
    await fixture(page, role, 'PortfolioSettings');
    await expect(page.locator('.profile-avatar-large img')).toHaveAttribute('src', '/favicon.svg');
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth),
    ).toBe(true);
    await page.screenshot({ path: info.outputPath('profile-rtl.png') });
    await page.getByTestId('language-switch').click();
    await page.getByTestId('theme-trigger').click();
    await expect(page.locator('html')).toHaveClass(/dark/);
    await page.screenshot({ path: info.outputPath('profile-dark-ltr.png') });
    await page.locator('#pf-brand input[type="file"]').setInputFiles({
      name: 'preview.png',
      mimeType: 'image/png',
      buffer: Buffer.from(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX1sAAAAASUVORK5CYII=',
        'base64',
      ),
    });
    await expect(page.locator('.profile-avatar-large img')).toHaveAttribute('src', /^blob:/);
    await expect(page.locator('#pf-brand img')).toHaveAttribute('src', /^blob:/);
  });
}

test('student draft survives accidental close and Done is absent', async ({ page }) => {
  await fixture(page, 'owner', 'StudentManagement', true);
  await page.getByTestId('language-switch').click();
  await page.getByRole('button', { name: 'Add', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.getByRole('button', { name: 'Done', exact: true })).toHaveCount(0);
  const name = dialog.getByRole('textbox').first();
  await name.fill('Unsaved learner');
  await dialog.getByRole('button', { name: 'Close dialog', exact: true }).click();
  const confirm = page.getByRole('alertdialog');
  await expect(confirm).toBeVisible();
  await confirm.getByRole('button', { name: 'Cancel', exact: true }).click();
  await expect(name).toHaveValue('Unsaved learner');
  await page.mouse.click(2, 2);
  await expect(confirm).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(confirm).toHaveCount(0);
  await expect(name).toHaveValue('Unsaved learner');
  await page.keyboard.press('Escape');
  await expect(confirm).toBeVisible();
  await confirm.getByRole('button', { name: 'Discard changes', exact: true }).click();
  await expect(dialog).toHaveCount(0);
  await page.getByRole('button', { name: 'Add', exact: true }).click();
  await expect(page.getByRole('dialog').getByRole('textbox').first()).toHaveValue('');
});

test('owner navigation places portfolio and finance after overview, with salaries inside team', async ({
  page,
}) => {
  await fixture(page, 'owner');
  await expect(page.locator('aside a[href="/fixture/dashboard"]')).toBeVisible();
  const links = page.locator('aside a');
  const paths = await links.evaluateAll((nodes) => nodes.map((node) => node.getAttribute('href')));
  const overview = paths.indexOf('/fixture/dashboard');
  expect(paths.slice(overview, overview + 4)).toEqual([
    '/fixture/dashboard',
    '/fixture/portfolio/settings',
    '/fixture/finance',
    '/fixture/teachers',
  ]);
  expect(paths).not.toContain('/fixture/teachers/payroll');
});

test('password fields reveal explicitly and keep their values', async ({ page }) => {
  await fixture(page, 'owner', 'ChangePassword');
  await page.getByTestId('language-switch').click();
  const input = page.locator('input[autocomplete="new-password"]').first();
  await input.fill('Fictional-Password-123');
  await expect(input).toHaveAttribute('type', 'password');
  const buttons = page.getByRole('button', { name: 'Show password', exact: true });
  await expect(buttons).toHaveCount(3);
  await buttons.nth(1).click();
  await expect(input).toHaveAttribute('type', 'text');
  await expect(input).toHaveValue('Fictional-Password-123');
  await page.getByRole('button', { name: 'Hide password', exact: true }).click();
  await expect(input).toHaveAttribute('type', 'password');
});
test('assistant salary arrangement is inside editing, with no payroll tab or owner enable switch', async ({
  page,
}) => {
  await page.route('**/fixture/teachers/payroll?*', (route) =>
    route.fulfill({
      json: { month: '2026-12', plan: { basis: 'monthly', rate: '1500.00', revision: 1 } },
    }),
  );
  await page.setViewportSize({ width: 390, height: 900 });
  await fixture(page, 'owner', 'TeacherTeam');
  await page.getByTestId('language-switch').click();
  await expect(page.getByRole('button', { name: 'Enable teaching team', exact: true })).toHaveCount(
    0,
  );
  await expect(
    page.getByRole('button', { name: 'Disable teaching team', exact: true }),
  ).toHaveCount(0);
  await expect(
    page.locator('main').getByRole('navigation', { name: 'Teaching team', exact: true }),
  ).toHaveCount(0);
  await page.getByRole('button', { name: 'Edit teacher', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(
    dialog.getByRole('heading', { name: 'Salary arrangement', exact: true }),
  ).toBeVisible();
  await expect(dialog.locator('input[type="number"]')).toHaveValue('1500.00');
  await page.screenshot({ path: test.info().outputPath('salary-in-edit-mobile.png') });
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
    true,
  );
});

test('academic organization uses a direct entry and compact page tabs', async ({ page }, info) => {
  for (const width of [320, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    await fixture(page, 'owner', 'AcademicOrganization');
    await expect(page.locator('main h1')).toBeVisible();
    await expect(page.locator('aside a[href="/fixture/academics"]')).toHaveCount(1);
    await expect(page.locator('aside button[aria-controls*="academics"]')).toHaveCount(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
      true,
    );
    await page.screenshot({ path: info.outputPath('academics-rtl-' + width + '.png') });
    await page.getByTestId('language-switch').click();
    await page.getByTestId('theme-trigger').click();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
      true,
    );
  }
});
