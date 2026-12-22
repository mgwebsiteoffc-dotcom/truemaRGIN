# TrueMargin — Quick Commerce Lifeline Dashboard (Laravel 12)

A working SaaS dashboard for D2C brands selling on quick commerce (Blinkit, Zepto,
Swiggy Instamart, Flipkart Minutes). It shows, in plain language, which products lose money,
which stores need attention, what stock is stuck or expiring, and whether payments came in full.
It also sends a weekly digest by Email / Slack / WhatsApp.

Built with **Laravel 12 + MySQL** so it runs on ordinary shared hosting (Hostinger). No Node.js,
no build step — the dashboard is a single static file served by `routes/web.php`.

---

## Quick start (local)

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite      # only if you want SQLite locally
# .env ships with DB_CONNECTION=mysql — change to sqlite for a quick local test
php artisan migrate:fresh --seed --force
php artisan serve
```

Open http://127.0.0.1:8000 for the public website. Brand registration is at `/register`;
existing brands sign in directly at `/dashboard`. The seeded demo brand login is:

```
demo@truemargin.in  /  demo123
```

The seeded super-admin login is `admin@truemargin.in` / `admin123` at `/site/admin`.
These are demo seed values, not production credentials. Run `php artisan db:seed` to create
them; `DatabaseSeeder` returns early when the demo user already exists. Replace the demo
passwords before going live.

## Database

Two ways, both documented in `HOSTINGER-LARAVEL-DEPLOY.md`:

- **`truemargin-mysql.sql`** — ready-made MySQL database (tables + demo brand data, with the
  migrations marked as run). Import it in phpMyAdmin. No terminal needed. New sites only: it
  replaces everything.
- **`php artisan migrate --seed --force`** — builds the same thing from
  `database/migrations/` + `database/seeders/DatabaseSeeder.php`.

`public/install.php` does the second one for you in the browser and then locks itself.

To update a site that already runs, use `php artisan migrate --force`, or import
**`truemargin-mysql-update.sql`** in phpMyAdmin. Both only add new tables and repeat-safe seeds.

## Public site and administration

- `/` is the detailed public website; browsing does not require signup or login.
- `/register` creates an empty, non-paid Starter trial workspace. It does not auto-login,
  connect channels, or clone demo data. Sign in directly afterwards at `/dashboard`.
- `/dashboard` remains the brand dashboard and payment gate.
- `/site/admin` is the top-level super-admin area for all brands, SaaS/API billing, public
  website content, QuickCommerceAPI settings, credit controls, and contact messages.
  Administrator access requires `users.is_admin = 1`. Super-admin brand review does not
  require a purchase; impersonated review is read-only, and paid provider actions are disabled.
- The public page’s editable headings and introductions are stored in `site_content` and can
  be changed from **Website content** in `/site/admin`.

## Deploy on Hostinger

Read **`HOSTINGER-LARAVEL-DEPLOY.md`** — it covers PHP version, MySQL, document root,
`.env`, migrations, permissions, and the no-SSH fallback (`public/install.php`).

## What is inside

| Area | Where |
|---|---|
| Dashboard UI (single file) | `public/spa/index.html` |
| API routes | `routes/api.php` |
| Public site, registration, dashboard and admin routing | `routes/web.php` |
| Plans, margin math, digest text | `app/Support/TrueMargin.php` |
| Login (Bearer token) | `app/Http/Middleware/TokenAuth.php`, `app/Http/Controllers/AuthController.php` |
| Dashboard data | `app/Http/Controllers/DashboardController.php` |
| CSV import | `app/Http/Controllers/ImportController.php` |
| Billing (Razorpay, demo mode) | `app/Http/Controllers/BillingController.php` |
| Weekly digest | `app/Http/Controllers/DigestController.php` |
| Competitor prices | `app/Http/Controllers/CompetitorController.php`, `app/Support/Competitors/` |
| Superadmin panel + log in as a brand | `app/Http/Controllers/SuperadminController.php`, `app/Http/Middleware/AdminAuth.php` |
| `users.is_admin` flag | `database/migrations/2025_12_18_000000_add_is_admin_to_users_table.php` |
| Database tables | `database/migrations/` |
| Demo brand data | `database/seeders/DatabaseSeeder.php` |

## Plans

| Plan | Price / month | Platforms | Uploads | Price checks / month | Slack | WhatsApp |
|---|---|---|---|---|---|---|
| Starter | Rs 4,999 | 2 | 20 | 500 | No | No |
| Pro | Rs 12,999 | 4 | 200 | 2,000 | Yes | No |
| Scale | Rs 29,999 | 4 | 1000 | 8,000 | Yes | Yes |

Billing runs in **demo mode** until `RAZORPAY_KEY_ID` / `RAZORPAY_KEY_SECRET` are filled in.
Competitor prices are **samples** until `QUICKCOMMERCE_API_KEY` is filled in (deploy guide, step 8).

## Scheduled jobs

```bash
php artisan digest:send --force   # send the weekly summary to everyone now
php artisan digest:send           # normal run, respects each brand's chosen day
php artisan competitors:check     # check competitor prices that are due
php artisan schedule:list         # shows both scheduled tasks
```

`routes/console.php` schedules `digest:send` at 8:00 AM app time and `competitors:check` every
hour. Both need the standard Laravel cron (`* * * * * php artisan schedule:run`). See the deploy
guide.

## Notes

- Money is stored in **paise** everywhere (Rs 100 = 10000).
- Unknown `/api/*` paths return a JSON 404, never the dashboard HTML.
- `public/index.php` recreates any missing `storage/` / `bootstrap/cache` folders, so a zip
  extract that drops empty directories cannot break the site.
- Delete `public/install.php` after first use.
