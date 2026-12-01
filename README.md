# SakayCaluya

A web-based inter-island boat trip reservation and passenger management system for Caluya, Antique.
Built with PHP 8.4, Supabase (Postgres + Auth) and Vercel.

The full feature plan is in [docs/sakaycaluya-plan.md](docs/sakaycaluya-plan.md).

## What is in this repo

```
api/index.php          the only PHP entry point (Vercel sends every page request here)
src/                   bootstrap, database, sessions, auth, PayMongo, helpers, routes
src/handlers/          public site, accounts, passenger app, admin panel
views/                 PHP templates: layouts/, pages/, auth/, me/ (passenger), admin/, partials/
public/                CSS, JS, photos and self-hosted Bootstrap, icons and font
vendor/                PHPMailer (Composer; committed, so Vercel needs no build step)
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

Booking rules (cutoffs, cancellation fee) live in the `app.settings` table. Change them in Supabase's Table Editor.

Staff see Dashboard, Bookings and Trips & Check-in. Admins see everything.

## 1. Set up Supabase

1. Create a project at supabase.com. This project uses **Northeast Asia (Tokyo)**, so `vercel.json` runs the PHP function in Vercel's Tokyo region (`hnd1`). If you pick another Supabase region, change `regions` to the matching Vercel region.
2. Open **SQL Editor** and run each file in `db/migrations/` in order: `001`, `002`, `003`, `004`, then the timestamped reservation migration. Existing databases only need unapplied migrations.
   - If you ran an older copy of these files before, start with a fresh project: the boat list and schedules changed.
   - `003_cron.sql` needs the `pg_cron` extension (Database > Extensions).
3. **Authentication > URL Configuration**: set **Site URL** to your Vercel URL (for local dev, `http://localhost:8000`).
4. **Emails.** The site sends its own sign-up codes and password reset links with PHPMailer through Gmail, so Supabase's email templates and its hourly email limit are not used. Add three environment variables (in `.env` and in Vercel > Settings > Environment Variables):
   - `SUPABASE_SERVICE_ROLE_KEY`: Supabase > Project Settings > API keys, the service_role / secret key. Server only.
   - `SMTP_USER`: the Gmail or Google Workspace address that sends the emails.
   - `SMTP_PASS`: a Google **app password** for that address (Google Account > Security > 2-Step Verification on, then App passwords).
   - Never commit these values. After adding them in Vercel, redeploy.
   - The verification page accepts Supabase's 6-10 digit codes. Enter the complete code from the email; the page does not submit early or cut off longer codes.
5. Register on the site, then make yourself admin in the SQL Editor, and sign in at `/admin/login`:
   ```sql
   update app.profiles set role = 'admin'
   where id = (select id from auth.users where email = 'you@example.com');
   ```
   Admins can then give other accounts the `staff` role in Admin > Passengers.

All tables live in the private `app` schema. Supabase's public API can't see them.

## 2. Reservations and cash collection

Booking online or at the counter creates an active reservation and QR ticket immediately. There is no online checkout or payment countdown. The fare remains unpaid until a staff collector scans the ticket, reviews the passenger details, confirms cash received, and checks everyone in. Cash receipt and check-in commit together; repeated submissions do not collect again.

Reservations occupy seats until cancellation or departure. Existing live holds are converted by the timestamped migration; expired bookings are not restored. Historical payments and refunds remain available to staff, and the legacy PayMongo webhook is retained only for settlement of previously opened checkouts. New checkout routes are removed.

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

Reservation regression checks (no email sent):

```sh
node tests/db/reservations.mjs
php tests/booking/reservation-view.php
php tests/booking/collector.php
```
