-- SakayCaluya: 001 schema
-- Run in the Supabase SQL editor, files in number order.
--
-- Everything lives in the private "app" schema. Supabase's REST API only
-- exposes "public", so the anon key can never read a table or call a function
-- here. PHP connects as the postgres role through the pooler and uses app.*.
-- RLS is still enabled on every table (deny-all) as a second lock.

create extension if not exists btree_gist with schema extensions;

create schema if not exists app;
revoke all on schema app from public;
do $$
begin
  if exists (select 1 from pg_roles where rolname = 'anon') then
    execute 'revoke all on schema app from anon, authenticated';
  end if;
end $$;
alter default privileges in schema app revoke execute on functions from public;

-- ---------------------------------------------------------------- types

create type app.user_role       as enum ('passenger', 'staff', 'admin');
create type app.boat_status     as enum ('active', 'maintenance', 'retired');
create type app.trip_status     as enum ('scheduled', 'boarding', 'departed', 'arrived', 'cancelled');
create type app.booking_status  as enum ('held', 'confirmed', 'cancelled', 'expired');
create type app.booking_channel as enum ('online', 'counter');
create type app.boarding_status as enum ('not_boarded', 'boarded', 'no_show');
create type app.payment_status  as enum ('pending', 'paid', 'failed');
create type app.refund_status   as enum ('pending', 'processing', 'done', 'failed');

-- ---------------------------------------------------------------- people

-- One row per Supabase Auth user, created by the trigger in 002.
create table app.profiles (
  id               uuid primary key references auth.users (id) on delete cascade,
  full_name        text not null default '',
  mobile           text,
  address          text,
  emergency_name   text,
  emergency_mobile text,
  role             app.user_role not null default 'passenger',
  is_active        boolean not null default true,
  created_at       timestamptz not null default now()
);

-- PHP sessions (Vercel functions have no lasting disk).
create table app.php_sessions (
  id         text primary key,
  data       text not null default '',
  expires_at timestamptz not null
);
create index php_sessions_expires_idx on app.php_sessions (expires_at);

-- Login throttle. Supabase Auth sees only Vercel's IP, so we limit per real IP and email.
create table app.auth_attempts (
  id         bigint generated always as identity primary key,
  ip         text not null,
  email      text not null,
  succeeded  boolean not null,
  created_at timestamptz not null default now()
);
create index auth_attempts_email_idx on app.auth_attempts (email, created_at);
create index auth_attempts_ip_idx on app.auth_attempts (ip, created_at);

-- ---------------------------------------------------------------- master data

create table app.ports (
  id        bigint generated always as identity primary key,
  name      text not null unique,
  island    text not null,
  is_active boolean not null default true
);

create table app.routes (
  id                  bigint generated always as identity primary key,
  origin_port_id      bigint not null references app.ports (id) on delete restrict,
  destination_port_id bigint not null references app.ports (id) on delete restrict,
  via_port_id         bigint references app.ports (id) on delete restrict,
  duration_minutes    int not null check (duration_minutes between 10 and 1440),
  base_fare_centavos  int not null check (base_fare_centavos >= 0),
  is_active           boolean not null default true,
  check (origin_port_id <> destination_port_id),
  unique nulls not distinct (origin_port_id, destination_port_id, via_port_id)
);

create table app.boats (
  id                 bigint generated always as identity primary key,
  name               text not null,
  type               text not null check (type in ('motorbanca', 'fastcraft', 'roro')),
  marina_reg_no      text not null unique,
  passenger_capacity int not null check (passenger_capacity > 0),  -- MARINA-approved limit
  status             app.boat_status not null default 'active',
  photo_path         text,  -- file name in public/img, e.g. boat-mv-caluya-express.webp
  amenities          text[] not null default '{}'
    check (amenities <@ array['aircon', 'restroom', 'luggage', 'life_vests', 'tv', 'snacks', 'open_deck', 'charging']::text[])
);

create table app.schedules (
  id             bigint generated always as identity primary key,
  route_id       bigint not null references app.routes (id) on delete restrict,
  boat_id        bigint not null references app.boats (id) on delete restrict,
  departure_time time not null,
  days_of_week   smallint[] not null,  -- 0 = Sunday ... 6 = Saturday
  valid_from     date not null default current_date,
  valid_to       date,
  is_active      boolean not null default true,
  check (cardinality(days_of_week) > 0 and days_of_week <@ array[0, 1, 2, 3, 4, 5, 6]::smallint[]),
  check (valid_to is null or valid_to >= valid_from),
  unique (route_id, boat_id, departure_time)
);

create table app.trips (
  id            bigint generated always as identity primary key,
  route_id      bigint not null references app.routes (id) on delete restrict,
  boat_id       bigint not null references app.boats (id) on delete restrict,
  schedule_id   bigint references app.schedules (id) on delete restrict,
  departure_at  timestamptz not null,
  arrival_at    timestamptz not null,
  capacity      int not null check (capacity > 0),          -- copied from the boat, guarded by trigger
  fare_centavos int not null check (fare_centavos >= 0),    -- copied from the route
  status        app.trip_status not null default 'scheduled',
  cancel_reason text,
  created_at    timestamptz not null default now(),
  check (arrival_at > departure_at),
  -- one boat can't be on two trips at the same time
  exclude using gist (boat_id with =, tstzrange(departure_at, arrival_at) with &&)
    where (status <> 'cancelled')
);
create unique index trips_schedule_departure_uq on app.trips (schedule_id, departure_at) where schedule_id is not null;
create index trips_departure_idx on app.trips (departure_at);
create index trips_route_departure_idx on app.trips (route_id, departure_at);

create table app.fare_types (
  code             text primary key,
  label            text not null,
  discount_percent numeric(5, 2) not null check (discount_percent between 0 and 100),
  requires_id      boolean not null default false,
  min_age          int,
  max_age          int,
  sort_order       int not null default 0,
  is_active        boolean not null default true
);

create table app.settings (
  key         text primary key,
  value       text not null,
  description text
);

-- ---------------------------------------------------------------- bookings

create table app.bookings (
  id               bigint generated always as identity primary key,
  reference        text not null unique,
  user_id          uuid references app.profiles (id) on delete restrict,  -- null for counter walk-ins
  trip_id          bigint not null references app.trips (id) on delete restrict,
  channel          app.booking_channel not null,
  status           app.booking_status not null,
  pax_count        int not null check (pax_count >= 1),
  total_centavos   int not null check (total_centavos >= 0),
  hold_expires_at  timestamptz,
  idempotency_key  uuid not null unique,
  created_by       uuid references app.profiles (id),
  created_at       timestamptz not null default now(),
  confirmed_at     timestamptz,
  cancelled_at     timestamptz,
  cancelled_by     uuid references app.profiles (id),
  cancel_type      text check (cancel_type in ('passenger', 'staff', 'operator', 'system')),
  cancel_reason    text,
  reschedule_count int not null default 0,
  check (status <> 'held' or hold_expires_at is not null),
  check (channel = 'counter' or user_id is not null)
);
create index bookings_trip_status_idx on app.bookings (trip_id, status);
create index bookings_user_idx on app.bookings (user_id, created_at desc);

create table app.booking_passengers (
  id               bigint generated always as identity primary key,
  booking_id       bigint not null references app.bookings (id) on delete restrict,
  full_name        text not null check (length(trim(full_name)) >= 2),
  birthdate        date not null,
  sex              text not null check (sex in ('M', 'F')),
  nationality      text not null default 'Filipino',
  address          text,
  mobile           text,
  emergency_name   text,
  emergency_mobile text,
  fare_type        text not null references app.fare_types (code) on delete restrict,
  fare_centavos    int not null check (fare_centavos >= 0),
  id_number        text,
  boarding_status  app.boarding_status not null default 'not_boarded',
  checked_in_at    timestamptz,
  checked_in_by    uuid references app.profiles (id)
);
create index booking_passengers_booking_idx on app.booking_passengers (booking_id);

create table app.payments (
  id                  bigint generated always as identity primary key,
  booking_id          bigint not null references app.bookings (id) on delete restrict,
  provider            text not null check (provider in ('paymongo', 'cash')),
  checkout_session_id text unique,
  provider_ref        text unique,   -- PayMongo payment id; unique blocks double processing
  amount_centavos     int not null check (amount_centavos > 0),
  status              app.payment_status not null default 'pending',
  raw                 jsonb,
  paid_at             timestamptz,
  created_by          uuid references app.profiles (id),
  created_at          timestamptz not null default now()
);
create index payments_booking_idx on app.payments (booking_id);

create table app.refunds (
  id              bigint generated always as identity primary key,
  payment_id      bigint not null references app.payments (id) on delete restrict,
  amount_centavos int not null check (amount_centavos > 0),
  reason          text not null,
  status          app.refund_status not null default 'pending',
  provider_ref    text unique,
  processed_by    uuid references app.profiles (id),
  created_at      timestamptz not null default now(),
  processed_at    timestamptz
);
create index refunds_payment_idx on app.refunds (payment_id);

-- ---------------------------------------------------------------- messaging and admin

-- Outbox: functions queue messages in the same transaction; a job sends them.
create table app.notifications (
  id         bigint generated always as identity primary key,
  user_id    uuid references app.profiles (id),
  booking_id bigint references app.bookings (id),
  channel    text not null check (channel in ('email', 'sms')),
  template   text not null,
  to_address text not null,
  payload    jsonb not null default '{}',
  status     text not null default 'pending' check (status in ('pending', 'sent', 'failed')),
  attempts   int not null default 0,
  last_error text,
  created_at timestamptz not null default now(),
  sent_at    timestamptz,
  read_at    timestamptz  -- shown in the passenger's Notifications tab
);
create index notifications_pending_idx on app.notifications (created_at) where status = 'pending';

create table app.advisories (
  id        bigint generated always as identity primary key,
  title     text not null,
  body      text not null,
  level     text not null default 'info' check (level in ('info', 'warning', 'danger')),
  starts_at timestamptz not null default now(),
  ends_at   timestamptz,
  created_by uuid references app.profiles (id)
);

create table app.contact_messages (
  id          bigint generated always as identity primary key,
  name        text not null,
  email       text not null,
  booking_ref text,
  subject     text not null,
  message     text not null,
  status      text not null default 'new' check (status in ('new', 'read', 'closed')),
  created_at  timestamptz not null default now()
);

create table app.audit_logs (
  id         bigint generated always as identity primary key,
  actor_id   uuid,
  action     text not null,
  table_name text not null,
  row_id     text,
  before     jsonb,
  after      jsonb,
  created_at timestamptz not null default now()
);
create index audit_logs_table_row_idx on app.audit_logs (table_name, row_id);

-- ---------------------------------------------------------------- RLS: deny-all

do $$
declare t text;
begin
  for t in select tablename from pg_tables where schemaname = 'app' loop
    execute format('alter table app.%I enable row level security', t);
  end loop;
end $$;
