# SakayCaluya

A web-based inter-island boat trip reservation and passenger management system for Caluya, Antique.
Built with PHP 8.4, Supabase (Postgres + Auth), PayMongo and Vercel.

The full feature plan is in [docs/sakaycaluya-plan.md](docs/sakaycaluya-plan.md).

## What is in this repo

```
api/index.php          the only PHP entry point (Vercel sends every page request here)
src/                   bootstrap, database, sessions, auth, PayMongo, helpers, routes
src/handlers/          public site, accounts, passenger app, admin panel
views/                 PHP templates: layouts/, pages/, auth/, me/ (passenger), admin/, partials/
public/                CSS, JS, photos and self-hosted Bootstrap, icons and font
db/migrations/         SQL to run in Supabase, in number order
tests/db/              booking-rule tests that run the real migrations in memory
docs/                  plan and photo list
WS10LANGRIO/           original photos (not uploaded)
```

### Pages

| Area | Pages |
|---|---|
| Public site | Home, Schedules, Fleet, About, Contact (5 sections each) |
| Accounts | Login, Register, Confirm email, Forgot password, Reset password, Staff sign-in |
| Passenger app (`/me`) | Dashboard, Book a Trip, Passenger details, My Bookings, Ticket (QR), Move trip, Notifications, Profile, Help |
| Admin and staff (`/admin`) | Dashboard, Bookings, Booking detail (with refund sending), Trips & Check-in, Trip (manifest, QR check-in, walk-in sale, delay, boat swap, cancel), Boats, Routes & Ports, Schedules, Reports (+ CSV), Passengers, Messages |

Booking rules (seat hold minutes, cutoffs, cancellation fee) live in the `app.settings` table. Change them in Supabase's Table Editor.

Staff see Dashboard, Bookings and Trips & Check-in. Admins see everything.

## 1. Set up Supabase

1. Create a project at supabase.com. This project uses **Northeast Asia (Tokyo)**, so `vercel.json` runs the PHP function in Vercel's Tokyo region (`hnd1`). If you pick another Supabase region, change `regions` to the matching Vercel region.
2. Open **SQL Editor** and run each file in `db/migrations/` in order: `001`, `002`, `003`, `004`.
   - If you ran an older copy of these files before, start with a fresh project: the boat list and schedules changed.
   - `003_cron.sql` needs the `pg_cron` extension (Database > Extensions).
3. **Authentication > URL Configuration**: set **Site URL** to your Vercel URL (for local dev, `http://localhost:8000`).
4. **Authentication > Emails > Templates**. PHP can't read Supabase's default `#access_token` links, so change two templates:
   - **Confirm signup**: paste the body of [docs/email-code.html](docs/email-code.html) and set the subject to `Your SakayCaluya code: {{ .Token }}`. New users get a 6-digit code and type it on the `/verify` page. Keep **Email OTP Length** at 6 (Authentication > Providers > Email).
   - **Reset password**: `<a href="{{ .SiteURL }}/auth/confirm?token_hash={{ .TokenHash }}&type=recovery">Reset my password</a>`
5. **Authentication > Emails > SMTP Settings**: add a real email sender. The built-in sender is for testing only. To send from a Gmail or Google Workspace address:
   - Host `smtp.gmail.com`, port `465`, username = the full email address, password = a Google **App password** (Google Account > Security > App passwords), sender email = the same address.
   - The password goes only in Supabase. Never put it in this repo or in Vercel.
6. Register on the site, then make yourself admin in the SQL Editor, and sign in at `/admin/login`:
   ```sql
   update app.profiles set role = 'admin'
   where id = (select id from auth.users where email = 'you@example.com');
   ```
   Admins can then give other accounts the `staff` role in Admin > Passengers.

All tables live in the private `app` schema. Supabase's public API can't see them.

## 2. PayMongo (online payment)

1. Create a PayMongo account and copy the **test** secret key into `PAYMONGO_SECRET_KEY`.
2. Add a webhook pointing to `https://YOUR-SITE/webhooks/paymongo` for the event `checkout_session.payment.paid`. Put its secret into `PAYMONGO_WEBHOOK_SECRET`.
3. Without these keys the site still works: passengers can hold seats, and the Pay button says to pay at the counter.

## 3. Run locally

Needs PHP 8.3+ with the `pdo_pgsql` and `curl` extensions.

```bash
cp .env.example .env        # then fill in your values
php -S localhost:8000 -t public api/index.php
```

## 4. Deploy to Vercel

1. Push this folder to GitHub and import it in Vercel. Framework preset: **Other**.
2. **Settings > Environment Variables**: add every name from `.env.example` except `APP_ENV`.
3. Deploy. `vercel.json` uses the community PHP runtime `vercel-php@0.8.0` (PHP 8.4) in Tokyo, caches CSS/JS/photos for a year, and keeps original photos, docs, SQL and tests out of the upload.

Live site: https://sakaycaluya.vercel.app
4. After the first deploy, check that pages load with CSS and photos. If not, check the Output Directory setting (`public`).

Vercel's free Hobby plan is for non-commercial use. A real operator taking payments needs Vercel Pro. Supabase's free plan pauses after a week of no use and has no daily backups.

## 5. Test the booking rules

```bash
cd tests/db
npm install
npm test
```

Runs migrations `001`, `002` and `004` in an in-memory Postgres and checks the seed (10 boats, 20 schedules), overbooking, seat holds, prices, payments, refunds, reschedules, check-in and boat rules. Two-people-at-once booking needs real parallel connections, so run that test against a staging database (plan section 13).

## Photos

See [docs/photos.md](docs/photos.md).
