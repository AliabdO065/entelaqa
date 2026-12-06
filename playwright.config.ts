import { defineConfig } from '@playwright/test';
import { existsSync } from 'node:fs';
import { resolve } from 'node:path';
const php =
  process.env.PHP_BINARY ??
  (existsSync('.tools/php/php.exe') ? resolve('.tools/php/php.exe') : 'php');
const systemChrome =
  process.platform === 'win32' &&
  existsSync('C:/Program Files/Google/Chrome/Application/chrome.exe');
const port = Number(process.env.PLAYWRIGHT_PORT ?? '8000');
if (!Number.isInteger(port) || port < 1024 || port > 65535)
  throw new Error('Invalid PLAYWRIGHT_PORT');
const baseURL = `http://127.0.0.1:${port}`;
export default defineConfig({
  testDir: './tests/frontend',
  fullyParallel: false,
  workers: 1,
  timeout: 60000,
  use: {
    baseURL,
    browserName: 'chromium',
    channel: systemChrome ? 'chrome' : undefined,
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
  webServer: {
    stderr: process.env.PLAYWRIGHT_SERVER_LOGS ? 'pipe' : 'ignore',
    command: `"${php}" -S 127.0.0.1:${port} "${resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')}"`,
    cwd: resolve('public'),
    url: baseURL,
    reuseExistingServer: !process.env.CI && !process.env.PLAYWRIGHT_PORT,
    timeout: 120000,
  },
});
