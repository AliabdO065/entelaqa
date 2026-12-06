import { test, expect, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { setTheme } from './helpers';

async function login(page: Page, student = false) {
  test.skip(
    !process.env.AUTH_MANAGEMENT_PASSWORD,
    'Requires an explicitly prepared disposable database.',
  );
  await page.goto('/sample-alpha/login');
  if ((await page.locator('html').getAttribute('lang')) !== 'en')
    await page.getByTestId('language-switch').click();
  await page
    .getByRole('textbox', { name: 'Mobile number', exact: true })
    .fill(student ? '+9990000000011' : '+9990000000001');
  await page
    .getByLabel(/^Password\s*\*?$/)
    .fill(student ? process.env.AUTH_STUDENT_PASSWORD! : process.env.AUTH_MANAGEMENT_PASSWORD!);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(student ? '/sample-alpha/learner-1' : '/sample-alpha/dashboard');
}
async function lesson(page: Page) {
  await page.goto('/sample-alpha/attendance');
  await page.getByRole('link', { name: 'Browser attendance lesson', exact: true }).click();
  await expect(page.locator('main h1')).toHaveText('Browser attendance lesson');
  if (await page.getByRole('button', { name: 'Open attendance', exact: true }).isVisible()) {
    await page.getByRole('button', { name: 'Open attendance', exact: true }).click();
    await page
      .getByRole('alertdialog')
      .getByRole('button', { name: 'Confirm', exact: true })
      .click();
  }
  await expect(page.getByRole('button', { name: 'Scan with camera', exact: true })).toBeVisible();
}
async function cardUrl(page: Page) {
  const svg = page.getByRole('img', { name: 'Student QR card', exact: true });
  const png = (await svg.screenshot()).toString('base64');
  const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
  const asset = Object.values(manifest).find((entry: unknown) =>
    (entry as { src?: string }).src?.endsWith('/qr-scanner.min.js'),
  ) as { file: string };
  expect(asset).toBeTruthy();
  return page.evaluate(
    async ({ path, image }) => {
      const { default: Scanner } = await import(/* @vite-ignore */ path);
      const result = await Scanner.scanImage(image, { returnDetailedScanResult: true });
      return result.data as string;
    },
    { path: `/build/${asset.file}`, image: `data:image/png;base64,${png}` },
  );
}

test('real printed QR decodes, lookup requires confirmation, and corrections retain history', async ({
  page,
}) => {
  await login(page);
  await page.goto('/sample-alpha/learner-1/card');
  const url = await cardUrl(page);
  expect(new URL(url).pathname).toMatch(/^\/sample-alpha\/qr\/[a-f0-9]{32}$/);
  await lesson(page);
  await page.getByLabel('Card link or identifier', { exact: true }).fill(url);
  await page.getByRole('button', { name: 'Review student', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(
    dialog.getByRole('heading', { name: 'Fictional Learner 1', exact: true }),
  ).toBeVisible();
  await expect(
    dialog.getByRole('button', { name: 'Confirm attendance', exact: true }),
  ).toBeDisabled();
  await dialog.getByRole('checkbox').check();
  await dialog.getByRole('button', { name: 'Confirm attendance', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  const row = page
    .locator('article')
    .filter({ has: page.getByRole('link', { name: 'Fictional Learner 1', exact: true }) });
  await expect(row).toContainText('Present');
  await row.getByRole('button', { name: 'Correct record', exact: true }).click();
  await dialog.getByLabel('Attendance status', { exact: true }).selectOption('late');
  await dialog
    .getByLabel('Reason for correction', { exact: true })
    .fill('Verified arrival after lesson began.');
  await dialog.getByRole('button', { name: 'Save changes', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(row).toContainText('Late');
  await row.getByRole('button', { name: 'Correction history', exact: true }).click();
  await expect(dialog).toContainText('Verified arrival after lesson began.');
  await expect(dialog).toContainText('Fictional Teacher alpha');
});

test('replacement revokes the old identifier and guests cannot read private QR navigation', async ({
  page,
  browser,
}) => {
  await login(page);
  await page.goto('/sample-alpha/learner-1/card');
  const old = await cardUrl(page);
  await page.getByRole('button', { name: 'Replace card', exact: true }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm', exact: true }).click();
  await expect(page.getByRole('alertdialog')).not.toBeVisible();
  await expect(async () => expect(await cardUrl(page)).not.toBe(old)).toPass();
  const current = await cardUrl(page);
  await lesson(page);
  await page.getByLabel('Card link or identifier', { exact: true }).fill(old);
  await page.getByRole('button', { name: 'Review student', exact: true }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  const guest = await browser.newContext();
  try {
    const tab = await guest.newPage();
    await tab.goto(current);
    await expect(tab).toHaveURL('/sample-alpha/login');
    await expect(tab.locator('body')).not.toContainText('Fictional Learner 1');
  } finally {
    await guest.close();
  }
});

test('denied and unsupported camera retain manual attendance with explicit identity review', async ({
  page,
}) => {
  await page.addInitScript(() =>
    Object.defineProperty(navigator, 'mediaDevices', {
      configurable: true,
      value: {
        getUserMedia: async () => {
          throw new DOMException('Denied', 'NotAllowedError');
        },
      },
    }),
  );
  await login(page);
  await lesson(page);
  await page.getByRole('button', { name: 'Scan with camera', exact: true }).click();
  await expect(page.getByRole('alert')).toContainText('Camera access was denied.');
  const row = page
    .locator('article')
    .filter({ has: page.getByRole('link', { name: 'Fictional Learner 2', exact: true }) });
  await row.getByRole('button', { name: 'Manual attendance', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Attendance status', { exact: true }).selectOption('absent');
  await dialog.getByRole('checkbox').check();
  await dialog.getByRole('button', { name: 'Confirm attendance', exact: true }).click();
  await expect(dialog).not.toBeVisible();
  await expect(row).toContainText('Absent');
  await page.evaluate(() =>
    Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: undefined }),
  );
  await page.getByRole('button', { name: 'Scan with camera', exact: true }).click();
  await expect(page.getByRole('alert')).toContainText('A camera is unavailable');
});

test('cards and reports support both directions, themes, mobile desktop and private printing', async ({
  page,
}) => {
  await login(page);
  await lesson(page);
  const session = new URL(page.url()).pathname;
  for (const width of [360, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    for (const path of ['/sample-alpha/learner-1/card', session, `${session}/report`]) {
      await page.goto(path);
      for (const language of ['ar', 'en']) {
        if ((await page.locator('html').getAttribute('lang')) !== language)
          await page.getByTestId('language-switch').click();
        await expect(page.locator('html')).toHaveAttribute(
          'dir',
          language === 'ar' ? 'rtl' : 'ltr',
        );
        for (const theme of ['light', 'dark'] as const) {
          await setTheme(page, theme);
          expect(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
          ).toBe(true);
          if (language === 'ar' && theme === 'light')
            await page.screenshot({
              path: `.tools/qa/qr-ar-${path.endsWith('/card') ? 'card' : path.endsWith('/report') ? 'report' : 'attendance'}-${width}.png`,
              fullPage: true,
            });
        }
      }
      await page.screenshot({
        path: `.tools/qa/qr-${path.endsWith('/card') ? 'card' : path.endsWith('/report') ? 'report' : 'attendance'}-${width}.png`,
        fullPage: true,
      });
    }
  }
  await page.goto('/sample-alpha/learner-1/card');
  await page.emulateMedia({ media: 'print' });
  await expect(page.getByRole('img', { name: 'Student QR card', exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Replace card', exact: true })).not.toBeVisible();
  await page.screenshot({ path: '.tools/qa/qr-print.png', fullPage: true });
  await page.emulateMedia({ media: 'screen' });
});

test('student has a private card without staff replacement or attendance actions', async ({
  page,
}) => {
  await login(page, true);
  await page.goto('/sample-alpha/learner-1/card');
  await expect(page.getByRole('img', { name: 'Student QR card', exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Replace card', exact: true })).not.toBeVisible();
  await page.goto('/sample-alpha/learner-2/card');
  await expect(page.locator('body')).not.toContainText('Fictional Learner 2');
  await page.goto('/sample-alpha/attendance');
  await expect(
    page.getByRole('button', { name: 'Open attendance', exact: true }),
  ).not.toBeVisible();
});
