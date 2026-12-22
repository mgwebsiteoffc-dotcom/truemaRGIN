# TrueMargin — Deploy on Hostinger Shared Hosting (Laravel 12 + MySQL)

This guide is for the **Laravel** version of the TrueMargin dashboard. It runs on Hostinger
shared hosting (Premium / Business / any plan with PHP 8.3+ and MySQL). No VPS, no root, no
Node.js needed.

---

## 0. What you need from Hostinger

| Item | Where to get it | Notes |
|---|---|---|
| PHP 8.3 (or 8.4) | hPanel → Websites → your site → **Advanced → PHP Configuration** | Set version to 8.3 or 8.4. Do not use 8.1/8.2. |
| MySQL database | hPanel → **Databases → MySQL Databases** | Create DB + user. Note the **Database name**, **Username**, **Password**. |
| Database host | Same page | Usually `localhost`, sometimes `sqlXXX.hostinger.lan` — copy exactly what hPanel shows. |
| Document root | hPanel → Websites → your site → **Advanced → PHP Configuration** (or File Manager) | Must point at the `public/` folder of the app (see step 3). |
| FTP / File Manager | hPanel → **Files → File Manager** or any FTP client | To upload files. |

Required PHP extensions (Hostinger has all of them on by default):
`pdo_mysql`, `mbstring`, `openssl`, `bcmath`, `fileinfo`, `curl`, `dom`, `xml`, `tokenizer`.

---

## 1. Upload the app (outside `public_html`)

> The zip does **not** contain `.env` (it holds your passwords) or a database. You create both
> in the steps below. Everything else — including the `vendor/` folder — is included, so
> **you do not need Composer on the server**.

Keep the Laravel app **outside** the web root so `.env` and `storage` are not downloadable.

```
/home/u123456789/                 (your home; may differ)
├── truemargin/                   <-- the whole Laravel app goes here
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── public/                   <-- document root points HERE
│   │   ├── index.php
│   │   ├── .htaccess
│   │   └── spa/index.html        <-- the dashboard
│   ├── routes/
│   ├── storage/
│   └── .env
└── public_html/                  <-- Hostinger's web root
```

Two options:

**Option A (recommended): app outside `public_html`, doc root = `truemargin/public`**
1. In File Manager go one level **above** `public_html` (i.e. your home folder).
2. Upload `truemargin.zip` there and extract. You should get `truemargin/`.
3. In hPanel → Websites → your site → **Advanced → PHP Configuration**, set
   **Document root** to `public_html`'s sibling: `truemargin/public`
   (Hostinger calls this "Change document root" / you may need to type the relative path).
4. If Hostinger does not allow pointing outside `public_html`, use Option B.

**Option B: everything inside `public_html`**
1. Upload `truemargin.zip` into `public_html` and extract.
2. Move the **contents** of `truemargin/public/` into `public_html/` (so `index.php` and
   `spa/` sit directly in `public_html`).
3. Delete the now-empty `public/` folder, or leave it — nothing inside it is reachable.
4. Make sure `.env`, `storage/`, `app/` are **not** in `public_html` (Option A is safer).

---

## 2. Set the database (MySQL)

Create `.env` first (it is not in the zip):

```bash
cp .env.example .env
```

Then edit `.env` (in the app root, outside the web root) with the values from hPanel:

```ini
APP_NAME=TrueMargin
APP_ENV=production
APP_DEBUG=false
APP_URL=https://yourdomain.com

DB_CONNECTION=mysql
DB_HOST=localhost                 # or the host hPanel shows
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password

SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync

RAZORPAY_KEY_ID=                  # leave empty = billing runs in demo mode
RAZORPAY_KEY_SECRET=

MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=you@yourdomain.com
MAIL_PASSWORD=your_mail_password
MAIL_ENCRYPTION=ssl
MAIL_FROM_ADDRESS=you@yourdomain.com
MAIL_FROM_NAME="${APP_NAME}"
```

> `.env` must stay outside the web root. `public/.htaccess` already blocks dotfiles, but
> keeping `.env` above `public_html` is the real protection.

---

## 3. Generate the app key and build the tables

Hostinger gives you a terminal on Premium/Business plans (hPanel → **Advanced → SSH**, or
**Advanced → Terminal**). SSH port is `65002`, host is your site's IP or `ssh.hostinger.com`.

```bash
cd ~/truemargin                 # or wherever you uploaded it
php artisan key:generate
php artisan migrate:fresh --seed --force
```

`vendor/` is already in the zip, so `composer install` is optional (run it only if you want
to refresh packages).

### Option A — import the ready-made MySQL file (no SSH, no terminal, nothing to run)

The package includes **`truemargin-mysql.sql`**. It has every table plus the demo brand data,
and it marks the migrations as already done.

1. hPanel → **Databases → phpMyAdmin** → click your database name.
2. **Import** tab → **Choose file** → select `truemargin-mysql.sql` → **Go**.
3. Done. Open `https://yourdomain.com` and log in with `demo@truemargin.in` / `demo123`.

No `.env` editing of the DB is still needed — put the database name, user and password in
`.env` (step 2). The file only creates the tables; it does not know your credentials.

### Option B — let the app build the database (needs no SSH either)

If your plan has **no SSH / no terminal** — do it from the browser:

1. Make sure `.env` exists and has the right MySQL details (step 2).
2. Open **`https://yourdomain.com/install.php`**. It runs the migrations + demo data, shows a
   success message, and then refuses to run again.
3. **Delete `public/install.php`** from File Manager afterwards.

`public/index.php` also recreates any missing `storage/` or `bootstrap/cache` folders
automatically, so a zip extract that drops empty folders cannot break the site.

### Permissions

```bash
chmod -R 755 storage bootstrap/cache
chmod 644 .env
```

Hostinger shared hosting runs PHP as your own user, so no `chown` is normally needed.

---

## 4. Make sure the API works (important)

The dashboard talks to `/api/...` with an `Authorization: Bearer ...` header. `public/.htaccess`
already forwards that header to PHP. If your host still returns `401 Please login first` on
every screen, add this to the **top** of `public/.htaccess`:

```apache
SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1
```

Test from your browser: log in at `https://yourdomain.com`, then check the browser console —
there should be **no 401s**.

---

## 5. Logins

**Brand owner (demo)**

```
Email:    demo@truemargin.in
Password: demo123
```

New signups automatically get a copy of the demo data (GlowPure Naturals) so the dashboard
is not empty.

**Superadmin**

```
Email:    admin@truemargin.in
Password: admin123
```

On the login screen click **"Admin login"** (under "Manage all brands?"). The admin panel
shows every brand with its plan, stores, sales, money kept and open alerts, and lets you:

- **Login as brand** — opens that brand's dashboard exactly as they see it, with an orange
  bar on top and a **Back to Admin Panel** button. Nothing is changed unless you change it.
- **Change plan** — Starter / Pro / Scale from the dropdown.
- **Suspend / Activate** — a suspended brand sees a "your account is suspended" screen and
  cannot use the dashboard. Their data is not deleted.
- **Search and filter** by name, owner, email or plan, and open full details per brand.

Only accounts with `is_admin = 1` can reach the admin panel; a normal brand login is refused.
Change the admin password in the `users` table (`password_hash` = SHA-256 of the new
password) after you first log in.

---

## 6. Billing (real payments)

Fill these two in `.env`:

```ini
RAZORPAY_KEY_ID=rzp_live_xxxxxxxxxxxxxx
RAZORPAY_KEY_SECRET=xxxxxxxxxxxxxxxxxxxxxx
```

Create them at **dashboard.razorpay.com → Settings → API Keys** (use *Live* keys only after
testing with *Test* keys). Once set:

- `Billing` page → choose a plan → the **Razorpay payment popup opens** (UPI, cards, net banking).
- After payment the plan activates **automatically** — no manual step.
- The app checks Razorpay's cryptographic signature before activating, and only accepts the
  order that belongs to that brand, so a payment cannot be reused to upgrade someone else.

Leave both keys empty and the app stays in **demo mode**: plan changes work end to end, no
real money moves. The plan page tells you which mode you are in.

## 7. Weekly digest (automatic)

The dashboard can send the summary to Email, Slack and WhatsApp. WhatsApp is gated to the
**Scale** plan, Slack to **Pro** and above.

**Send it manually** — open the **Weekly Summary** page, set the destination, click **Send**.

**Send it automatically** — the app has a built-in task (`php artisan digest:send`) that runs at
**8:00 AM India time** and only sends to brands that switched it on. It needs one cron line.

In hPanel → **Advanced → Cron Jobs**, add:

```bash
* * * * * cd /home/u123456789/truemargin && php /home/u123456789/truemargin/artisan schedule:run >> /dev/null 2>&1
```

(If `php` is not found, use the full path shown in hPanel → PHP Configuration.)

Check it works by running the command once by hand:

```bash
cd ~/truemargin
php artisan digest:send --force      # sends to everyone now, ignoring the chosen day
php artisan digest:send              # normal run, respects each brand's chosen day
php artisan schedule:list            # shows the scheduled task and next run time
```

Every send is recorded — open the **Weekly Summary** page to see the log.

**Email needs SMTP.** Until `MAIL_HOST` / `MAIL_USERNAME` / `MAIL_PASSWORD` contain real
values, the app logs the email instead of sending it and labels it `demo`.

---

## 8. Troubleshooting (plain language)

| Symptom | Fix |
|---|---|
| White page / 500 | `php artisan optimize:clear`. If still broken, set `APP_DEBUG=true` in `.env`, reload once, read the message, then set it back to `false`. |
| "Please login first" on every screen | The host dropped the Authorization header. Add the `SetEnvIf` line from step 4. |
| Style looks broken, page unstyled | You are loading `public_html/index.html` instead of the app. Make the document root `public/` (step 1). |
| Login works, numbers empty | Tables are empty. Run `php artisan migrate:fresh --seed --force`. |
| DB connection failed | Wrong `DB_HOST` / user / password. Copy them exactly from hPanel → Databases → MySQL. |
| Upload fails (CSV) | `public/.htaccess` already sets 10 MB. Raise `upload_max_fileshize` if your invoices are bigger. |
| Changes not showing | `php artisan optimize:clear` (config/route cache). |
| Payment popup does not open | Razorpay keys missing or wrong, or `APP_DEBUG=false` hiding the error. Check `.env`, then `php artisan config:clear`. |
| Payment done but plan not upgraded | Open **Billing** and look for the error, or run `php artisan optimize:clear`. The plan only upgrades when Razorpay's signature checks out. |
| Digest says "demo" | SMTP not configured, or `MAIL_USERNAME` still says `yourdomain.com`. Put real SMTP details in `.env`. |
| Digest never arrives | Cron not set up. Add the cron line in step 7, then run `php artisan digest:send --force` to confirm. |
| Forgot admin password | There is no admin. Each brand owner logs in with their own email. Reset by editing the `users` table row's `password_hash` to the SHA-256 of the new password. |

---

## 9. Going live checklist

- [ ] PHP 8.3+ selected
- [ ] MySQL database created, credentials in `.env`
- [ ] Document root = `truemargin/public`
- [ ] `composer install --no-dev --optimize-autoloader` run
- [ ] `php artisan key:generate` run
- [ ] `php artisan migrate:fresh --seed --force` run (tables + demo data)
- [ ] `storage` and `bootstrap/cache` writable (755)
- [ ] `APP_DEBUG=false`
- [ ] `https://yourdomain.com` shows the login screen, demo login works
- [ ] No 401s in the browser console
- [ ] Razorpay keys set and a real test payment upgrades the plan
- [ ] SMTP set and a manual digest send shows `sent` (not `demo`)
- [ ] Cron added for `schedule:run`
- [ ] `install.php` deleted if you used it

---

## File map

| Path | What it is |
|---|---|
| `public/spa/index.html` | The whole dashboard (single file, no build step) |
| `routes/api.php` | All 33 API endpoints |
| `routes/web.php` | Serves the dashboard, 404s unknown `/api/*` |
| `app/Support/TrueMargin.php` | Plans, margin math, digest text |
| `app/Http/Middleware/TokenAuth.php` | Bearer-token login |
| `app/Http/Controllers/` | Auth, Dashboard, Import, Billing, Digest |
| `database/seeders/DatabaseSeeder.php` | Demo brand data |
| `database/migrations/` | The schema (used by `php artisan migrate`) |
| `truemargin-mysql.sql` | Ready-made MySQL database: all tables + demo data |
| `app/Console/Commands/SendScheduledDigest.php` | Automatic weekly summary |
| `routes/console.php` | The 8:00 AM schedule entry |
| `.env` | Your settings (never public) |
