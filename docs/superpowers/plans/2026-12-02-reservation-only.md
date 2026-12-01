# Reservation-only booking implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Reserve seats immediately, issue a QR ticket, and collect cash only after a collector scans the reservation and explicitly confirms receipt before check-in.

**Architecture:** Keep confirmed bookings as active seat reservations and payments as separate cash records. Replace the booking function in an additive migration; retain legacy payment history and webhook settlement for checkouts already opened. A session-bound scan review precedes an atomic cash collection and check-in function.

**Tech Stack:** PHP, PostgreSQL/Supabase, Vercel, existing Bootstrap UI, PGlite database tests.

## Global constraints

- User approved: Scan → confirm cash received → check in.
- No online checkout, payment method selection, or payment expiry timer for reservations.
- Reservations occupy seats until cancellation or departure; normal booking cutoff remains.
- Preserve existing local UI edits and historical paid/refund records.
- Do not send a test email.
- Visual thesis: retain the calm blue booking UI, with a clear reserved state and QR as the main action.
- Content plan: reservation status, trip details, QR ticket, concise cash instructions; collector scan, fare review, confirmation.
- Interaction thesis: retain existing button feedback and confirmation transitions; scan reveals a review panel without recording money.

### Task 1: Reservation and cash rules

**Files:** new additive SQL migration in `db/migrations/`, `tests/db/reservations.mjs`.

- [ ] Write real PostgreSQL tests for active hold conversion, no payment expiry, capacity, no payment on reservation, role checks, atomic collection/check-in, duplicate prevention, and cancellation/departure.
- [ ] Run `node tests/db/reservations.mjs` and observe the old held status failing.
- [ ] Replace `app.book_seats` to create confirmed reservations with no payment or hold expiry for both channels. Convert only live future holds; never restore expired seats.
- [ ] Add `app.collect_cash_and_check_in(reference, trip, staff, expected_due)`; lock trip then booking, validate current fare balance, record cash then call guarded check-in within one statement.
- [ ] Run the old database suite and new reservation suite.

### Task 2: Passenger and collector flows

**Files:** `src/handlers/passenger.php`, `src/handlers/admin.php`, `src/routes.php`, `src/helpers.php`, booking and collector templates, public copy, `public/js/app.js`, `tests/booking/`.

- [ ] Write failing tests for reservation status/QR and scan-review confirmation boundaries.
- [ ] Replace payment actions with QR reservation actions; remove checkout endpoints and timers. Keep historical refunds visible where applicable.
- [ ] Add a server-side scan review tied to collector, trip, reference, fare due, and random token. Confirmation requires that review and explicit cash receipt; reject changed balances and repeat submissions.
- [ ] Change walk-in sales to reservations followed by the same scan workflow.
- [ ] Update help, marketing, booking progress, and README to reserve online and pay the collector after scanning.
- [ ] Bump asset version and verify PHP/JS syntax, rendered templates, and regression suites.

### Task 3: Release

- [ ] Review the final diff and obtain a focused code review.
- [ ] Apply the additive migration to Supabase and verify reservation rules using rolled-back SQL fixtures.
- [ ] Push the verified change to main and deploy to Vercel under the user's existing release instruction.
- [ ] Check the production deployment and reservation copy; report the live URL and any limitation.
