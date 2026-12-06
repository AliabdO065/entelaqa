# Entelaqa · انطلاقة

A bilingual educational SaaS platform for teachers and academies, built with Laravel, Vue and Inertia. Arabic RTL is the default; English LTR and light/dark appearance are available throughout.

The platform now has database-backed marketing/contact settings, separate admin/tenant authentication, teacher/student management, academics and scheduling, private QR/attendance, assessments/manual grades, and a connected student portal/task progress. No public signup, payment, hosted video or chat is included. Fictional `/demo/*` pages remain local/testing-only.

See [the final audit](docs/FINAL_AUDIT_REPORT.md), [stage matrix](docs/STAGE_COMPLETION_MATRIX.md), [QA evidence](docs/FINAL_QA_RESULTS.md) and [deployment checklist](docs/PRODUCTION_CHECKLIST.md). Software checks do not certify target hosting, physical cameras, SMTP or off-host recovery. The owner reconfirmed light/dark only; there is no system appearance mode.
[Platform guide (Arabic PDF)](docs/exports/Entelaqa-Platform-Guide-AR.pdf) | [Deployment](docs/DEPLOYMENT.md)

## Requirements and local setup

Real teacher/workspace management is available at `/admin/teachers`, with scoped management pages and owner settings at `/{teacherSlug}/settings`. See [WORKSPACE_MANAGEMENT.md](docs/WORKSPACE_MANAGEMENT.md) for transactional provisioning, lifecycle, avatars, safe slug changes and optional initial-owner seeding.

This workstation now has a dedicated persistent MySQL 8.4 server on port 3307, configured in the private `.env`. See the deployment guide for installation requirements; workstation-specific operator notes are retained locally. XAMPP's MariaDB on port 3306 is unchanged.

- PHP 8.4+ with Laravel/Composer-required extensions, Composer 2, Node 22.13+ within 22.x or Node 24+ (recommended), npm. The Node range includes the stricter ESLint 10 requirement.
- The existing XAMPP PHP 8.2 cannot run this application. A checksum-verified portable PHP 8.4 was downloaded to ignored `.tools/php/` for this workstation; it is not part of the source or a change to system PHP. Other checkouts need their own supported PHP runtime.
- MySQL 8.4 is the schema target (verified on 8.4.13). A DB connection is still unnecessary for frontend demos. File sessions/cache and synchronous queue remain intentional. XAMPP MariaDB is not substituted for MySQL schema verification.
- Configure the web server's document root to `public/`. Serving production needs supported PHP and built assets, with no persistent Node/SSR process.

```powershell
composer install
Copy-Item .env.example .env  # only if .env does not already exist
php artisan key:generate
npm.cmd ci
npm.cmd run build
php artisan serve --host=127.0.0.1 --port=8001
```

Use a PHP 8.4+ shell. On this workstation, replace `php` with `& '.tools\php\php.exe'`, and `composer` with `& '.tools\php\php.exe' 'C:\composer\composer.phar'`. Frontend previews do not require migrations. For schema verification use the isolated runner below; never refresh an existing application database to test migrations. For live reload, run `npm.cmd run dev` in a second terminal. Windows PowerShell may block `npm.ps1`; `npm.cmd` works without changing execution policy.

Open `http://127.0.0.1:8001/` for the platform home, `/physics-studio` for the first configurable teacher template, and `/physics-studio/login` for the login UI. Public content lives in `config/marketing.php`; see [PUBLIC_MARKETING.md](docs/PUBLIC_MARKETING.md). Inquiry forms remain simulations. Login submits real credentials to Laravel and requires a matching active database tenant; the configured public teacher template alone does not create an account.

With `APP_ENV=local` and `FRONTEND_DEMO_ENABLED=true`:

- `/demo/dashboard`: teacher overview and navigation to students, groups, schedule, exams, tasks and grades.
- `/demo/student`: student learning overview with own illustrative tasks/results.
- `/demo/components`: design library, form validation, empty/loading states and a confirmation example.

All fixture dates are deliberately fixed at 7 November 2026. All demo records are fictional. Demo routes return 404 in production even if the demo flag is enabled. Disable the flag in deployments; review the deployment and workflow release gates in AUTHENTICATION.md before handling real learners.

## Checks

For real MySQL schema verification, provide `SCHEMA_TEST_HOST`, `SCHEMA_TEST_PORT`, `SCHEMA_TEST_USER` and `SCHEMA_TEST_PASSWORD`, then run `php scripts/verify-schema.php`. It creates a disposable prefixed database, migrates/seeds, rolls back/rebuilds, runs the opt-in MySQL suite and removes only its own database. Use `--keep` for inspection. See [schema setup and safety](docs/SCHEMA_IMPLEMENTATION.md#reproducible-verification). The ordinary test suite skips MySQL tests until explicitly enabled; `php artisan test --testsuite=Frontend` stays database-free. The sample seeder requires local/testing and empty identity tables, and creates no known login password.

Staff and student previews now include `/demo/admin` (teachers, students, activity), teacher `/demo/dashboard/attendance`, staff student profiles, `/demo/student/profile`, `/demo/exams/builder`, `/demo/exams/take` and `/demo/states`. See [WORKSPACE_PREVIEWS.md](docs/WORKSPACE_PREVIEWS.md) for all routes, component contracts and mock-interaction limits. These are local/testing-only demonstrations; every form/action clearly states that nothing is saved or recorded.

```powershell
npm.cmd run format
npm.cmd run format:check
npm.cmd run lint
npm.cmd run types:check
npm.cmd run build
composer format:check
composer test
npm.cmd run test:browser
```

Browser tests use installed Chrome on Windows when available, otherwise Playwright Chromium, and start/stop a local PHP server automatically. If Chromium is needed and absent, provision it with `npx.cmd playwright install chromium` first. `PHP_BINARY` can select a supported PHP executable; the config detects ignored portable PHP on this workstation. Run the production build before browser tests. Generated screenshots and traces are ignored under `.tools/qa` and `test-results`.

## Source map

- `resources/js/layouts`: marketing, teacher dashboard, student and public login layouts.
- `resources/js/components`: shared navigation, data display, state and form components; `ui/button` follows the official shadcn-vue pattern.
- `resources/js/pages`: platform Marketing, TeacherPublic and PublicLogin, plus Dashboard, Student and Components demonstrations.
- `resources/js/i18n/dictionary.ts`: complete matching Arabic/English UI keys.
- `resources/js/composables`: preferences, navigation and fictional data adapters.
- `resources/css/app.css`: tokens, fonts, themes, typography and accessibility utilities.
- `app/Http`, `routes/web.php`, `config/frontend.php`: minimal Inertia rendering and demo environment gate.
- `tests`: HTTP boundary checks and browser interaction/responsiveness checks.
- `docs`: product/security plans and foundation decisions.

## Attribution

Laravel Vue starter kit: [official source](https://github.com/laravel/vue-starter-kit/tree/896f0d06df764d4318fb8b783c5cf737f2b12633), MIT. shadcn-vue component patterns: [official source](https://github.com/unovue/shadcn-vue), MIT. Reka UI provides accessible dialog/menu primitives; Lucide provides tree-shaken SVG icons. Cairo and Inter font files are self-hosted from Fontsource packages under the SIL Open Font License; their license texts remain in installed packages and are copied into the production build by the Vite configuration.
# Authentication milestone

Real tenant/admin session login, Policies and scoped private read-only pages are implemented. See [docs/AUTHENTICATION.md](docs/AUTHENTICATION.md) for the route inventory, phone normalization, session/security model and secure initial administrator provisioning. The existing marketing/contact and `/demo/*` previews retain their documented boundaries. No registration or public password recovery is available. Tenant logins require database tenants; `config/marketing.php` alone does not provision accounts. Default seeding now requires secure `INITIAL_ADMIN_*` environment configuration; invoke `SampleDataSeeder` explicitly only for disposable local/testing data.

