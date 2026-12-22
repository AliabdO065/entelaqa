import { test, expect } from '@playwright/test';

test('real login requires first-password change and supports logout without saving secrets', async ({
  page,
}) => {
  test.skip(
    !process.env.AUTH_BROWSER_PASSWORD,
    'Requires the explicitly provisioned disposable MySQL browser fixture.',
  );
  const initialPassword = process.env.AUTH_BROWSER_PASSWORD!;
  const newPassword = `${initialPassword.slice(0, 32)}-Changed-9!`;
  await page.goto('/physics-studio/login');
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
  await page.getByRole('textbox', { name: 'Mobile number', exact: true }).fill('01012345678');
  await page.getByLabel(/^Password\s*\*?$/).fill(initialPassword);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL('/physics-studio/change-password');
  await page.goto('/physics-studio/dashboard');
  await expect(page).toHaveURL('/physics-studio/change-password');
  await page.getByLabel('Current password', { exact: false }).fill(initialPassword);
  await page.getByLabel('New password', { exact: false }).first().fill(newPassword);
  await page.getByLabel('Confirm new password', { exact: false }).fill(newPassword);
  await page.getByRole('button', { name: 'Save password', exact: true }).click();
  await expect(page).toHaveURL('/physics-studio/dashboard');
  await expect(
    page.getByRole('heading', { name: 'Browser Test Studio', exact: true }),
  ).toBeVisible();
  for (const secret of [initialPassword, newPassword]) {
    expect(
      await page.evaluate(
        (value) =>
          JSON.stringify([history.state, { ...localStorage }, { ...sessionStorage }]).includes(
            value,
          ),
        secret,
      ),
    ).toBe(false);
  }
  await page.getByRole('button', { name: 'Sign out', exact: true }).click();
  await expect(page).toHaveURL('/physics-studio/login');
  await page.goto('/physics-studio/dashboard');
  await expect(page).toHaveURL('/physics-studio/login');
});

for (const reveal of [false, true]) {
  test(
    'autofill submits visible credentials and clears the password' +
      (reveal ? ' when revealed' : ''),
    async ({ page }) => {
      test.skip(
        !process.env.AUTH_AUTOFILL_LOGIN_PATH,
        'Requires an explicitly selected local fixture login page.',
      );
      const path = process.env.AUTH_AUTOFILL_LOGIN_PATH!;
      expect(path).toMatch(/^\/[a-z0-9-]+\/login$/);
      await page.goto(path);
      if ((await page.locator('html').getAttribute('lang')) !== 'en')
        await page.getByTestId('language-switch').click();
      await page.getByRole('button', { name: 'Username', exact: true }).click();
      const username = page.getByLabel(/^Username\s*\*?$/);
      const password = page.locator('input[autocomplete="current-password"]');
      // Deliberately bypass input events, as some password managers do.
      await username.evaluate((input) => {
        (input as HTMLInputElement).value = 'autofill-example';
      });
      await password.evaluate((input) => {
        (input as HTMLInputElement).value = 'Autofill-Example-Only-123!';
      });
      if (reveal) await page.getByRole('button', { name: 'Show password', exact: true }).click();
      // Never submit example credentials to a real backend; intercept this login POST.
      let submitted: Record<string, string> | undefined;
      await page.route('**' + path, async (route) => {
        if (route.request().method() !== 'POST') return route.continue();
        submitted = route.request().postDataJSON();
        const response = await route.fetch({
          method: 'GET',
          postData: '',
          headers: {
            'X-Inertia': 'true',
            Accept: 'text/html, application/xhtml+xml',
            'X-Inertia-Version': route.request().headers()['x-inertia-version'] ?? '',
          },
        });
        await route.fulfill({ response });
      });
      await page.getByRole('button', { name: 'Sign in', exact: true }).click();
      await expect.poll(() => submitted?.password).toBe('Autofill-Example-Only-123!');
      expect(submitted?.username).toBe('autofill-example');
      expect(submitted?.login_method).toBe('username');
      await expect(password).toHaveValue('');
      await expect(password).toHaveAttribute('type', 'password');
      expect(
        await page.evaluate(() =>
          JSON.stringify([history.state, { ...localStorage }, { ...sessionStorage }]).includes(
            'Autofill-Example-Only-123!',
          ),
        ),
      ).toBe(false);
    },
  );
}
