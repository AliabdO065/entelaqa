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
