# SakayCaluya: Feature and Build Plan

**A Web-Based Inter-Island Boat Trip Reservation and Passenger Management System**

Stack: PHP 8.4 · Supabase (Postgres, Auth, Storage) · Vercel
Plan date: 2026-12-01

---

## 1. What we are building

SakayCaluya lets passengers book seats on boat trips between Caluya and nearby ports. The mockup shows Caluya to San Jose, Caluya to Culasi, and Caluya to Boracay via Culasi. They can pay online and get a ticket with a QR code. Port staff use the same system to sell walk-in tickets, check passengers in, and print the passenger manifest. Admins manage boats, routes, trips, bookings, refunds and reports.

The most important goal: **the booking system must never lose or double-sell a seat.** This plan protects seats in three ways:

1. Every booking rule is enforced in the **database**, not only on the web page. No bug in a page can break a rule.
2. Every booking change happens inside **one database transaction with a lock**. Two people can't buy the same last seat.
3. Before go-live, **tests** prove each rule holds (section 13).

No software is bug-free. This design makes the costly bugs (overbooking, lost payments, wrong prices) close to impossible, and catches the rest in testing.

---

## 2. Key technical decisions

| Decision | Choice | Why |
|---|---|---|
| PHP on Vercel | Community runtime `vercel-php@0.8.0` (PHP 8.4) | Vercel has no built-in PHP. Confirm `pdo_pgsql` is in this version's extension list in phase 1. |
| Framework | None. Plain PHP with one front controller and a small router | Fewer moving parts on serverless. Nothing to learn beyond PHP. |
| Database access | PDO to Supabase Postgres through the **transaction pooler** (port 6543), with `PDO::ATTR_EMULATE_PREPARES => true` | Serverless opens a new connection per request. The pooler handles that. Emulated prepares avoid pooler problems with server-side prepared statements. |
| Booking logic | Postgres functions (`book_seats`, `confirm_payment`, `cancel_booking`, and so on) | Locks and rules run in one transaction, next to the data. |
| Login | Supabase Auth, called from PHP through its REST API | Gives email verification, password reset and rate limits without custom code. |
| Sessions | PHP sessions stored in a Postgres table (custom `SessionHandlerInterface`) | Vercel functions have no lasting disk, so file sessions break. `$_SESSION` keeps working as normal. |
| Online payment | PayMongo Checkout (GCash, Maya, cards, QR Ph) + webhook | Most-used PH payment gateway. Test mode is free. Live mode needs a registered business. |
| Timed jobs | Supabase `pg_cron` (+ `pg_net` to call PHP endpoints) | Vercel Hobby cron runs only once per day. `pg_cron` can run every minute. |
| Files (boat photos) | Supabase Storage | No lasting disk on Vercel. |
| Email | Resend (HTTP API), also set as Supabase Auth's custom SMTP | Supabase's built-in email is rate-limited and for testing only. |
| SMS (phase 7) | Semaphore (PH SMS gateway) | Many passengers have weak data signal. SMS reaches them. |
| UI | Bootstrap 5 + Bootstrap Icons (CDN) | Matches the mockup (blue cards, sidebar). Fast to build. Works on phones. |
| Region | Supabase: Southeast Asia (Singapore). Vercel function region: `sin1` | Both close to the Philippines and to each other. |
| Money | Integer **centavos** (`₱150.00` = `15000`) | No floating-point rounding errors. PayMongo uses centavos too. |
| Time | Store `timestamptz`. Show everything in `Asia/Manila` | Wrong time zones are a common booking bug. |

---

## 3. Users and roles

| Role | Who | Can do |
|---|---|---|
| Guest | Anyone | View home, schedules, seats left, advisories, about, contact |
| Passenger | Registered, email verified | Book, pay, view tickets, cancel, reschedule, manage profile |
| Staff | Port ticketing and boarding crew | Sell walk-in tickets (cash), scan QR to check in, print manifest, mark departed |
| Admin | Operator and office | Everything: boats, routes, trips, fares, bookings, refunds, users, reports, settings |

The first admin account is set by hand with one SQL update. Admins create staff accounts.

---

## 4. Features

**[MVP]** = must be in the first working version (phases 1 to 5). Others come after.

### 4.1 Public (no login)

- **[MVP]** Home page with hero, "Reserve Your Boat Trip" button, feature icons (as in the mockup)
- **[MVP]** Trip search: from, to, date, number of passengers
- **[MVP]** Schedule list: route, departure, arrival, fare, **seats left** (refreshes every 30 seconds), boat photo
- **[MVP]** Sold out, booking closed and cancelled trips shown clearly, not hidden
- Advisory banner (example: "All trips suspended: Signal No. 2"), set by admin
- **[MVP]** About, Contact, Terms, **Privacy Notice** (needed under the Data Privacy Act, RA 10173)
- About Caluya page (tourism info, static)

### 4.2 Account

- **[MVP]** Register (name, email, mobile, password, privacy consent checkbox)
- **[MVP]** Email verification before the first booking
- **[MVP]** Login, logout, forgot password, reset password
- **[MVP]** Profile: edit name, mobile, address, emergency contact
- Saved companions (family members) to fill in passenger details faster
- Request account deletion (admin anonymizes the data and keeps booking totals for reports)

### 4.3 Passenger booking (the core)

- **[MVP]** Pick a trip, then enter details for each passenger:
  full name, birthdate, sex, nationality, address, mobile, emergency contact, fare type, ID number (for discounts)
- **[MVP]** Fare types: Regular, Student, Senior Citizen, PWD, Child, Infant
  - By law, students (RA 11314), seniors (RA 9994) and PWDs (RA 10754) get 20% off domestic sea travel
  - One discount per passenger. Staff check the ID at boarding.
  - Child and infant fares are the operator's choice. Infants still count as a seat and are listed on the manifest (safety).
- **[MVP]** Review page: fare breakdown per passenger, total, cancellation policy, consent checkbox
- **[MVP]** **Seat hold**: seats are held for **15 minutes** while the passenger pays, with a visible countdown
- **[MVP]** Pay through PayMongo (GCash, Maya, card)
- **[MVP]** Payment status page: "Confirming your payment…" until the webhook confirms the payment, then shows the ticket
- **[MVP]** E-ticket: booking reference (example `SC-7K3PQ9`), QR code, trip, passengers, fare types, amount paid. The page is printable, and a large reference code covers the case where the QR can't be scanned.
- **[MVP]** Email confirmation with ticket link
- **[MVP]** Dashboard (as in the mockup): total, confirmed, awaiting payment and cancelled counts, plus next trip
- **[MVP]** My Reservations: Upcoming, Past and Cancelled tabs. Each reservation opens a detail page.
- **[MVP]** Cancel a booking (refund follows the policy, section 5.5)
- Reschedule to another trip on the same route (section 5.6)
- Trip reminder email the day before departure

### 4.4 Port staff

- **[MVP]** Today's trips list, with seats taken and seats left
- **[MVP]** Counter sale (walk-in, cash): same passenger form, confirmed right away, printable ticket. **It uses the same seat pool as online booking**, so counter and online sales can't oversell each other.
- **[MVP]** QR check-in using the phone camera. Shows passenger names and fare types so staff can check discount IDs. Blocks double check-in.
- **[MVP]** Manual check-in by reference code or name (fallback)
- **[MVP]** Passenger manifest per trip: printable and CSV, with boarded and no-show marks (for the Coast Guard pre-departure check)
- **[MVP]** Mark trip **Boarding**, then **Departed**. Departed locks the manifest and marks remaining passengers as no-shows.
- Record a cash refund given at the counter

### 4.5 Admin

- **[MVP]** Dashboard (as in the mockup): today's trips, passengers today, reservations, confirmed, revenue today, recent reservations, quick actions
- **[MVP]** Ports: name, island, active or not
- **[MVP]** Routes: origin, destination, optional "via" port, duration, base fare
- **[MVP]** Boats: name, type (motorbanca, fastcraft, RORO), MARINA registration number, **approved passenger capacity**, status (active or maintenance), photo
- **[MVP]** Schedules: recurring templates (route, boat, departure time, days of week, valid from and to). Trips are created automatically 30 days ahead.
- **[MVP]** Trips: list and calendar, create one-off trips, edit, change boat, change time, cancel
  - Boat change or capacity cut is **blocked** if the new capacity is below the seats already sold
  - The same boat can't be on two trips that overlap in time (database constraint)
- **[MVP]** Fare types and discount percentages
- **[MVP]** Reservations: search by reference, name or trip. Filter by status and date. View details, cancel, refund.
- **[MVP]** Passengers and users: list, view booking history, deactivate. Create staff accounts.
- Payments and refunds: list, PayMongo refund status, manual refund records
- **Trip disruption tools** (section 5.7): delay with notification, cancel trip with mass notification, list of passengers waiting for a refund or rebooking
- Advisories: create or end site-wide notices
- Reports (section 11)
- Settings: hold minutes, online booking cutoff, cancellation cutoff and fee, maximum passengers per booking
- Audit log: who changed what and when (bookings, trips, payments, settings)

---

## 5. Booking rules (the "no lapses" part)

### 5.1 Booking states

```
                 pays in time              trip departs
  [held] ───────────────────────▶ [confirmed] ─────────────▶ each passenger: boarded / no_show
    │  \                               │
    │   \ 15 min pass, no payment      │ passenger or admin cancels,
    │    ▼                             │ or operator cancels the trip
    │  [expired]                       ▼
    │                             [cancelled] ──▶ refund row (pending ▶ done)
    └── passenger cancels before paying ──▶ [cancelled] (no refund needed)
```

- `held`: shown to passengers as **"Awaiting payment"** (the "Pending" in the mockup)
- Counter sales skip `held` and go straight to `confirmed` with a cash payment row

### 5.2 How a seat is counted

Seats taken on a trip = passengers in bookings that are `confirmed` **or** `held` with a hold that has not expired yet.

An expired hold stops counting **the moment it expires**, even if the cleanup job has not run. Seat counts stay correct even when background jobs are late.

### 5.3 How overbooking is prevented

All booking goes through one Postgres function. It locks the trip row, so two bookings for the same trip run one after the other, never at the same time.

```sql
-- Simplified. The full version lives in db/migrations/002_functions.sql
create or replace function book_seats(
  p_user_id         uuid,    -- null for counter walk-ins
  p_actor_id        uuid,    -- passenger or staff doing the booking
  p_trip_id         bigint,
  p_passengers      jsonb,   -- [{"full_name":..., "birthdate":..., "fare_type":...}, ...]
  p_channel         text,    -- 'online' or 'counter'
  p_idempotency_key uuid     -- one per booking form
) returns bigint
language plpgsql as $$
declare
  v_trip  trips%rowtype;
  v_pax   int := jsonb_array_length(p_passengers);
  v_taken int;
  v_id    bigint;
begin
  -- 1. Lock the trip. Other bookings for this trip wait here.
  select * into v_trip from trips where id = p_trip_id for update;
  if not found then raise exception 'TRIP_NOT_FOUND'; end if;

  -- 2. Same form sent twice (double click, refresh)? Return the first booking.
  select id into v_id from bookings where idempotency_key = p_idempotency_key;
  if found then return v_id; end if;

  -- 3. Rules, checked here so no page can skip them.
  if v_pax < 1 or v_pax > setting_int('max_pax_per_booking') then
    raise exception 'BAD_PAX_COUNT';
  end if;
  if p_channel = 'online' then
    if v_trip.status <> 'scheduled'
       or now() > v_trip.departure_at - make_interval(mins => setting_int('online_cutoff_minutes')) then
      raise exception 'BOOKING_CLOSED';
    end if;
    if (select count(*) from bookings
        where user_id = p_user_id and status = 'held' and hold_expires_at > now())
       >= setting_int('max_active_holds') then
      raise exception 'TOO_MANY_HOLDS';
    end if;
  elsif v_trip.status not in ('scheduled', 'boarding') then
    raise exception 'BOOKING_CLOSED';
  end if;

  -- 4. Count seats. Expired holds do not count.
  select coalesce(sum(pax_count), 0) into v_taken
  from bookings
  where trip_id = p_trip_id
    and (status = 'confirmed' or (status = 'held' and hold_expires_at > now()));
  if v_taken + v_pax > v_trip.capacity then
    raise exception 'NOT_ENOUGH_SEATS';
  end if;

  -- 5. Insert the booking and its passengers. Prices are computed here from
  --    trips.fare_centavos and fare_types.discount_percent. Never trust a price from the browser.
  -- ...
  return v_id;
end $$;
```

PHP calls `select book_seats(...)`. It turns each error code into a friendly message, for example `NOT_ENOUGH_SEATS` becomes "Sorry, only 2 seats are left on this trip."

### 5.4 Payment rules

1. A held booking creates a PayMongo Checkout Session. The amount comes **from the database**.
2. **Only the webhook (or a server-side status check with PayMongo) confirms a booking.** The success redirect page never does, because anyone can open that URL.
3. The webhook checks the `Paymongo-Signature` header, then calls `confirm_payment()`. That function locks the booking and the trip.
4. `confirm_payment()` is **idempotent**. The same webhook received twice changes nothing the second time (unique `provider_ref` on payments).
5. **Payment arrives after the hold expired:** if seats are still free, the booking is confirmed anyway. If the trip filled up, the booking is cancelled, a full refund is created automatically, and the passenger is notified.
6. **Paid twice** (two checkout tabs): the second payment is refunded automatically.
7. Closed browser after paying: the webhook still confirms. The ticket shows up in My Reservations and arrives by email.
8. Payment status page polls every 3 seconds for up to 2 minutes, then shows a "Check payment again" button. That button asks PayMongo directly.

### 5.5 Cancellation and refunds (defaults: replace with the operator's real policy)

| Who cancels | When | Refund |
|---|---|---|
| Passenger | Booking still unpaid | Nothing paid, seats freed right away |
| Passenger | 24 hours or more before departure | Amount paid minus 10% fee |
| Passenger | Less than 24 hours before departure | No refund (can still free the seats) |
| Operator (weather, breakdown) | Any time | 100%, or free move to another trip (passenger chooses) |
| Payment after hold expired, trip full | Automatic | 100% |

- Online payments are refunded through the PayMongo Refund API. Cash refunds are recorded by staff.
- v1 cancels the whole booking only. To drop one passenger from a group, cancel and book again.

### 5.6 Reschedule

- Same route only. Allowed until the cancellation cutoff (24 hours before departure).
- The new trip must be open and have enough seats. The function locks **both trips in id order**, which prevents deadlocks.
- The fare stays as paid. One free reschedule per booking (operator can change this).

### 5.7 Operator disruptions

- **Delay**: admin sets a new departure time. Every passenger is notified by email (and SMS later). If the delay is over 2 hours, passengers may cancel for a full refund.
- **Cancel trip**: one action marks the trip cancelled, cancels all its bookings, creates refund rows, and notifies everyone. Each passenger can pick a full refund or a free move to another trip. Admin sees a list of passengers who have not chosen yet.
- **Boat swap**: allowed only if the new boat's capacity can hold everyone already booked. Otherwise admin must move passengers first.
- **Advisory banner** goes up on the home page and the schedule page.

### 5.8 Other rules

- Online booking closes **60 minutes** before departure. Counter sales continue until the trip departs.
- Maximum **10 passengers** per booking. Maximum **2 unpaid holds** per user at a time, so no one can block a whole trip.
- Email must be verified before booking.
- Trip capacity is copied from the boat's approved capacity and can never go above it.
- Fares are copied into each booking when it is made, so a later fare change does not change old bookings.

---

## 6. What can go wrong, and what the system does

| Situation | What happens |
|---|---|
| Two people book the last seat at the same second | Trip row lock: one wins, the other gets "Not enough seats" |
| Double click on "Reserve" or page refresh | Idempotency key returns the same booking. No duplicate. |
| Back button and resubmit after payment | Same idempotency key. Already-confirmed bookings are not touched. |
| Hold expires while the passenger is on GCash | Section 5.4, rule 5 |
| Webhook comes twice or late | Idempotent confirm. Late payment rule. |
| Webhook never comes | "Check payment again" asks PayMongo. Admin can also run the same check. |
| Someone opens the success URL without paying | Nothing happens. Only the verified webhook or API check confirms. |
| Browser sends a fake lower price | Ignored. The price is computed in the database. |
| Passenger tries to view someone else's booking | Every passenger query filters by `user_id`. Returns "not found". |
| Staff sells a seat at the counter while someone books online | Same function, same lock, same seat pool |
| Booking a trip that already left | Function rejects it (time check is in the database, not only the page) |
| Admin assigns a boat to two overlapping trips | Database exclusion constraint rejects it |
| Admin swaps to a smaller boat | Rejected if capacity is less than seats sold |
| Admin deletes a boat or route that has trips | Not allowed (foreign keys `on delete restrict`). Mark it inactive instead. |
| Same QR scanned twice | Second scan shows "Already checked in at 07:42 by Staff Ana" |
| Discount ID invalid at boarding | Staff collects the fare difference in cash and changes the fare type (logged) |
| Cleanup job is late | Seat counts are still right (section 5.2) |
| Time zone confusion | Stored as `timestamptz`, shown in Asia/Manila, schedules converted with `AT TIME ZONE 'Asia/Manila'` |
| No signal at the port | Staff print the manifest before boarding as a paper backup. Passengers are told to screenshot their ticket. |

---

## 7. Database tables

All money is in integer centavos. All times are `timestamptz`. All tables and functions live in a private **`app` schema** that Supabase's REST API does not expose. **Row Level Security is also enabled on every table with no public policies**, because PHP is the only client. If the Supabase anon key ever leaks, it can read nothing. The SQL is in `db/migrations/`.

| Table | Main columns |
|---|---|
| `profiles` | `id` (= auth user id), `full_name`, `mobile`, `address`, `emergency_name`, `emergency_mobile`, `role` (passenger/staff/admin), `is_active`. Created by a trigger when a Supabase Auth user signs up. |
| `php_sessions` | `id`, `data`, `expires_at` |
| `ports` | `id`, `name`, `island`, `is_active` |
| `routes` | `id`, `origin_port_id`, `destination_port_id`, `via_port_id` (nullable), `duration_minutes`, `base_fare_centavos`, `is_active` |
| `boats` | `id`, `name`, `type`, `marina_reg_no` (unique), `passenger_capacity` (> 0), `status`, `photo_path` |
| `schedules` | `id`, `route_id`, `boat_id`, `departure_time`, `days_of_week` (int[]), `valid_from`, `valid_to`, `is_active` |
| `trips` | `id`, `route_id`, `boat_id`, `schedule_id`, `departure_at`, `arrival_at`, `capacity`, `fare_centavos`, `status` (scheduled/boarding/departed/arrived/cancelled), `cancel_reason` |
| `fare_types` | `code`, `label`, `discount_percent`, `requires_id` |
| `bookings` | `id`, `reference` (unique), `user_id` (nullable for walk-ins), `trip_id`, `channel`, `status`, `pax_count`, `total_centavos`, `hold_expires_at`, `idempotency_key` (unique), `created_by`, `cancelled_at`, `cancelled_by`, `cancel_reason`, `reschedule_count` |
| `booking_passengers` | `id`, `booking_id`, `full_name`, `birthdate`, `sex`, `nationality`, `address`, `mobile`, `emergency_name`, `emergency_mobile`, `fare_type`, `fare_centavos`, `id_number`, `boarding_status`, `checked_in_at`, `checked_in_by` |
| `payments` | `id`, `booking_id`, `provider` (paymongo/cash), `provider_ref` (unique), `amount_centavos`, `status`, `raw` (jsonb), `paid_at` |
| `refunds` | `id`, `payment_id`, `amount_centavos`, `reason`, `status`, `provider_ref`, `processed_by` |
| `notifications` | `id`, `user_id`, `booking_id`, `channel` (email/sms), `template`, `to_address`, `status`, `attempts`, `sent_at` (outbox, sent by a job) |
| `advisories` | `id`, `title`, `body`, `level`, `starts_at`, `ends_at` |
| `audit_logs` | `id`, `actor_id`, `action`, `table_name`, `row_id`, `before` (jsonb), `after` (jsonb), `created_at`. Filled by triggers. |
| `settings` | `key`, `value`: `hold_minutes`=15, `online_cutoff_minutes`=60, `cancel_cutoff_hours`=24, `cancel_fee_percent`=10, `max_pax_per_booking`=10, `max_active_holds`=2 |

Key constraints:

- `trips`: `check (arrival_at > departure_at)`, `check (capacity > 0)`
- `trips`: `exclude using gist (boat_id with =, tstzrange(departure_at, arrival_at) with &&) where (status <> 'cancelled')` (needs the `btree_gist` extension). Blocks one boat on two overlapping trips.
- `bookings`: `check (pax_count between 1 and 10)`, index on `(trip_id, status)`
- `payments.provider_ref` unique (blocks double processing)
- All foreign keys `on delete restrict`
- Booking reference: 6 random characters from `23456789ABCDEFGHJKMNPQRSTUVWXYZ` (no 0/O/1/I/L), unique, retry on collision

---

## 8. Database functions

All of these run in one transaction, lock the rows they change, and raise clear error codes.

| Function | Does |
|---|---|
| `book_seats(...)` | Section 5.3 |
| `confirm_payment(booking_id, provider_ref, amount)` | Section 5.4 |
| `cancel_booking(booking_id, actor_id, reason)` | Applies the refund policy, frees seats, creates the refund row and notification |
| `reschedule_booking(booking_id, new_trip_id, actor_id)` | Section 5.6 |
| `cancel_trip(trip_id, actor_id, reason)` | Section 5.7 |
| `delay_trip(trip_id, new_departure_at, actor_id)` | Moves the times, keeps duration, notifies passengers |
| `change_trip_boat(trip_id, boat_id, actor_id)` | Checks that capacity still holds everyone booked |
| `check_in(booking_ref, passenger_id, staff_id, trip_id)` | Booking confirmed, right trip, not already checked in |
| `mark_departed(trip_id, staff_id)` | Locks the manifest, marks remaining passengers no-show |
| `generate_trips(days_ahead)` | Creates trips from schedules, skips trips that already exist |
| `expire_holds()` | Sets old `held` bookings to `expired` (tidy-up only) |

The audit trigger records the actor from `set_config('app.actor_id', ..., true)`, which PHP runs at the start of each transaction.

---

## 9. Background jobs (Supabase `pg_cron`)

| Job | Every | Runs |
|---|---|---|
| Expire holds | 1 minute | `expire_holds()` |
| Send notifications | 1 minute | `pg_net` calls `POST /cron/notifications` (secret header). PHP sends up to 20 queued emails and SMS, retrying failures up to 5 times. |
| Generate trips | Daily 00:10 Manila | `generate_trips(30)` |
| Trip reminders | Daily 18:00 Manila | Queues reminder emails for tomorrow's trips |
| Fallback departure | Hourly | Marks trips `departed` 6 hours after departure time if staff forgot |
| Session cleanup | Daily | Deletes expired `php_sessions` rows |

---

## 10. App structure on Vercel

```
langrio/
├─ api/
│  └─ index.php            # the only PHP entry point (front controller)
├─ src/
│  ├─ bootstrap.php        # env config, PDO, session handler, helpers (e(), csrf, redirect)
│  ├─ routes.php           # URL → handler map, role check per URL group
│  ├─ PgSessionHandler.php
│  ├─ SupabaseAuth.php     # signup, login, verify, reset via Supabase Auth REST
│  ├─ PayMongo.php         # create checkout, verify webhook signature, refund
│  ├─ Notifier.php         # Resend email, Semaphore SMS
│  └─ handlers/            # public/, account/, passenger/, staff/, admin/, webhooks/, cron/
├─ views/                  # PHP templates: layout + one file per page
├─ public/                 # css, js, images (served by Vercel CDN, never through PHP)
├─ db/migrations/          # 001_schema.sql, 002_functions.sql, 003_cron.sql, 004_seed.sql
├─ tests/
├─ composer.json
└─ vercel.json
```

`vercel.json` (check against the runtime README in phase 1):

```json
{
  "functions": { "api/index.php": { "runtime": "vercel-php@0.8.0" } },
  "regions": ["sin1"],
  "routes": [
    { "handle": "filesystem" },
    { "src": "/(.*)", "dest": "/api/index.php" }
  ]
}
```

How a request flows: browser, then Vercel, then `api/index.php`, then router (role check), then handler (CSRF check on POST, input validation), then PDO call to the database function, then HTML view.

Environment variables (Vercel dashboard only, never in git): `DATABASE_URL`, `SUPABASE_URL`, `SUPABASE_ANON_KEY`, `SUPABASE_SERVICE_ROLE_KEY`, `PAYMONGO_SECRET_KEY`, `PAYMONGO_WEBHOOK_SECRET`, `RESEND_API_KEY`, `SEMAPHORE_API_KEY`, `CRON_SECRET`, `APP_URL`.

Login flow: PHP sends email and password to Supabase Auth. On success, PHP regenerates the session ID and stores the user id and role in `$_SESSION`. Email verification and reset links point to `/auth/confirm?token_hash=...&type=...`, and PHP verifies the token with Supabase.

---

## 11. Reports (admin)

- Daily, weekly and monthly sales (online vs counter)
- Sales by route and by trip
- Occupancy rate per trip and per route (seats sold ÷ capacity)
- Passengers per day
- Cancellations and refunds (count and amount)
- Discount summary: number of student, senior and PWD passengers and total discount given (the operator needs this for its tax records)
- No-show rate
- Every report has date filters and CSV export

---

## 12. Security and privacy checklist

- [ ] Prepared statements for every query (no string-built SQL)
- [ ] `htmlspecialchars` on every output (`e()` helper)
- [ ] CSRF token on every POST form
- [ ] Session cookie `Secure; HttpOnly; SameSite=Lax`. New session ID on login. Session row deleted on logout.
- [ ] Role check in the router for `/admin/*`, `/staff/*`, `/me/*`, plus ownership check on every booking query
- [ ] Webhook signature check. Cron endpoints require `CRON_SECRET`.
- [ ] RLS on for all tables. Service keys only in Vercel env vars.
- [ ] Security headers: `Content-Security-Policy`, `X-Frame-Options: DENY`, `Referrer-Policy`, `X-Content-Type-Options`
- [ ] Upload check: images only, 2 MB max (Vercel request limit is 4.5 MB)
- [ ] Supabase Auth rate limits on. Hold limits stop seat-blocking.
- [ ] Privacy notice + consent at registration and booking (passengers enter other people's data)
- [ ] Audit log for all admin and staff changes
- [ ] Error pages show no stack traces. Errors go to Vercel logs.

---

## 13. Testing plan

**Automated (PHPUnit, against a separate Supabase test project):**

- `book_seats`: sold out, cutoff, hold limit, wrong passenger count, price computed right per fare type, idempotency
- `confirm_payment`: normal, duplicate webhook, late payment with seats, late payment without seats, double payment
- `cancel_booking`: each row of the refund table in section 5.5
- `reschedule_booking`, `cancel_trip`, `change_trip_boat`, `check_in`
- Webhook handler rejects a bad signature

**Concurrency test (the one that proves no overbooking):**
A PHP script uses `curl_multi` to send 50 booking requests at the same moment to a 10-seat trip on staging. Pass = exactly 10 seats sold, 40 get "Not enough seats", and the database sum equals 10. Run it 5 times.

**Go-live checklist (all must pass):**

- [ ] Concurrency test passes 5 times in a row
- [ ] Full booking with PayMongo test GCash, from search to ticket to check-in to departed
- [ ] Hold expires, then payment still confirms (seats free)
- [ ] Hold expires, trip fills, then payment is auto-refunded
- [ ] Cancel trip: all passengers notified, refunds created
- [ ] Counter sale and online booking on the same trip never exceed capacity
- [ ] Passenger A can't open passenger B's ticket URL
- [ ] Staff can't open admin pages. Passengers can't open staff pages.
- [ ] Every page works on a phone at 360px width
- [ ] Manifest prints correctly
- [ ] Backup and restore tested once

---

## 14. Build phases

Build in this order. Each phase ends with something working on the live Vercel URL.

| Phase | Build | Done when |
|---|---|---|
| 1. Foundation | Vercel + `vercel-php` hello world, Supabase project, PDO through pooler, migrations, Postgres session handler, layout matching the mockup, register, verify email, login, reset, roles | You can register, verify, log in and log out on the live URL. Admin route blocks non-admins. |
| 2. Master data | Ports, routes, boats (with photo upload), fare types, schedules, trip generation, trip list and edit | Admin sets up real routes and boats. Trips appear for the next 30 days. |
| 3. Booking core | Public search and schedule list with seats left, booking form, `book_seats`, holds and countdown, My Reservations, dashboard, cancel unpaid booking | Concurrency test passes. Unpaid holds expire and free their seats. |
| 4. Payments | PayMongo checkout, webhook, `confirm_payment`, status page, email ticket, refunds, cancel with policy | Every payment row in the go-live checklist passes in test mode. |
| 5. Port operations | E-ticket with QR, staff counter sale, QR and manual check-in, manifest print and CSV, boarding and departed | Full trip run-through works from booking to departed. **MVP complete.** |
| 6. Disruptions | Delay, cancel trip, boat swap rules, passenger refund-or-move choice, advisories | Cancelling a full trip notifies and refunds everyone correctly. |
| 7. Notifications | Outbox processor, reminder emails, SMS through Semaphore | Delayed or cancelled trips reach passengers by SMS. |
| 8. Admin extras | Reports + CSV, audit log viewer, settings page, reschedule, saved companions | Reports match the database totals. |
| 9. Hardening | Security headers, full checklist, privacy pages, backups, load check, real data entry | Go-live checklist 100%. |

---

## 15. Not in version 1

These are left out on purpose, to keep the first version solid. Each can be added later.

- Seat map (choosing a specific seat). The mockup uses a seat count, which matches how local boats board.
- Cargo and vehicle booking (RORO)
- Several boat operators in one system (marketplace)
- Native mobile app (the website works on phones)
- Offline check-in that syncs later
- Google or Facebook login
- Guest booking without an account
- Cancelling one passenger out of a group booking
- Loyalty points, promo codes, dynamic pricing
- Languages other than English

---

## 16. Costs and real-world limits to know

- **Vercel Hobby (free) is for non-commercial use only.** A real operator taking payments needs Vercel Pro.
- **Supabase Free pauses a project after a week with no activity and has no automatic daily backups.** Real use needs Supabase Pro, or at least weekly manual `pg_dump` backups.
- **PayMongo live mode needs a registered business** (DTI or SEC papers). Test mode works for development and demos.
- SMS costs money per message (Semaphore).
- `vercel-php` is a community runtime, not official Vercel. Pin the version and test before upgrading.

---

## 17. Open questions (answers change what gets built)

1. **Who will use it for real?** A boat operator going live, or a school project demo? This decides PayMongo live vs test, paid hosting, and SMS.
2. **How will passengers pay?** Options: PayMongo online only, "pay at terminal" (risk: no-shows block seats), or manual GCash with an uploaded receipt that admin checks.
3. **One operator or several boat owners?** Several owners need an operator field on boats and trips, plus separate reports.
4. **Real policy numbers:** refund percentage, cutoff hours, child and infant fares, terminal or environmental fees.
5. **Does the Caluya port have reliable signal?** If not, check-in needs the paper manifest fallback, or an offline mode later.
