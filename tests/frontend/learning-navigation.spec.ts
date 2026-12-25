import { test, expect } from '@playwright/test';
test('learning entry groups all six destinations with Inertia navigation at mobile and desktop sizes', async ({
  page,
}, info) => {
  const source = await page.request.get('/demo/dashboard');
  const html = await source.text();
  const match = html.match(
    /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/,
  );
  if (!match) throw new Error('Missing Inertia fixture');
  const original = JSON.parse(match[2]!);
  await page.route('**/fixture/**', async (route) => {
    const path = new URL(route.request().url()).pathname;
    const data = {
      ...original,
      component: 'LearningResources',
      url: path,
      props: {
        ...original.props,
        management: {
          admin: false,
          base: '/fixture',
          name: { ar: 'مساحة تجريبية', en: 'Demo workspace' },
        },
        workspaceRole: 'owner',
        base: '/fixture',
        resources: {
          data: [],
          total: 0,
          current_page: 1,
          last_page: 1,
          from: null,
          to: null,
          links: [],
        },
        filters: {},
        canManage: false,
        usedBytes: 0,
        quotaBytes: 524288000,
        teachers: [],
        selfId: null,
        shareGroups: [],
        shareStudents: [],
        maxUploadBytes: 1048576,
      },
    };
    if (route.request().headers()['x-inertia'])
      await route.fulfill({ json: data, headers: { 'X-Inertia': 'true' } });
    else
      await route.fulfill({
        status: 200,
        contentType: 'text/html',
        body: html.replace(
          match[0],
          match[1] + JSON.stringify(data).replace(/</g, '\\u003c') + match[3],
        ),
      });
  });
  for (const width of [320, 1440]) {
    await page.setViewportSize({ width, height: 1000 });
    await page.goto('/fixture/resources');
    const tabs = page.getByTestId('learning-navigation');
    await expect(tabs).toBeVisible();
    await expect(tabs.locator('nav').first().getByRole('link')).toHaveCount(3);
    await expect(page.locator('aside a[href="/fixture/resources"]')).toHaveCount(1);
    await expect(page.locator('aside button[aria-controls*="learning"]')).toHaveCount(0);
    await page.evaluate(() => {
      (window as unknown as { learningSentinel: string }).learningSentinel = 'same-document';
    });
    for (const path of [
      '/fixture/resources/reports',
      '/fixture/exams',
      '/fixture/grades',
      '/fixture/tasks',
      '/fixture/attendance',
    ]) {
      await tabs
        .locator('a[href="' + path + '"]')
        .first()
        .click();
      await expect(page).toHaveURL(path);
      expect(
        await page.evaluate(
          () => (window as unknown as { learningSentinel: string }).learningSentinel,
        ),
      ).toBe('same-document');
    }
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
      true,
    );
    await page.screenshot({ path: info.outputPath('learning-rtl-' + width + '.png') });
    await page.getByTestId('language-switch').click();
    await page.getByTestId('theme-trigger').click();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
      true,
    );
  }
});
