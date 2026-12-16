import { test, expect } from '@playwright/test';
test('teacher public WhatsApp uses only the public phone and fits narrow screens', async ({
  page,
}) => {
  let phone: string | null = '+9990000000001';
  const pair = {
    ar: '\u062d\u0633\u0627\u0628 \u062a\u062c\u0631\u064a\u0628\u064a',
    en: 'Demo Teacher',
  };
  await page.route('**/demo/dashboard', async (route) => {
    const response = await route.fetch();
    const html = await response.text();
    const match = html.match(
      /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/,
    );
    if (!match) throw new Error('Missing Inertia page');
    const data = JSON.parse(match[2]!);
    data.component = 'TeacherPublic';
    data.props = {
      ...data.props,
      teacher: {
        slug: 'demo-teacher',
        displayName: pair,
        headline: pair,
        biography: pair,
        subjects: [],
        contactPhone: phone,
      },
      site: { name: pair, baseUrl: 'http://localhost', bio: pair },
      contactToken: 'demo',
    };
    await route.fulfill({
      response,
      body: html.replace(
        match[0],
        match[1] + JSON.stringify(data).replace(/</g, '\\u003c') + match[3],
      ),
    });
  });
  for (const width of [320, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/demo/dashboard');
    const buttons = page.getByTestId('teacher-whatsapp');
    await expect(buttons).toHaveCount(3);
    for (const button of await buttons.all()) {
      await expect(button).toHaveAttribute('href', 'https://wa.me/9990000000001');
      await expect(button).toHaveAttribute('rel', 'noopener noreferrer');
    }
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
      true,
    );
    await page.getByTestId('language-switch').click();
    await page.getByTestId('theme-trigger').click();
    await expect(page.locator('header').getByTestId('teacher-whatsapp')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(
      true,
    );
  }
  phone = null;
  await page.reload();
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  await expect(page.getByTestId('teacher-whatsapp')).toHaveCount(0);
});
