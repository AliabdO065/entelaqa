import { setTheme } from './helpers';
import { test, expect } from '@playwright/test';

test('Arabic is initial; one-click light/dark preference persists independently of the device', async ({
  page,
}) => {
  await page.emulateMedia({ colorScheme: 'dark' });
  await page.goto('/demo/dashboard');
  await expect(page.locator('html')).not.toHaveClass(/dark/);
  await expect(page.getByTestId('theme-trigger')).toHaveAttribute('aria-pressed', 'false');
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
  await expect(page.getByRole('heading', { level: 1 })).toContainText('صباح الخير');
  await page.getByTestId('language-switch').click();
  await expect(page.locator('html')).toHaveAttribute('dir', 'ltr');
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Good morning');
  await setTheme(page, 'dark');
  await expect(page.getByRole('menu')).toHaveCount(0);
  await page.emulateMedia({ colorScheme: 'light' });
  await expect(page.locator('html')).toHaveClass(/dark/);
  await page.reload();
  await expect(page.locator('html')).toHaveClass(/dark/);
  await setTheme(page, 'light');
  await page.emulateMedia({ colorScheme: 'dark' });
  await expect(page.locator('html')).not.toHaveClass(/dark/);
  await page.goto('/demo/student');
  await expect(page.locator('html')).toHaveAttribute('lang', 'en');
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Mariam');
  await page.getByTestId('language-switch').click();
  const fraction = page.getByText('٩٤ / ١٠٠', { exact: true });
  expect(
    await fraction.evaluate((el) => {
      const text = el.firstChild;
      if (!(text instanceof Text)) throw new Error('Missing displayed grade');
      const slash = text.data.indexOf('/');
      const numerator = document.createRange();
      numerator.setStart(text, 0);
      numerator.setEnd(text, slash);
      const denominator = document.createRange();
      denominator.setStart(text, slash + 1);
      denominator.setEnd(text, text.length);
      return numerator.getBoundingClientRect().left < denominator.getBoundingClientRect().left;
    }),
  ).toBe(true);
});

test('appearance bootstrap and legacy preferences use the same light default', async ({
  page,
  context,
}) => {
  await page.emulateMedia({ colorScheme: 'dark' });
  await page.route('**/build/assets/app-*.js', (route) => route.abort());
  await page.goto('/demo/components');
  await expect(page.locator('html')).not.toHaveClass(/dark/);
  await context.addCookies([
    { name: 'athar_appearance', value: 'dark', url: 'http://127.0.0.1:8000' },
  ]);
  await page.reload();
  await expect(page.locator('html')).toHaveClass(/dark/);
  await page.unroute('**/build/assets/app-*.js');
  for (const value of ['system', 'invalid']) {
    await context.addCookies([{ name: 'athar_appearance', value, url: 'http://127.0.0.1:8000' }]);
    await page.goto('/demo/dashboard');
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await expect(page.locator('html')).not.toHaveClass(/dark/);
    expect(
      (await context.cookies()).find((cookie) => cookie.name === 'athar_appearance')?.value,
    ).toBe('light');
  }
});

test('table search, group filter, empty state and pagination work', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.goto('/demo/dashboard/students');
  await page.getByTestId('language-switch').click();
  await expect(page.getByRole('cell', { name: /Mariam Ahmed/ })).toBeVisible();
  await page.getByRole('button', { name: 'Next page' }).click();
  await expect(page.getByRole('cell', { name: /Omar Tarek/ })).toBeVisible();
  await page.getByTestId('table-search').fill('Nour');
  await expect(page.getByRole('cell', { name: /Nour Ibrahim/ })).toBeVisible();
  await expect(page.getByRole('cell', { name: /Omar Tarek/ })).toHaveCount(0);
  await page.getByTestId('table-search').fill('not-a-student');
  await expect(page.getByRole('heading', { name: 'No matches found' })).toBeVisible();
  await page.getByRole('button', { name: 'Reset filters' }).click();
  await page
    .getByRole('combobox', { name: 'All groups' })
    .selectOption({ label: 'Grade 11 · Group B' });
  await expect(page.getByRole('cell', { name: /Mariam Ahmed/ })).toHaveCount(0);
  await expect(page.getByRole('cell', { name: /Youssef Ali/ })).toBeVisible();
});

test('mobile drawer traps focus, closes with Escape and navigates', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/demo/dashboard');
  await page.getByTestId('mobile-menu').click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  for (let i = 0; i < 18; i++) {
    await page.keyboard.press('Tab');
    expect(await dialog.evaluate((el) => el.contains(document.activeElement))).toBe(true);
  }
  await page.keyboard.press('Escape');
  await expect(dialog).not.toBeVisible();
  await expect(page.getByTestId('mobile-menu')).toBeFocused();
  await page.getByTestId('mobile-menu').click();
  await dialog.getByRole('link', { name: 'الطلاب', exact: true }).click();
  await expect(page).toHaveURL(/dashboard\/students/);
  await expect(dialog).not.toBeVisible();
});

test('form validation and confirmation support keyboard dismissal without losing input', async ({
  page,
}) => {
  await page.goto('/demo/components');
  await page.getByTestId('language-switch').click();
  await page.getByRole('button', { name: 'Check example' }).click();
  await expect(page.getByRole('alert')).toContainText('Please enter a name.');
  await expect(page.getByLabel('Full name')).toBeFocused();
  await page.getByLabel('Full name').fill('Mariam');
  await page.getByRole('button', { name: 'Check example' }).click();
  await expect(page.getByText('Looks good. This example hasn’t been saved.')).toBeVisible();
  await page.getByRole('button', { name: 'Clear form' }).click();
  await expect(page.getByRole('alertdialog')).toBeVisible();
  await page.getByRole('button', { name: 'Cancel', exact: true }).click();
  await expect(page.getByLabel('Full name')).toHaveValue('Mariam');
  await expect(page.getByRole('button', { name: 'Clear form' })).toBeFocused();
  await page.getByRole('button', { name: 'Clear form' }).click();
  await page.getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(page.getByLabel('Full name')).toHaveValue('');
  await expect(page.getByRole('button', { name: 'Clear form' })).toBeFocused();
});

test('all layouts fit narrow/mobile/desktop viewports in both locales and themes', async ({
  page,
}) => {
  test.setTimeout(240000);
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));
  for (const width of [320, 390, 1440]) {
    await page.setViewportSize({ width, height: 1000 });
    for (const path of ['/', '/demo/dashboard', '/demo/student', '/demo/components']) {
      await page.goto(path);
      await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
      // Only the student preview still uses the absolutely positioned orbit artwork.
      if (path === '/demo/student') {
        expect(
          await page
            .getByTestId('orbit-illustration')
            .first()
            .evaluate((el) => getComputedStyle(el).position),
        ).toBe('absolute');
      }
      for (const locale of ['ar', 'en']) {
        if ((await page.locator('html').getAttribute('lang')) !== locale)
          await page.getByTestId('language-switch').click();
        for (const theme of ['light', 'dark']) {
          await setTheme(page, theme as 'light' | 'dark');
          expect(
            await page.evaluate(
              () => document.documentElement.scrollWidth <= window.innerWidth + 1,
            ),
            `${path}, ${width}, ${locale}, ${theme}`,
          ).toBe(true);
        }
      }
    }
  }
  expect(errors).toEqual([]);
});

test('capture representative desktop and mobile previews', async ({ page }) => {
  for (const [name, width, height] of [
    ['desktop', 1440, 1000],
    ['mobile', 390, 844],
  ] as const) {
    await page.setViewportSize({ width, height });
    for (const [screen, path] of [
      ['marketing', '/'],
      ['dashboard', '/demo/dashboard'],
      ['student', '/demo/student'],
    ] as const) {
      await page.goto(path);
      if ((await page.locator('html').getAttribute('lang')) !== 'en')
        await page.getByTestId('language-switch').click();
      await setTheme(page, 'light');
      await page.evaluate(() => document.fonts.ready);
      await page.screenshot({ path: `.tools/qa/${screen}-${name}.png`, fullPage: true });
      await page.getByTestId('language-switch').click();
      await setTheme(page, 'dark');
      await page.evaluate(() => document.fonts.ready);
      await page.screenshot({ path: `.tools/qa/${screen}-${name}-ar-dark.png`, fullPage: true });
    }
  }
});
