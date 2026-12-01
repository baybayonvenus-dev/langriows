// Exercise real migrations and cash collection in PostgreSQL (PGlite), without email.
import { PGlite } from '@electric-sql/pglite';
import { btree_gist } from '@electric-sql/pglite/contrib/btree_gist';
import { readFileSync, readdirSync } from 'node:fs';
import assert from 'node:assert/strict';
const db = await PGlite.create({ extensions: { btree_gist } });
const dir = new URL('../../db/migrations/', import.meta.url);
const load = (f) => db.exec(readFileSync(new URL(f, dir), 'utf8'));
await db.exec(`create schema extensions; create schema auth;
  create table auth.users (id uuid primary key, email text, email_confirmed_at timestamptz, raw_user_meta_data jsonb);`);
for (const f of ['001_schema.sql', '002_functions.sql', '004_seed.sql']) await load(f);
const val = async (sql, params = []) => Object.values((await db.query(sql, params)).rows[0])[0];
const row = async (sql, params = []) => (await db.query(sql, params)).rows[0];
async function fails(sql, params, code) {
  await assert.rejects(db.query(sql, params), (e) => e.message.includes(code), code);
}
let n = 0;
const uuid = () => `10000000-0000-4000-8000-${String(++n).padStart(12, '0')}`;
const A = uuid(), S = uuid();
await db.query(`insert into auth.users values ($1,'reserve@example.invalid',now(),'{}'),($2,'collector@example.invalid',now(),'{}')`, [A,S]);
await db.query(`update app.profiles set role='staff' where id=$1`, [S]);
const route = await val('select min(id) from app.routes');
const boat = await val(`insert into app.boats(name,type,marina_reg_no,passenger_capacity) values ('Reservation test','motorbanca','RESERVATION-TEST',3) returning id`);
const trip = (h) => val(`insert into app.trips(route_id,boat_id,departure_at,arrival_at,capacity,fare_centavos)
  values($1,$2,now()+make_interval(hours=>$3),now()+make_interval(hours=>$3)+interval '1 hour',3,15000) returning id`, [route,boat,h]);
const pax = [{full_name:'Reservation Test',birthdate:'1990-01-01',sex:'M',fare_type:'regular'}];
const book = (t, channel='online', key=uuid()) => val('select app.book_seats($1,$2,$3,$4,$5,$6)', [channel==='online'?A:null,channel==='online'?A:S,t,JSON.stringify(pax),channel,key]);
const T = await trip(48), U = await trip(72), V = await trip(96);
const live = await book(T), expired = await book(U);
await db.query(`update app.bookings set hold_expires_at=now()-interval '1 minute' where id=$1`, [expired]);
await db.query('select app.expire_holds()');
for (const f of readdirSync(dir).filter(f => f.endsWith('.sql') && !/^00[1-4]_/.test(f)).sort()) await load(f);
let count=0;
async function test(name, fn) { await fn(); count++; console.log('ok -',name); }

await test('upgrade preserves live reservations without resurrecting expired bookings', async () => {
  assert.equal(await val('select status::text from app.bookings where id=$1',[live]),'confirmed');
  assert.equal(await val('select hold_expires_at from app.bookings where id=$1',[live]),null);
  assert.equal(await val('select status::text from app.bookings where id=$1',[expired]),'expired');
});
let id, ref;
await test('reserve immediately, idempotently, without payment or expiry', async () => {
  const key=uuid(); id=await book(T,'online',key); ref=await val('select reference from app.bookings where id=$1',[id]);
  assert.equal(await book(T,'online',key),id);
  assert.deepEqual(await row('select status::text,hold_expires_at from app.bookings where id=$1',[id]),{status:'confirmed',hold_expires_at:null});
  assert.equal(await val('select count(*)::int from app.payments where booking_id=$1',[id]),0);
  await db.query('select app.expire_holds()');
  assert.equal(await val('select seats_left from app.trip_availability where id=$1',[T]),1);
  const walkin=await book(T,'counter');
  assert.equal(await val('select count(*)::int from app.payments where booking_id=$1',[walkin]),0);
  await fails('select app.book_seats($1,$2,$3,$4,$5,$6)',[A,A,T,JSON.stringify(pax),'online',uuid()],'NOT_ENOUGH_SEATS');
});
await test('unpaid direct check-in, wrong trip, unauthorized collector and changed balance are rejected',async()=>{
  await fails('select app.check_in($1,$2,$3)',[ref,T,S],'CASH_NOT_RECEIVED');
  await fails('select app.collect_cash_and_check_in($1,$2,$3,$4)',[ref,U,S,15000],'WRONG_TRIP');
  await fails('select app.collect_cash_and_check_in($1,$2,$3,$4)',[ref,T,A,15000],'FORBIDDEN');
  await fails('select app.collect_cash_and_check_in($1,$2,$3,$4)',[ref,T,S,100],'FARE_CHANGED_RESCAN');
  assert.equal(await val('select count(*)::int from app.payments where booking_id=$1',[id]),0);
});
await test('cash receipt and boarding commit once; duplicate scans do not charge again',async()=>{
  assert.equal(await val('select app.collect_cash_and_check_in($1,$2,$3,$4)',[ref,T,S,15000]),1);
  assert.equal(await val('select app.booking_net_paid($1)',[id]),15000);
  assert.equal(await val('select boarding_status::text from app.booking_passengers where booking_id=$1',[id]),'boarded');
  await fails('select app.collect_cash_and_check_in($1,$2,$3,$4)',[ref,T,S,0],'ALREADY_CHECKED_IN');
  assert.equal(await val('select count(*)::int from app.payments where booking_id=$1',[id]),1);
  await fails('select app.cancel_booking($1,$2)',[id,A],'ALREADY_BOARDED');
});
await test('prepaid ticket is checked in without another cash charge',async()=>{
  const b=await book(U);const r=await val('select reference from app.bookings where id=$1',[b]);
  await db.query(`insert into app.payments(booking_id,provider,amount_centavos,status,paid_at) values($1,'cash',15000,'paid',now())`,[b]);
  assert.equal(await val('select app.collect_cash_and_check_in($1,$2,$3,$4)',[r,U,S,0]),1);
  assert.equal(await val('select count(*)::int from app.payments where booking_id=$1',[b]),1);
});
await test('cancelling unpaid reservation refunds nothing and releases seats',async()=>{
  const b=await book(V);
  assert.equal(await val('select app.cancel_booking($1,$2)',[b,A]),0);
  assert.equal(await val('select seats_left from app.trip_availability where id=$1',[V]),3);
  const r=await val('select reference from app.bookings where id=$1',[b]);
  await fails('select app.collect_cash_and_check_in($1,$2,$3,$4)',[r,V,S,15000],'NOT_CONFIRMED');
});
await test('departure records unpaid no-shows and prevents subsequent cash collection',async()=>{
  const b=await book(V);const r=await val('select reference from app.bookings where id=$1',[b]);
  assert.equal(await val('select app.mark_departed($1,$2)',[V,S]),1);
  assert.equal(await val('select boarding_status::text from app.booking_passengers where booking_id=$1',[b]),'no_show');
  await fails('select app.collect_cash_and_check_in($1,$2,$3,$4)',[r,V,S,15000],'TRIP_NOT_BOARDING');
  assert.equal(await val('select count(*)::int from app.payments where booking_id=$1',[b]),0);
});
await db.close();
console.log(`${count} reservation and cash tests passed.`);
