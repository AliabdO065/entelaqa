# Entelaqa | انطلاقة

A bilingual platform that helps teachers and academies manage their students, learning activities, and daily operations in one place.

منصة للمدرسين والأكاديميات لتنظيم الطلاب والحصص والاختبارات والأنشطة، بهوية مستقلة لكل مساحة وعربية وإنجليزية من البداية.

## Features

- Independent teacher workspaces, tenant-scoped accounts, and platform administration.
- Student management, CSV imports, profiles, and secure credential resets.
- Academic years, subjects, groups, enrollment, schedules, and class sessions.
- QR student cards and teacher-confirmed attendance.
- Online assessments, automatic objective scoring, manual grades, and published results.
- Student dashboards, tasks, shared learning files, polls, and weekly challenges.
- Student fee tracking, collections, expenses, and financial summaries.
- Optional teaching teams with restricted access and assigned students.
- Public portfolios, workspace branding, and contact inquiries.
- Arabic RTL, English LTR, responsive layouts, and light/dark themes.

## Technology

Laravel 13 · PHP 8.4 · MySQL 8.4 · Vue 3 · TypeScript · Inertia.js 3 · Tailwind CSS 4 · shadcn-vue patterns

## Local setup

Requirements: PHP compatible with `composer.lock` (8.4.1 or newer within PHP 8.4), Composer 2, MySQL 8.4, and Node.js 22.13+ within 22.x or Node.js 24+.

```sh
git clone https://github.com/AliabdO065/entelaqa.git
cd entelaqa
composer install
npm ci
```

Copy `.env.example` to `.env` only for a new installation. Configure the database connection and the initial administrator variables described in [Authentication](docs/AUTHENTICATION.md).

```sh
php artisan key:generate
php artisan migrate
npm run build
php artisan serve
```

Provision the initial administrator after configuring valid `INITIAL_ADMIN_*` credentials:

```sh
php artisan db:seed --class=InitialSuperAdminSeeder
```

For frontend development, run `npm run dev` in a second terminal. On Windows PowerShell, use `npm.cmd` if script execution is restricted. Never replace an existing `.env` or regenerate an existing application's key during an update.

## Access and privacy

There is no public registration. Authorized staff create teacher and student accounts. Platform administrators and tenant accounts are separate; students access their own protected records. Public student portfolios require explicit publication, and QR cards identify students without authenticating them.

Local `/demo/*` previews require `APP_ENV=local` and `FRONTEND_DEMO_ENABLED=true`; they use fictional data and are unavailable in production. Online payment processing and chat are outside the current scope.

## Checks

```sh
npm run format:check
npm run lint
npm run types:check
npm run build
composer format:check
composer test
npm run test:browser
```

Database tests require the documented isolated MySQL test configuration. See [Schema implementation](docs/SCHEMA_IMPLEMENTATION.md) before running migration verification; never use a production database for tests.

## Documentation

- [Platform guide — Arabic PDF](docs/exports/Entelaqa-Platform-Guide-AR.pdf)
- [Product specification](docs/PRODUCT_SPEC.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Database plan](docs/DATABASE_PLAN.md)
- [Routes and permissions](docs/ROUTES_AND_PERMISSIONS.md)
- [Deployment](docs/DEPLOYMENT.md)
- [Production checklist](docs/PRODUCTION_CHECKLIST.md)
- [Third-party notices](THIRD_PARTY_NOTICES.md)

## Project status and license

Actively developed. Review deployment requirements and validate the target environment before serving real users. This repository is proprietary; public source availability does not grant permission to reuse or redistribute it. Third-party components retain their respective licenses.

## cPanel trial package

For the opt-in MariaDB 11.4+ hosting experiment, follow [the Arabic cPanel upload guide](docs/CPANEL_UPLOAD_AR.html). Build an isolated production archive with `php scripts/build-cpanel-release.php /path/to/composer.phar` after `npm run build`. The archive includes production PHP dependencies and compiled assets, excludes local secrets/uploads/test tools, and starts with an empty runtime. It is not a claim of MariaDB host verification. MySQL remains the verified schema target; the MariaDB trial requires explicit `MARIADB_TRIAL_ENABLED=true` and preserves CHECK/foreign-key enforcement.
