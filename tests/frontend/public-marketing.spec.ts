import { setTheme } from './helpers';
import { test, expect, type Page } from '@playwright/test';

async function english(page: Page) {
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
}

async function screenshotTop(page: Page) {
  await page.evaluate(async () => {
    (document.activeElement as HTMLElement | null)?.blur();
    window.scrollTo({ top: 0, behavior: 'instant' });
    await new Promise<void>((resolve) =>
      requestAnimationFrame(() => requestAnimationFrame(() => resolve())),
    );
  });
}

test('home leads to the published database teacher page without invented courses or personal claims', async ({
  page,
}) => {
  await page.goto('/');
  await english(page);
  await page.getByRole('link', { name: 'Explore a teacher space', exact: true }).click();
  await expect(page).toHaveURL('/physics-studio');
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Browser Test Studio');
  await expect(page.getByText('A space for the teacher’s photo')).toBeVisible();
  await expect(
    page.getByText('The teacher’s verified background and qualifications will appear here.'),
  ).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Mechanics, step by step' })).toHaveCount(0);
  await expect(page.locator('main')).not.toContainText('Dr. Omar');
  await expect(page.getByRole('link', { name: /register|sign up|pay now/i })).toHaveCount(0);
  const first = page.locator('details').first();
  await first.locator('summary').focus();
  await page.keyboard.press('Enter');
  await expect(first).toHaveAttribute('open', '');
  await expect(first).toContainText('there is no public registration');
  await page.keyboard.press('Enter');
  await expect(first).not.toHaveAttribute('open', '');
});

test('inquiry transport errors remain private and can be retried (stubbed transport)', async ({
  page,
}) => {
  await page.goto('/');
  await english(page);
  const form = page.getByTestId('inquiry-form');
  await expect(form.getByTestId('preview-tools')).toHaveCount(0);
  await form.locator('button[type="submit"]').click();
  await expect(page.getByTestId('inquiry-errors')).toBeFocused();
  await form.getByRole('textbox', { name: 'Name', exact: true }).fill('Transport Test Visitor');
  await form.getByRole('textbox', { name: 'Mobile number', exact: true }).fill('01012345678');
  await form.getByRole('combobox', { name: /reaching out/ }).selectOption('parent');
  await form
    .getByRole('textbox', { name: 'Your message', exact: true })
    .fill('A fictional inquiry for the transport test.');
  let fail = true;
  await page.route('**/contact', async (route) => {
    await route.fulfill({
      status: fail ? 429 : 201,
      contentType: 'application/json',
      body: JSON.stringify(fail ? { message: 'Too many requests' } : { received: true }),
    });
  });
  await form.locator('button[type="submit"]').click();
  await expect(form.getByRole('alert').filter({ hasText: 'Too many messages' })).toBeVisible();
  expect(
    await page.evaluate(() =>
      JSON.stringify([history.state, { ...localStorage }, { ...sessionStorage }]).includes(
        'Transport Test Visitor',
      ),
    ),
  ).toBe(false);
  fail = false;
  await form.locator('button[type="submit"]').click();
  await expect(form.getByRole('heading', { name: 'Your inquiry was received.' })).toBeVisible();
  await form.getByRole('button', { name: 'Write another message' }).click();
  await expect(form.getByRole('textbox', { name: 'Name', exact: true })).toHaveValue('');
});
test('login sends real validation requests and never remembers passwords', async ({ page }) => {
  await page.goto('/physics-studio/login');
  await english(page);
  const form = page.getByTestId('login-form');
  await expect(form.getByTestId('mock-outcome')).toHaveCount(0);
  await form.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page.getByRole('textbox', { name: 'Mobile number', exact: true })).toBeFocused();
  await page.getByRole('textbox', { name: 'Mobile number', exact: true }).fill('+201012345678');
  await page.getByLabel(/^Password\s*\*?$/).fill('Invalid-Preview-Password-9!');
  await page.getByRole('button', { name: 'Show password', exact: true }).click();
  await expect(page.getByLabel(/^Password\s*\*?$/)).toHaveAttribute('type', 'text');
  await page.getByRole('button', { name: 'Hide password', exact: true }).click();
  const response = page.waitForResponse(
    (r) => r.request().method() === 'POST' && r.url().endsWith('/physics-studio/login'),
  );
  await form.getByRole('button', { name: 'Sign in', exact: true }).click();
  await response;
  await expect(form.getByRole('alert').filter({ hasText: 'incorrect' })).toBeVisible();
  await expect(page.getByLabel(/^Password\s*\*?$/)).toHaveValue('');
  expect(
    await page.evaluate(() =>
      JSON.stringify([history.state, { ...localStorage }, { ...sessionStorage }]).includes(
        'Invalid-Preview-Password-9!',
      ),
    ),
  ).toBe(false);
});

test('public mobile menu traps focus and navigates to contact and tenant login in both directions', async ({
  page,
}) => {
  await page.setViewportSize({ width: 390, height: 844 });
  for (const locale of ['en', 'ar']) {
    await page.goto('/physics-studio');
    if ((await page.locator('html').getAttribute('lang')) !== locale)
      await page.getByTestId('language-switch').click();
    await page.getByTestId('marketing-menu').click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await expect(dialog).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr');
    for (let i = 0; i < 12; i++) {
      await page.keyboard.press('Tab');
      expect(await dialog.evaluate((el) => el.contains(document.activeElement))).toBe(true);
    }
    await page.keyboard.press('Escape');
    await expect(page.getByTestId('marketing-menu')).toBeFocused();
    await page.getByTestId('marketing-menu').click();
    await dialog
      .getByRole('link', { name: locale === 'ar' ? 'لنتواصل' : 'Get in touch', exact: true })
      .click();
    await expect(dialog).not.toBeVisible();
    await expect(page).toHaveURL(/#contact$/);
    await expect(page.locator('#contact')).toBeFocused();
    await page.getByTestId('marketing-menu').click();
    await dialog
      .getByRole('link', {
        name: locale === 'ar' ? 'دخول مساحة التعلّم' : 'Workspace login',
        exact: true,
      })
      .click();
    await expect(page).toHaveURL('/physics-studio/login');
    await expect(dialog).not.toBeVisible();
  }
});

test('public pages fit every responsive breakpoint in Arabic/English and both themes', async ({
  page,
}) => {
  test.setTimeout(240000);
  const errors: string[] = [];
  page.on('pageerror', (e) => errors.push(e.message));
  for (const width of [320, 390, 640, 768, 1024, 1280, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    for (const path of ['/', '/physics-studio', '/physics-studio/login']) {
      await page.goto(path);
      await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
      for (const locale of ['ar', 'en']) {
        if ((await page.locator('html').getAttribute('lang')) !== locale)
          await page.getByTestId('language-switch').click();
        for (const theme of ['light', 'dark']) {
          await setTheme(page, theme as 'light' | 'dark');
          expect(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
            `${path} ${width} ${locale} ${theme}`,
          ).toBe(true);
        }
      }
    }
  }
  expect(errors).toEqual([]);
});

test('contact links land at the form below navigation, including repeated and cross-page visits', async ({
  page,
}) => {
  test.setTimeout(120000);
  for (const width of [320, 390, 768, 1440]) {
    await page.setViewportSize({ width, height: 844 });
    for (const locale of ['ar', 'en']) {
      for (const path of ['/', '/physics-studio']) {
        await page.goto(path);
        if ((await page.locator('html').getAttribute('lang')) !== locale)
          await page.getByTestId('language-switch').click();
        await page.evaluate(() => document.fonts.ready);
        const name = locale === 'ar' ? 'لنتواصل' : 'Get in touch';
        const navigate = async () => {
          if (width < 1024) {
            await page.getByTestId('marketing-menu').click();
            await page.getByRole('dialog').getByRole('link', { name, exact: true }).click();
          } else await page.locator('header').getByRole('link', { name, exact: true }).click();
        };
        await navigate();
        const assertPosition = async () => {
          await expect
            .poll(() =>
              page.locator('#contact').evaluate((el) => Math.round(el.getBoundingClientRect().top)),
            )
            .toBeGreaterThanOrEqual(80);
          await expect
            .poll(() =>
              page.locator('#contact').evaluate((el) => Math.round(el.getBoundingClientRect().top)),
            )
            .toBeLessThanOrEqual(110);
        };
        await assertPosition();
        await expect(
          page.getByTestId('inquiry-form').getByRole('textbox').first(),
        ).toBeInViewport();
        const send = page.getByTestId('inquiry-form').locator('button[type="submit"]');
        // Clicking contact must reveal the entire initial form, including its action.
        // Scrolling the action into view here would conceal the original regression.
        expect(
          await page.locator('#contact').evaluate((el) => el.getBoundingClientRect().bottom),
        ).toBeLessThanOrEqual(844);
        await expect(send).toBeInViewport();
        expect(await send.evaluate((el) => el.getBoundingClientRect().bottom)).toBeLessThanOrEqual(
          844,
        );
        await page.evaluate(() => scrollBy({ top: 350, behavior: 'instant' }));
        await navigate();
        await assertPosition();
        await expect(send).toBeInViewport();
      }
      await page.goto('/physics-studio/login');
      await page.locator('a[href="/physics-studio#contact"]').click();
      await expect
        .poll(() =>
          page.locator('#contact').evaluate((el) => Math.round(el.getBoundingClientRect().top)),
        )
        .toBeGreaterThanOrEqual(80);
      await expect
        .poll(() =>
          page.locator('#contact').evaluate((el) => Math.round(el.getBoundingClientRect().top)),
        )
        .toBeLessThanOrEqual(110);
    }
  }
});

test('mobile login prioritizes the complete real sign-in form without review tools', async ({
  page,
}) => {
  for (const [width, height] of [
    [320, 640],
    [390, 844],
    [768, 900],
    [1440, 900],
  ] as const) {
    await page.setViewportSize({ width, height });
    await page.goto('/physics-studio/login');
    for (const locale of ['ar', 'en']) {
      if ((await page.locator('html').getAttribute('lang')) !== locale)
        await page.getByTestId('language-switch').click();
      await page.evaluate(() => document.fonts.ready);
      await screenshotTop(page);
      const form = page.getByTestId('login-form');
      await expect(form.getByTestId('mock-outcome')).toHaveCount(0);
      await expect(form.getByTestId('preview-tools')).toHaveCount(0);
      const button = form.getByRole('button', {
        name: locale === 'ar' ? 'تسجيل الدخول' : 'Sign in',
        exact: true,
      });
      if (height >= 844) {
        expect(
          await button.evaluate((el) => el.getBoundingClientRect().bottom),
          `${width}, ${locale}: sign-in action`,
        ).toBeLessThanOrEqual(height);
      }
      await button.scrollIntoViewIfNeeded();
      await expect(button).toBeInViewport();
      expect(await form.evaluate((el) => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
      await setTheme(page, 'light');
      const toggle = page.getByTestId('theme-trigger');
      await expect(toggle).toHaveAccessibleName(
        locale === 'ar' ? 'التبديل إلى المظهر الداكن' : 'Switch to dark appearance',
      );
      await toggle.click();
      await expect(page.locator('html')).toHaveClass(/dark/);
      await expect(toggle).toHaveAttribute('aria-pressed', 'true');
      await expect(page.getByRole('menu')).toHaveCount(0);
      expect(await toggle.evaluate((el) => el.getBoundingClientRect().left)).toBeGreaterThanOrEqual(
        0,
      );
      expect(await toggle.evaluate((el) => el.getBoundingClientRect().right)).toBeLessThanOrEqual(
        width,
      );
      if (width === 390)
        await page.screenshot({ path: `.tools/qa/public-appearance-mobile-${locale}.png` });
      await page.keyboard.press('Space');
      await expect(page.locator('html')).not.toHaveClass(/dark/);
      await expect(page.getByTestId('theme-trigger')).toBeFocused();
    }
  }
});

test('capture marketing, teacher, inquiry and login previews', async ({ page }) => {
  test.setTimeout(120000);
  for (const [device, width, height] of [
    ['desktop', 1440, 1000],
    ['mobile', 390, 844],
  ] as const) {
    await page.setViewportSize({ width, height });
    for (const [screen, path] of [
      ['platform', '/'],
      ['teacher', '/physics-studio'],
      ['login', '/physics-studio/login'],
    ] as const) {
      await page.goto(path);
      await english(page);
      for (const [locale, theme] of [
        ['en', 'light'],
        ['ar', 'dark'],
      ] as const) {
        if ((await page.locator('html').getAttribute('lang')) !== locale)
          await page.getByTestId('language-switch').click();
        await setTheme(page, theme as 'light' | 'dark');
        await page.evaluate(() => document.fonts.ready);
        await screenshotTop(page);
        await page.screenshot({
          path: `.tools/qa/public-${screen}-${device}-${locale}.png`,
          fullPage: true,
        });
        await screenshotTop(page);
        await page.screenshot({ path: `.tools/qa/public-${screen}-${device}-${locale}-hero.png` });
        if (screen === 'teacher') {
          await page.locator('#contact').evaluate((el) => {
            (document.activeElement as HTMLElement | null)?.blur();
            window.scrollTo({
              top: el.getBoundingClientRect().top + scrollY - 104,
              behavior: 'instant',
            });
          });
          await page.screenshot({ path: `.tools/qa/public-contact-${device}-${locale}.png` });
          const send = page.getByTestId('inquiry-form').locator('button[type="submit"]');
          await send.scrollIntoViewIfNeeded();
          await page.screenshot({
            path: `.tools/qa/public-contact-bottom-${device}-${locale}.png`,
          });
        }
      }
    }
  }
});
