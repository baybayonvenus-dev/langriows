// Booking-rule tests. Runs the real migrations in an in-memory Postgres (PGlite).
//   cd tests/db && npm install && npm test
// pg_cron (003) and true parallel connections are not available here; the
// concurrency test runs against staging (see docs/sakaycaluya-plan.md section 13).
import { PGlite } from '@electric-sql/pglite';
import { btree_gist } from '@electric-sql/pglite/contrib/btree_gist';
import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';

const db = await PGlite.create({ extensions: { btree_gist } });
const sqlFile = (f) => readFileSync(new URL(`../../db/migrations/${f}`, import.meta.url), 'utf8');

// Stand-ins for what Supabase already has.
await db.exec(`
  create schema extensions;
  create schema auth;
  create table auth.users (id uuid primary key, email text, email_confirmed_at timestamptz, raw_user_meta_data jsonb);
`);
for (const f of ['001_schema.sql', '002_functions.sql', '004_seed.sql']) await db.exec(sqlFile(f));

const one = async (sql, params = []) => (await db.query(sql, params)).rows[0];
const val = async (sql, params = []) => Object.values(await one(sql, params))[0];
async function fails(sql, params, code) {
  try { await db.query(sql, params); } catch (e) {
    assert.ok(e.message.includes(code), `expected ${code}, got: ${e.message}`);
    return;
  }
  assert.fail(`expected ${code}, but it succeeded: ${sql}`);
}
let n = 0;
const uuid = () => `00000000-0000-4000-8000-${String(++n).padStart(12, '0')}`;
const pax = (o = {}) => ({ full_name: 'Juan Dela Cruz', birthdate: '1990-05-01', sex: 'M', fare_type: 'regular', ...o });
const book = (user, trip, list, channel = 'online', actor = user, key = uuid()) =>
  val('select app.book_seats($1, $2, $3, $4, $5, $6)', [user, actor, trip, JSON.stringify(list), channel, key]);
const test = async (name, fn) => { await fn(); console.log('ok -', name); };

// ---- fixtures
const A = uuid(), B = uuid(), S = uuid(), X = uuid();
await db.query(`insert into auth.users values
  ($1, 'a@test.ph', now(), '{"full_name":"Ana"}'), ($2, 'b@test.ph', null, '{}'),
  ($3, 's@test.ph', now(), '{}'), ($4, 'x@test.ph', now(), '{}')`, [A, B, S, X]);
await db.query(`update app.profiles set role = 'staff' where id = $1`, [S]);
await db.query(`update app.profiles set role = 'admin' where id = $1`, [X]);

const route = await val(`select r.id from app.routes r join app.ports o on o.id = r.origin_port_id
  join app.ports d on d.id = r.destination_port_id where o.name = 'Caluya' and d.name = 'San Jose'`);
const otherRoute = await val(`select r.id from app.routes r join app.ports o on o.id = r.origin_port_id
  join app.ports d on d.id = r.destination_port_id where o.name = 'Caluya' and d.name = 'Culasi'`);
const tb1 = await val(`insert into app.boats (name, type, marina_reg_no, passenger_capacity)
  values ('Test 1', 'motorbanca', 'T-1', 3) returning id`);
const tb2 = await val(`insert into app.boats (name, type, marina_reg_no, passenger_capacity)
  values ('Test 2', 'motorbanca', 'T-2', 10) returning id`);
const trip = (boat, r, hours, cap) => val(`insert into app.trips (route_id, boat_id, departure_at, arrival_at, capacity, fare_centavos)
  values ($1, $2, now() + make_interval(hours => $3), now() + make_interval(hours => $3) + interval '90 minutes', $4, 15000)
  returning id`, [r, boat, hours, cap]);
const T1 = await trip(tb1, route, 48, 3);
const T2 = await trip(tb1, route, 72, 3);
const T3 = await trip(tb2, route, 3, 10);
const T4 = await trip(tb2, otherRoute, 50, 10);
const seatsLeft = (t) => val('select seats_left from app.trip_availability where id = $1', [t]);

await test('seed made trips and every table has RLS', async () => {
  assert.ok(await val('select count(*)::int from app.trips where schedule_id is not null') > 0);
  assert.ok(await val('select count(*)::int from app.boats') >= 10, 'at least 10 boats');
  assert.equal(await val('select count(*)::int from app.schedules'), 20);
  // every schedule produced trips: no boat is double-booked by the sample timetable
  assert.equal(await val(`select count(*)::int from app.schedules s
    where not exists (select 1 from app.trips t where t.schedule_id = s.id)`), 0);
  assert.equal(await val(`select count(*)::int from pg_tables where schemaname = 'app' and not rowsecurity`), 0);
  assert.equal(await val('select app.generate_trips(30)'), 0, 'second run must add nothing');
});

let heldA;
await test('hold, idempotency, sold out, counter sale share one seat pool', async () => {
  const key = uuid();
  heldA = await book(A, T1, [pax(), pax({ full_name: 'Maria Dela Cruz', sex: 'F' })], 'online', A, key);
  assert.equal(await book(A, T1, [pax()], 'online', A, key), heldA, 'same key returns same booking');
  assert.equal(await val('select status::text from app.bookings where id = $1', [heldA]), 'held');
  assert.equal(await seatsLeft(T1), 1);
  await fails('select app.book_seats($1,$2,$3,$4,$5,$6)', [B, B, T1, JSON.stringify([pax()]), 'online', uuid()], 'EMAIL_NOT_VERIFIED');
  await fails('select app.book_seats($1,$2,$3,$4,$5,$6)', [null, A, T1, JSON.stringify([pax()]), 'counter', uuid()], 'FORBIDDEN');
  const walkIn = await book(null, T1, [pax()], 'counter', S);
  assert.equal(await val('select status::text from app.bookings where id = $1', [walkIn]), 'confirmed');
  assert.equal(await val(`select count(*)::int from app.payments where booking_id = $1 and provider = 'cash' and status = 'paid'`, [walkIn]), 1);
  assert.equal(await seatsLeft(T1), 0);
  await fails('select app.book_seats($1,$2,$3,$4,$5,$6)', [A, A, T1, JSON.stringify([pax()]), 'online', uuid()], 'NOT_ENOUGH_SEATS');
});

await test('expired hold frees seats at once, without any job', async () => {
  await db.query(`update app.bookings set hold_expires_at = now() - interval '1 second' where id = $1`, [heldA]);
  assert.equal(await seatsLeft(T1), 2);
});

await test('fare rules and prices are computed in the database', async () => {
  const bad = (list, code) => fails('select app.book_seats($1,$2,$3,$4,$5,$6)', [A, A, T3, JSON.stringify(list), 'online', uuid()], code);
  await bad([pax({ fare_type: 'student' })], 'ID_REQUIRED');
  await bad([pax({ fare_type: 'senior', id_number: 'OSCA-1' })], 'FARE_AGE_MISMATCH');
  await bad([pax({ fare_type: 'infant', birthdate: new Date().toISOString().slice(0, 10) })], 'NEEDS_PAYING_PASSENGER');
  await bad([pax({ birthdate: 'not-a-date' })], 'BAD_BIRTHDATE');
  await bad([pax({ fare_type: 'vip' })], 'BAD_FARE_TYPE');
  await bad(Array(11).fill(pax()), 'BAD_PAX_COUNT');
  const soon = await trip(tb2, route, 0, 10);  // departs now: inside the 60-minute online cutoff
  await fails('select app.book_seats($1,$2,$3,$4,$5,$6)', [A, A, soon, JSON.stringify([pax()]), 'online', uuid()], 'BOOKING_CLOSED');
  const id = await book(A, T4, [pax(), pax({ fare_type: 'student', id_number: 'S-1' }),
    pax({ fare_type: 'infant', birthdate: new Date().toISOString().slice(0, 10) })]);
  assert.equal(await val('select total_centavos from app.bookings where id = $1', [id]), 15000 + 12000 + 0);
  const id2 = await book(A, T4, [pax()]);
  await fails('select app.book_seats($1,$2,$3,$4,$5,$6)', [A, A, T2, JSON.stringify([pax()]), 'online', uuid()], 'TOO_MANY_HOLDS');
  await db.query(`update app.bookings set status = 'cancelled' where id in ($1, $2)`, [id, id2]);
});

let paidA;
await test('payment confirms once; duplicate and late payments refund', async () => {
  paidA = await book(A, T1, [pax(), pax()]);
  await db.query(`insert into app.payments (booking_id, provider, checkout_session_id, amount_centavos) values ($1, 'paymongo', 'cs_1', 30000)`, [paidA]);
  await fails(`select app.confirm_payment('cs_1', 'pay_x', 100)`, [], 'AMOUNT_MISMATCH');
  assert.equal(await val(`select app.confirm_payment('cs_1', 'pay_1', 30000)`), 'CONFIRMED');
  assert.equal(await val(`select app.confirm_payment('cs_1', 'pay_1', 30000)`), 'ALREADY_PROCESSED');
  assert.equal(await val(`select count(*)::int from app.notifications where booking_id = $1 and template = 'booking_confirmed'`, [paidA]), 1);

  await db.query(`insert into app.payments (booking_id, provider, checkout_session_id, amount_centavos) values ($1, 'paymongo', 'cs_dup', 30000)`, [paidA]);
  assert.equal(await val(`select app.confirm_payment('cs_dup', 'pay_dup', 30000)`), 'REFUND_DUPLICATE');

  // heldA expired earlier and T1 is now full: its late payment must be refunded
  await db.query(`insert into app.payments (booking_id, provider, checkout_session_id, amount_centavos) values ($1, 'paymongo', 'cs_late', 30000)`, [heldA]);
  assert.equal(await val(`select app.confirm_payment('cs_late', 'pay_late', 30000)`), 'REFUND_CANNOT_CONFIRM');
  assert.equal(await val('select status::text from app.bookings where id = $1', [heldA]), 'cancelled');
  assert.equal(await seatsLeft(T1), 0);
});

await test('late payment with free seats still confirms', async () => {
  const id = await book(A, T2, [pax()]);
  await db.query(`update app.bookings set hold_expires_at = now() - interval '1 minute' where id = $1`, [id]);
  await db.query('select app.expire_holds()');
  await db.query(`insert into app.payments (booking_id, provider, checkout_session_id, amount_centavos) values ($1, 'paymongo', 'cs_2', 15000)`, [id]);
  assert.equal(await val(`select app.confirm_payment('cs_2', 'pay_2', 15000)`), 'CONFIRMED');
});

await test('reschedule rules', async () => {
  const t5 = await trip(tb2, route, 96, 10);
  await fails('select app.reschedule_booking($1, $2, $3)', [paidA, T4, A], 'DIFFERENT_ROUTE');
  await fails('select app.reschedule_booking($1, $2, $3)', [paidA, t5, B], 'BOOKING_NOT_FOUND');
  await db.query('select app.reschedule_booking($1, $2, $3)', [paidA, t5, A]);
  assert.equal(await seatsLeft(T1), 2);
  await fails('select app.reschedule_booking($1, $2, $3)', [paidA, T1, A], 'RESCHEDULE_LIMIT');
});

await test('cancel: refund policy, owner only, once only', async () => {
  await fails('select app.cancel_booking($1, $2)', [paidA, B], 'BOOKING_NOT_FOUND');
  await fails('select app.cancel_booking($1, $2, null, true)', [paidA, A], 'FORBIDDEN');
  assert.equal(await val('select app.cancel_booking($1, $2)', [paidA, A]), 27000, '30000 minus 10%');
  await fails('select app.cancel_booking($1, $2)', [paidA, A], 'NOT_CANCELLABLE');
  // less than 24h before departure: no refund
  const late = await book(null, T3, [pax()], 'counter', S);
  await db.query(`update app.bookings set user_id = $1 where id = $2`, [A, late]);
  assert.equal(await val('select app.cancel_booking($1, $2)', [late, A]), 0);
});

await test('check-in, departure, no-shows', async () => {
  const id = await book(null, T3, [pax(), pax({ full_name: 'Pedro Cruz' })], 'counter', S);
  const ref = await val('select reference from app.bookings where id = $1', [id]);
  await fails('select app.check_in($1, $2, $3)', [ref, T1, S], 'WRONG_TRIP');
  await fails('select app.check_in($1, $2, $3)', [ref, T3, A], 'FORBIDDEN');
  const first = await val('select id from app.booking_passengers where booking_id = $1 order by id limit 1', [id]);
  assert.equal(await val('select app.check_in($1, $2, $3, $4)', [ref.toLowerCase(), T3, S, [first]]), 1);
  await fails('select app.check_in($1, $2, $3, $4)', [ref, T3, S, [first]], 'ALREADY_CHECKED_IN');
  await fails('select app.cancel_booking($1, $2)', [id, S], 'ALREADY_BOARDED');
  assert.equal(await val('select app.mark_departed($1, $2)', [T3, S]), 1, 'the other passenger is a no-show');
  await fails('select app.book_seats($1,$2,$3,$4,$5,$6)', [null, S, T3, JSON.stringify([pax()]), 'counter', uuid()], 'BOOKING_CLOSED');
});

await test('boat rules: capacity guard and no double-booked boat', async () => {
  const t6 = await trip(tb2, route, 120, 10);
  await book(null, t6, Array(5).fill(pax()), 'counter', S);
  await fails('select app.change_trip_boat($1, $2, $3)', [t6, tb1, X], 'CAPACITY_BELOW_BOOKED');
  await fails('update app.trips set capacity = 11 where id = $1', [t6], 'CAPACITY_OVER_BOAT_LIMIT');
  await fails(`insert into app.trips (route_id, boat_id, departure_at, arrival_at, capacity, fare_centavos)
    select route_id, boat_id, departure_at + interval '30 minutes', arrival_at + interval '30 minutes', 5, 15000
    from app.trips where id = $1`, [t6], 'conflicting key value violates exclusion constraint');
  await fails('update app.boats set passenger_capacity = 4 where id = $1', [tb2], 'BOAT_HAS_TRIPS_ABOVE_CAPACITY');
  await fails('select app.delay_trip($1, now(), $2)', [t6, X], 'ONLY_LATER');
  await db.query(`select app.delay_trip($1, (select departure_at + interval '2 hours' from app.trips where id = $1), $2)`, [t6, X]);
  assert.equal(await val(`select extract(epoch from arrival_at - departure_at)::int from app.trips where id = $1`, [t6]), 5400);
});

await test('operator cancels a trip: everyone refunded in full', async () => {
  const t7 = await trip(tb1, otherRoute, 200, 3);
  const id = await book(null, t7, [pax(), pax()], 'counter', S);
  await fails('select app.cancel_trip($1, $2, $3)', [t7, S, 'Weather'], 'FORBIDDEN');
  await fails('select app.cancel_trip($1, $2, $3)', [t7, X, ' '], 'REASON_REQUIRED');
  assert.equal(await val('select app.cancel_trip($1, $2, $3)', [t7, X, 'Signal No. 2']), 1);
  assert.equal(await val(`select cancel_type from app.bookings where id = $1`, [id]), 'operator');
  assert.equal(await val(`select sum(r.amount_centavos)::int from app.refunds r join app.payments p on p.id = r.payment_id where p.booking_id = $1`, [id]), 30000);
});

await test('audit log records the actor', async () => {
  assert.ok(await val(`select count(*)::int from app.audit_logs where table_name = 'trips' and actor_id = $1`, [X]) > 0);
});

console.log('\nAll database tests passed.');
