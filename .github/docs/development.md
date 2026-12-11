# Development guide

This guide covers setting up Huddle for local development on your host machine, running tests, and common development tasks.

## Prerequisites

- PHP 8.2+ with required extensions (see [hosting guide](hosting-guide.md))
- Composer 2.x
- Node.js 22+
- SQLite (default) or MySQL/MariaDB
- A [Flux UI](https://fluxui.dev) license for Composer authentication

## Initial setup

```bash
cd huddle

# Authenticate with Flux (required before composer install)
composer config http-basic.composer.fluxui.dev <username> <license-key>

composer install
cp .env.example .env
php artisan key:generate
```

### Database

**SQLite** (default in `.env.example`):

```bash
touch database/database.sqlite
php artisan migrate
```

**MySQL / MariaDB** — update `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=huddle
DB_USERNAME=huddle
DB_PASSWORD=secret
```

Then run migrations:

```bash
php artisan migrate
```

### Frontend assets

```bash
npm install
npm run build
```

### Create an admin user

Either use the web installer or create a user via Tinker:

```bash
# Enable setup redirect
cp public/.htaccess.setup public/.htaccess

# Visit http://localhost:8000/setup.php
```

Or seed via factory in tests / Tinker after migrations have created roles.

## Running the dev server

The `composer run dev` script starts three processes concurrently:

```bash
composer run dev
```

| Process | Purpose |
|---------|---------|
| `php artisan serve` | PHP development server at [http://localhost:8000](http://localhost:8000) |
| `php artisan queue:listen` | Processes queued jobs (emails, etc.) |
| `npm run dev` | Vite dev server with hot module replacement |

### Using Docker for development

See the [Docker install guide](docker-install-guide.md). Use `DockerCompose.dev.yaml` for persistent data. You can run Vite on the host while the PHP app runs in Docker.

## Testing

Run the full CI suite (lint + tests):

```bash
composer test
```

Individual commands:

```bash
# Lint only (Laravel Pint)
composer run test:lint

# Fix lint issues
composer run lint

# PHPUnit only
php artisan test
```

Tests use an in-memory or SQLite test database configured in `phpunit.xml`. No manual database setup is needed for tests.

### Notable test areas

| Path | Covers |
|------|--------|
| `tests/Feature/Setup/` | Web installer and readiness checks |
| `tests/Feature/Admin/` | Admin panel, branding |
| `tests/Feature/Projects/` | Project access control |
| `tests/Feature/Auth/` | Authentication and 2FA |
| `tests/Feature/Membership/` | Register, import, claiming, renewal, and SumUp |
| `tests/Feature/Gdpr/` | Privacy policy, export, erasure, and membership GDPR |

## Code structure

```
huddle/app/
├── Livewire/          # Page components (Dashboard, Projects, Admin, etc.)
├── Models/            # Eloquent models
├── Services/          # Business logic (reports, digests, branding, exports)
├── Support/           # Installer, branding helpers, wiki utilities
├── Http/
│   ├── Controllers/   # File downloads, exports, wiki assets
│   └── Middleware/    # Admin, privacy acceptance
└── Policies/          # Authorization rules
```

### Roles and access

Users may hold **multiple roles**. Permissions are unioned; the **admin** role bypasses gates via `Gate::before`.

| Concept | Access |
|---------|--------|
| **admin** (role) | Full admin panel and all capabilities |
| **member** (role) | Default role; no elevated permissions |
| **Mentor** (seeded role) | `wiki.edit`, `forms.manage`, `accreditations.assign_via_exam` |
| Permission gates | `projects.edit_any`, `projects.delete_any`, `events.edit_any`, `events.delete_any`, `wiki.edit`, `forms.manage`, `accreditations.assign_via_exam`, `members.manage`, `members.import`, `members.payments`, `members.eligibility`, `members.link`, `members.export`, `gdpr.manage`, `gdpr.retention`, `reports.financial` |
| **Committee** (user flag) | Financial report columns, also granted by `reports.financial` |

See [Roles and permissions](features/roles-and-permissions.md). Assign roles in Admin → Roles / Users after migrate.

## Common tasks

### Run migrations

```bash
php artisan migrate
```

### Clear caches

```bash
php artisan config:clear
php artisan cache:clear
php artisan view:clear
```

### Storage symlink

```bash
php artisan storage:link
```

### Reset to installer state

```bash
rm .env
rm -f database/database.sqlite
cp public/.htaccess.setup public/.htaccess
```

Then visit `/setup.php`.

## Environment variables

Key settings in `.env`:

| Variable | Purpose |
|----------|---------|
| `APP_URL` | Base URL for generated links |
| `APP_DEBUG` | `true` in development, `false` in production |
| `MAIL_MAILER` | Use `log` locally to capture emails in `storage/logs/` |
| `GDPR_CONTROLLER_NAME` | Shown on privacy policy page |
| `GDPR_CONTACT_EMAIL` | Privacy contact address |
| `GDPR_POLICY_VERSION` | Policy version stored when a user accepts |
| `GDPR_REQUEST_DUE_DAYS` | Default privacy-request due period (not a statutory deadline) |
| `GDPR_EXPORT_RETENTION_DAYS` | Lifetime of a prepared access package |
| `MEMBERSHIP_NUMBER_PREFIX` | Prefix for generated membership numbers |
| `MEMBERSHIP_DEFAULT_CURRENCY` | Currency used when a new period does not set one |
| `MEMBERSHIP_MAIL_ENABLED` | Sends the membership claim verification email when the name, date of birth, and email match |
| `MEMBERSHIP_CLAIM_TTL_MINUTES` | Claim link and code lifetime |
| `MEMBERSHIP_CLAIM_LOOKUP_PER_MINUTE` | Claim lookup rate limit |
| `MEMBERSHIP_CLAIM_CODE_ATTEMPTS` | Claim code attempt limit |
| `MEMBERSHIP_IMPORT_MAX_KILOBYTES` | Maximum import upload size |
| `MEMBERSHIP_IMPORT_MAX_ROWS` | Maximum import rows |
| `MEMBERSHIP_IMPORT_RETENTION_HOURS` | How long an uploaded import file is kept |
| `SUMUP_ENABLED` | Turn on Hosted Checkout. Default `false` |
| `SUMUP_API_KEY` | SumUp API key. Leave empty until payments are wanted |
| `SUMUP_MERCHANT_CODE` | SumUp merchant code checked during fulfilment |
| `SUMUP_API_BASE` | SumUp API host. Default `https://api.sumup.com` for test and live keys |
| `SUMUP_RECONCILE_AFTER_MINUTES` | Age after which an unresolved checkout is re-fetched |
| `QUEUE_CONNECTION` | `database` (default) — requires a queue worker |

### Scheduler, queue, and membership upgrades

The scheduler sends the community digest, re-fetches unresolved SumUp checkouts every fifteen minutes (`membership:reconcile-payments`), and deletes expired import files daily (`membership:prune-imports`). Cron still only needs `php artisan schedule:run` every minute.

SumUp webhook fulfilment is queued. With `QUEUE_CONNECTION=database`, run a queue worker before enabling payments. Claim links are not emailed; an administrator copies the link from the member record.

On an existing database, back up first, run `php artisan members:backfill --dry-run`, then migrate. Leave mail and SumUp disabled until they are wanted. Restoring a backup does not undo erasure: run `php artisan gdpr:apply-erasure-markers` before treating restored rows as live. Details are in [Membership](features/membership.md) and [Privacy and GDPR](features/privacy-and-gdpr.md).

## CI

GitHub Actions workflows in `huddle/.github/workflows/`:

- **tests.yml** — PHPUnit on PHP 8.4 and 8.5, with asset build
- **lint.yml** — Laravel Pint

Both require `FLUX_USERNAME` and `FLUX_LICENSE_KEY` repository secrets.

## Related guides

- [Features guide](features/) — platform overview and feature walkthrough
- [Docker install guide](docker-install-guide.md) — containerized local setup
- [Hosting guide](hosting-guide.md) — production deployment on Apache/PHP
