import { test, expect, type Page } from '@playwright/test';
test.use({ trace: 'off' });
async function login(page: Page, admin = false) {
  test.skip(!process.env.AUTH_FINANCE_PASSWORD, 'Requires owned disposable finance fixtures.');
  await page.goto(admin ? '/admin/login' : '/sample-alpha/login');
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
  await page
    .getByRole('textbox', { name: 'Mobile number', exact: true })
    .fill(admin ? process.env.AUTH_FINANCE_ADMIN_PHONE! : '+9990000000001');
  await page.getByLabel(/^Password\s*\*?$/).fill(process.env.AUTH_FINANCE_PASSWORD!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(admin ? /\/admin$/ : /\/sample-alpha\/dashboard$/);
}
test('fees, partial/full payments, expenses and reversals update real financial totals', async ({
  page,
}) => {
  await login(page);
  await page.goto('/sample-alpha/finance');
  const row = page.locator('.finance-table tbody tr').filter({ hasText: 'Fictional Learner 1' });
  await row.getByRole('button', { name: /^Set fees:/ }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.getByRole('combobox', { name: 'Fee type' })).toHaveValue('monthly');
  await dialog.getByRole('textbox', { name: 'Amount (EGP)' }).fill('300.00');
  await dialog.getByRole('checkbox').check();
  await dialog.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(row).toContainText('Unpaid');
  await row.getByRole('button', { name: /^Record payment:/ }).click();
  await dialog.getByRole('textbox', { name: 'Amount (EGP)' }).fill('100.00');
  await dialog.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(row).toContainText('Partly paid');
  await row.getByRole('button', { name: /^Record payment:/ }).click();
  await expect(dialog.getByRole('textbox', { name: 'Amount (EGP)' })).toHaveValue('200.00');
  await dialog.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(row).toContainText('Paid');
  await page.getByRole('button', { name: 'Add expense', exact: true }).click();
  await dialog.getByRole('textbox', { name: 'Amount (EGP)' }).fill('25.00');
  await dialog.getByRole('combobox', { name: 'Expense category' }).selectOption('rent');
  await dialog
    .getByRole('textbox', { name: 'What was this for?' })
    .fill('Fictional classroom rent');
  await dialog.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(page.getByText('275.00 EGP', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Cancel entry', exact: true }).first().click();
  await dialog.getByRole('textbox', { name: 'Reason for correction' }).fill('Fictional correction');
  await dialog.getByRole('checkbox').check();
  await dialog.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(page.getByText(/· Cancelled/)).toBeVisible();
});
