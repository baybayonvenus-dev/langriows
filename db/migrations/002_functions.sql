-- SakayCaluya: 002 functions, triggers, views
--
-- Every booking change goes through these functions. Each one runs in one
-- transaction and locks rows in the same order: trip, then booking, then
-- payment. That order prevents deadlocks. Errors are raised as UPPER_CASE
-- codes that PHP maps to friendly messages.

-- ---------------------------------------------------------------- helpers

create or replace function app.setting_int(p_key text) returns int
language plpgsql stable set search_path = app, public as $$
declare v int;
begin
  select value::int into v from settings where key = p_key;
  if v is null then
    raise exception 'SETTING_MISSING:%', p_key;  -- a missing rule must never silently pass
  end if;
  return v;
end $$;

create or replace function app.set_actor(p_actor uuid) returns void
language plpgsql set search_path = app, public as $$
begin
  perform set_config('app.actor_id', coalesce(p_actor::text, ''), true);
end $$;

create or replace function app.require_role(p_actor uuid, p_roles app.user_role[]) returns void
language plpgsql stable set search_path = app, public as $$
begin
  if not exists (select 1 from profiles where id = p_actor and is_active and role = any (p_roles)) then
    raise exception 'FORBIDDEN';
  end if;
end $$;

-- Seats taken = confirmed + holds that have not expired yet.
-- Expired holds stop counting the moment they expire, even if no job has run.
create or replace function app.trip_seats_taken(p_trip_id bigint) returns int
language sql stable set search_path = app, public as $$
  select coalesce(sum(pax_count), 0)::int
  from bookings
  where trip_id = p_trip_id
    and (status = 'confirmed' or (status = 'held' and hold_expires_at > now()))
$$;

-- Amount paid on a booking minus refunds already created (failed refunds excluded).
create or replace function app.booking_net_paid(p_booking_id bigint) returns int
language sql stable set search_path = app, public as $$
  select (select coalesce(sum(amount_centavos), 0) from payments
          where booking_id = p_booking_id and status = 'paid')
       - (select coalesce(sum(r.amount_centavos), 0) from refunds r
          join payments p on p.id = r.payment_id
          where p.booking_id = p_booking_id and r.status <> 'failed')
$$;

create or replace function app.new_booking_reference() returns text
language plpgsql volatile set search_path = app, public as $$
declare
  chars constant text := '23456789ABCDEFGHJKMNPQRSTUVWXYZ';  -- no 0/O/1/I/L
  ref text;
begin
  loop
    ref := 'SC-';
    for i in 1..6 loop
      ref := ref || substr(chars, 1 + floor(random() * length(chars))::int, 1);
    end loop;
    exit when not exists (select 1 from bookings where reference = ref);
  end loop;
  return ref;
end $$;

create or replace function app.queue_booking_email(p_booking_id bigint, p_template text, p_payload jsonb default '{}')
returns void
language plpgsql set search_path = app, public as $$
declare v_user uuid; v_email text;
begin
  select b.user_id, u.email into v_user, v_email
  from bookings b left join auth.users u on u.id = b.user_id
  where b.id = p_booking_id;
  if v_email is not null then
    insert into notifications (user_id, booking_id, channel, template, to_address, payload)
    values (v_user, p_booking_id, 'email', p_template, v_email, coalesce(p_payload, '{}'));
  end if;
end $$;

-- Splits a refund amount across the booking's paid payments.
create or replace function app.create_refunds(p_booking_id bigint, p_amount int, p_reason text, p_actor uuid default null)
returns void
language plpgsql set search_path = app, public as $$
declare v_left int := p_amount; v_pay record; v_amt int;
begin
  for v_pay in
    select p.id,
           p.amount_centavos - coalesce((select sum(r.amount_centavos) from refunds r
                                         where r.payment_id = p.id and r.status <> 'failed'), 0) as refundable
    from payments p
    where p.booking_id = p_booking_id and p.status = 'paid'
    order by p.id
  loop
    exit when v_left <= 0;
    v_amt := least(v_left, v_pay.refundable);
    if v_amt > 0 then
      insert into refunds (payment_id, amount_centavos, reason, processed_by)
      values (v_pay.id, v_amt, p_reason, p_actor);
      v_left := v_left - v_amt;
    end if;
  end loop;
end $$;

-- ---------------------------------------------------------------- booking

create or replace function app.book_seats(
  p_user_id         uuid,                 -- null for counter walk-ins
  p_actor_id        uuid,                 -- passenger (online) or staff (counter)
  p_trip_id         bigint,
  p_passengers      jsonb,                -- [{"full_name","birthdate","sex","fare_type",...}]
  p_channel         app.booking_channel,
  p_idempotency_key uuid                  -- one per booking form
) returns bigint
language plpgsql set search_path = app, public as $$
declare
  v_trip   trips%rowtype;
  v_fare   fare_types%rowtype;
  v_pax    int;
  v_id     bigint;
  v_p      jsonb;
  v_age    int;
  v_price  int;
  v_total  int := 0;
  v_paying int := 0;
  v_date   date;
begin
  perform set_actor(p_actor_id);

  if p_passengers is null or jsonb_typeof(p_passengers) <> 'array' then
    raise exception 'BAD_PASSENGERS';
  end if;
  v_pax := jsonb_array_length(p_passengers);

  -- 1. Lock the trip. Other bookings for this trip wait here.
  select * into v_trip from trips where id = p_trip_id for update;
  if not found then raise exception 'TRIP_NOT_FOUND'; end if;

  -- 2. Same form sent twice? Return the first booking.
  select id into v_id from bookings where idempotency_key = p_idempotency_key;
  if found then return v_id; end if;

  -- 3. Rules.
  if v_pax < 1 or v_pax > setting_int('max_pax_per_booking') then
    raise exception 'BAD_PAX_COUNT';
  end if;

  if p_channel = 'online' then
    if p_user_id is null or p_actor_id is distinct from p_user_id then raise exception 'FORBIDDEN'; end if;
    if not exists (select 1 from profiles where id = p_user_id and is_active) then raise exception 'FORBIDDEN'; end if;
    if not exists (select 1 from auth.users where id = p_user_id and email_confirmed_at is not null) then
      raise exception 'EMAIL_NOT_VERIFIED';
    end if;
    if v_trip.status <> 'scheduled'
       or now() > v_trip.departure_at - make_interval(mins => setting_int('online_cutoff_minutes')) then
      raise exception 'BOOKING_CLOSED';
    end if;
    if (select count(*) from bookings
        where user_id = p_user_id and status = 'held' and hold_expires_at > now())
       >= setting_int('max_active_holds') then
      raise exception 'TOO_MANY_HOLDS';
    end if;
  else
    perform require_role(p_actor_id, array['staff', 'admin']::user_role[]);
    if v_trip.status not in ('scheduled', 'boarding') then raise exception 'BOOKING_CLOSED'; end if;
  end if;

  -- 4. Seats.
  if trip_seats_taken(p_trip_id) + v_pax > v_trip.capacity then
    raise exception 'NOT_ENOUGH_SEATS';
  end if;

  -- 5. Insert. Prices are computed here; the browser never sends a price.
  insert into bookings (reference, user_id, trip_id, channel, status, pax_count, total_centavos,
                        hold_expires_at, idempotency_key, created_by, confirmed_at)
  values (new_booking_reference(), p_user_id, p_trip_id, p_channel,
          case when p_channel = 'online' then 'held'::booking_status else 'confirmed'::booking_status end,
          v_pax, 0,
          case when p_channel = 'online' then now() + make_interval(mins => setting_int('hold_minutes')) end,
          p_idempotency_key, p_actor_id,
          case when p_channel = 'counter' then now() end)
  returning id into v_id;

  v_date := (v_trip.departure_at at time zone 'Asia/Manila')::date;

  for v_p in select value from jsonb_array_elements(p_passengers) loop
    select * into v_fare from fare_types where code = v_p ->> 'fare_type' and is_active;
    if not found then raise exception 'BAD_FARE_TYPE'; end if;

    if coalesce(length(trim(v_p ->> 'full_name')), 0) < 2 then raise exception 'BAD_PASSENGER_NAME'; end if;
    if coalesce(v_p ->> 'sex', '') not in ('M', 'F') then raise exception 'BAD_SEX'; end if;

    begin
      v_age := extract(year from age(v_date, (v_p ->> 'birthdate')::date))::int;
    exception when others then
      raise exception 'BAD_BIRTHDATE';
    end;
    if v_age is null or v_age < 0 or v_age > 120 then raise exception 'BAD_BIRTHDATE'; end if;
    if (v_fare.min_age is not null and v_age < v_fare.min_age)
       or (v_fare.max_age is not null and v_age > v_fare.max_age) then
      raise exception 'FARE_AGE_MISMATCH';
    end if;
    if v_fare.requires_id and coalesce(length(trim(v_p ->> 'id_number')), 0) = 0 then
      raise exception 'ID_REQUIRED';
    end if;

    v_price := round(v_trip.fare_centavos * (100 - v_fare.discount_percent) / 100)::int;
    if v_price > 0 then v_paying := v_paying + 1; end if;

    insert into booking_passengers (booking_id, full_name, birthdate, sex, nationality, address, mobile,
                                    emergency_name, emergency_mobile, fare_type, fare_centavos, id_number)
    values (v_id, trim(v_p ->> 'full_name'), (v_p ->> 'birthdate')::date, v_p ->> 'sex',
            coalesce(nullif(trim(v_p ->> 'nationality'), ''), 'Filipino'),
            nullif(trim(v_p ->> 'address'), ''), nullif(trim(v_p ->> 'mobile'), ''),
            nullif(trim(v_p ->> 'emergency_name'), ''), nullif(trim(v_p ->> 'emergency_mobile'), ''),
            v_fare.code, v_price, nullif(trim(v_p ->> 'id_number'), ''));
    v_total := v_total + v_price;
  end loop;

  -- infants can't travel alone
  if v_paying = 0 then raise exception 'NEEDS_PAYING_PASSENGER'; end if;

  update bookings set total_centavos = v_total where id = v_id;

  if p_channel = 'counter' then
    insert into payments (booking_id, provider, amount_centavos, status, paid_at, created_by)
    values (v_id, 'cash', v_total, 'paid', now(), p_actor_id);
  end if;

  return v_id;
end $$;

-- Called by the PayMongo webhook (after signature check) or a server-side status check.
-- Safe to call many times with the same payment.
create or replace function app.confirm_payment(
  p_checkout_session_id text,
  p_provider_ref        text,
  p_amount_centavos     int,
  p_raw                 jsonb default null
) returns text
language plpgsql set search_path = app, public as $$
declare
  v_pay     payments%rowtype;
  v_booking bookings%rowtype;
  v_trip    trips%rowtype;
  v_others  int;
begin
  perform set_actor(null);

  select * into v_pay from payments where checkout_session_id = p_checkout_session_id;
  if not found then raise exception 'PAYMENT_NOT_FOUND'; end if;

  select * into v_trip from trips where id = (select trip_id from bookings where id = v_pay.booking_id) for update;
  select * into v_booking from bookings where id = v_pay.booking_id for update;
  select * into v_pay from payments where id = v_pay.id for update;

  if v_pay.status <> 'pending' then return 'ALREADY_PROCESSED'; end if;
  if p_amount_centavos <> v_pay.amount_centavos then raise exception 'AMOUNT_MISMATCH'; end if;

  update payments set status = 'paid', provider_ref = p_provider_ref, raw = p_raw, paid_at = now()
  where id = v_pay.id;

  -- paid twice (two checkout tabs)
  if v_booking.status = 'confirmed' then
    perform create_refunds(v_booking.id, v_pay.amount_centavos, 'Duplicate payment');
    return 'REFUND_DUPLICATE';
  end if;

  -- normal case, and late payment while seats are still free
  if v_booking.status in ('held', 'expired')
     and v_trip.status in ('scheduled', 'boarding')
     and v_trip.departure_at > now() then
    select coalesce(sum(pax_count), 0) into v_others
    from bookings
    where trip_id = v_trip.id and id <> v_booking.id
      and (status = 'confirmed' or (status = 'held' and hold_expires_at > now()));
    if v_others + v_booking.pax_count <= v_trip.capacity then
      update bookings set status = 'confirmed', confirmed_at = now() where id = v_booking.id;
      perform queue_booking_email(v_booking.id, 'booking_confirmed');
      return 'CONFIRMED';
    end if;
  end if;

  -- paid but can't travel: trip full, closed, cancelled, or booking cancelled meanwhile
  if v_booking.status in ('held', 'expired') then
    update bookings
    set status = 'cancelled', cancelled_at = now(), cancel_type = 'system',
        cancel_reason = 'Payment arrived after the seat hold ended and the trip was full'
    where id = v_booking.id;
  end if;
  perform create_refunds(v_booking.id, v_pay.amount_centavos, 'Payment could not be used');
  perform queue_booking_email(v_booking.id, 'payment_refunded');
  return 'REFUND_CANNOT_CONFIRM';
end $$;

-- Returns the refund amount in centavos.
create or replace function app.cancel_booking(
  p_booking_id  bigint,
  p_actor_id    uuid,
  p_reason      text default null,
  p_full_refund boolean default false   -- staff/admin only
) returns int
language plpgsql set search_path = app, public as $$
declare
  v_booking  bookings%rowtype;
  v_trip     trips%rowtype;
  v_is_owner boolean;
  v_is_staff boolean;
  v_net      int;
  v_refund   int := 0;
begin
  perform set_actor(p_actor_id);

  select * into v_trip from trips where id = (select trip_id from bookings where id = p_booking_id) for update;
  select * into v_booking from bookings where id = p_booking_id for update;
  if not found then raise exception 'BOOKING_NOT_FOUND'; end if;

  v_is_owner := v_booking.user_id is not null and v_booking.user_id = p_actor_id;
  v_is_staff := exists (select 1 from profiles where id = p_actor_id and is_active and role in ('staff', 'admin'));
  if not (v_is_owner or v_is_staff) then raise exception 'BOOKING_NOT_FOUND'; end if;  -- don't reveal others' bookings
  if p_full_refund and not v_is_staff then raise exception 'FORBIDDEN'; end if;

  if v_booking.status not in ('held', 'confirmed') then raise exception 'NOT_CANCELLABLE'; end if;
  if v_trip.status in ('departed', 'arrived') or (not v_is_staff and v_trip.departure_at <= now()) then
    raise exception 'TRIP_ALREADY_LEFT';
  end if;
  if exists (select 1 from booking_passengers where booking_id = p_booking_id and boarding_status = 'boarded') then
    raise exception 'ALREADY_BOARDED';
  end if;

  v_net := booking_net_paid(p_booking_id);
  if v_net > 0 then
    if p_full_refund then
      v_refund := v_net;
    elsif now() <= v_trip.departure_at - make_interval(hours => setting_int('cancel_cutoff_hours')) then
      v_refund := round(v_net * (100 - setting_int('cancel_fee_percent')) / 100.0)::int;
    end if;
  end if;

  update bookings
  set status = 'cancelled', cancelled_at = now(), cancelled_by = p_actor_id,
      cancel_type = case when v_is_owner then 'passenger' else 'staff' end,
      cancel_reason = nullif(trim(p_reason), '')
  where id = p_booking_id;

  if v_refund > 0 then
    perform create_refunds(p_booking_id, v_refund, coalesce(nullif(trim(p_reason), ''), 'Booking cancelled'), p_actor_id);
  end if;
  if v_booking.status = 'confirmed' then
    perform queue_booking_email(p_booking_id, 'booking_cancelled', jsonb_build_object('refund_centavos', v_refund));
  end if;
  return v_refund;
end $$;

create or replace function app.reschedule_booking(p_booking_id bigint, p_new_trip_id bigint, p_actor_id uuid)
returns void
language plpgsql set search_path = app, public as $$
declare
  v_booking  bookings%rowtype;
  v_old      trips%rowtype;
  v_new      trips%rowtype;
  v_old_id   bigint;
  v_is_owner boolean;
  v_is_staff boolean;
begin
  perform set_actor(p_actor_id);

  select trip_id into v_old_id from bookings where id = p_booking_id;
  if not found then raise exception 'BOOKING_NOT_FOUND'; end if;
  if v_old_id = p_new_trip_id then raise exception 'SAME_TRIP'; end if;

  -- lock both trips in id order so two reschedules can't deadlock
  perform 1 from trips where id in (v_old_id, p_new_trip_id) order by id for update;
  select * into v_new from trips where id = p_new_trip_id;
  if not found then raise exception 'TRIP_NOT_FOUND'; end if;
  select * into v_old from trips where id = v_old_id;

  select * into v_booking from bookings where id = p_booking_id for update;
  if v_booking.trip_id <> v_old_id then raise exception 'CONCURRENT_CHANGE'; end if;

  v_is_owner := v_booking.user_id is not null and v_booking.user_id = p_actor_id;
  v_is_staff := exists (select 1 from profiles where id = p_actor_id and is_active and role in ('staff', 'admin'));
  if not (v_is_owner or v_is_staff) then raise exception 'BOOKING_NOT_FOUND'; end if;

  if v_booking.status <> 'confirmed' then raise exception 'NOT_RESCHEDULABLE'; end if;
  if v_old.status not in ('scheduled', 'boarding') then raise exception 'TRIP_ALREADY_LEFT'; end if;
  if exists (select 1 from booking_passengers where booking_id = p_booking_id and boarding_status = 'boarded') then
    raise exception 'ALREADY_BOARDED';
  end if;
  if not v_is_staff then
    if v_booking.reschedule_count >= 1 then raise exception 'RESCHEDULE_LIMIT'; end if;
    if now() > v_old.departure_at - make_interval(hours => setting_int('cancel_cutoff_hours')) then
      raise exception 'RESCHEDULE_CLOSED';
    end if;
  end if;
  if v_new.route_id <> v_old.route_id then raise exception 'DIFFERENT_ROUTE'; end if;
  if v_new.status <> 'scheduled'
     or now() > v_new.departure_at - make_interval(mins => setting_int('online_cutoff_minutes')) then
    raise exception 'BOOKING_CLOSED';
  end if;
  if trip_seats_taken(v_new.id) + v_booking.pax_count > v_new.capacity then
    raise exception 'NOT_ENOUGH_SEATS';
  end if;

  -- fare stays as paid
  update bookings set trip_id = p_new_trip_id, reschedule_count = reschedule_count + 1 where id = p_booking_id;
  perform queue_booking_email(p_booking_id, 'booking_rescheduled', jsonb_build_object('old_trip_id', v_old_id));
end $$;

-- ---------------------------------------------------------------- trip operations

create or replace function app.cancel_trip(p_trip_id bigint, p_actor_id uuid, p_reason text) returns int
language plpgsql set search_path = app, public as $$
declare v_trip trips%rowtype; v_b record; v_count int := 0;
begin
  perform set_actor(p_actor_id);
  perform require_role(p_actor_id, array['admin']::user_role[]);
  if coalesce(trim(p_reason), '') = '' then raise exception 'REASON_REQUIRED'; end if;

  select * into v_trip from trips where id = p_trip_id for update;
  if not found then raise exception 'TRIP_NOT_FOUND'; end if;
  if v_trip.status in ('departed', 'arrived', 'cancelled') then raise exception 'TRIP_NOT_CANCELLABLE'; end if;

  update trips set status = 'cancelled', cancel_reason = trim(p_reason) where id = p_trip_id;

  -- shortcut: always creates a full refund; the "move me to another trip instead" choice comes in phase 6
  for v_b in select id from bookings where trip_id = p_trip_id and status in ('held', 'confirmed') order by id for update loop
    update bookings
    set status = 'cancelled', cancelled_at = now(), cancelled_by = p_actor_id,
        cancel_type = 'operator', cancel_reason = trim(p_reason)
    where id = v_b.id;
    perform create_refunds(v_b.id, booking_net_paid(v_b.id), 'Trip cancelled: ' || trim(p_reason), p_actor_id);
    perform queue_booking_email(v_b.id, 'trip_cancelled', jsonb_build_object('reason', trim(p_reason)));
    v_count := v_count + 1;
  end loop;
  return v_count;
end $$;

-- Delays only (moving a trip earlier would strand passengers).
create or replace function app.delay_trip(p_trip_id bigint, p_new_departure timestamptz, p_actor_id uuid) returns int
language plpgsql set search_path = app, public as $$
declare v_trip trips%rowtype; v_b record; v_count int := 0;
begin
  perform set_actor(p_actor_id);
  perform require_role(p_actor_id, array['admin']::user_role[]);

  select * into v_trip from trips where id = p_trip_id for update;
  if not found then raise exception 'TRIP_NOT_FOUND'; end if;
  if v_trip.status not in ('scheduled', 'boarding') then raise exception 'TRIP_NOT_OPEN'; end if;
  if p_new_departure <= v_trip.departure_at then raise exception 'ONLY_LATER'; end if;

  begin
    update trips
    set arrival_at = p_new_departure + (arrival_at - departure_at), departure_at = p_new_departure
    where id = p_trip_id;
  exception when exclusion_violation then
    raise exception 'BOAT_BUSY';
  end;

  for v_b in select id from bookings where trip_id = p_trip_id and status in ('held', 'confirmed') loop
    perform queue_booking_email(v_b.id, 'trip_delayed',
      jsonb_build_object('old_departure', v_trip.departure_at, 'new_departure', p_new_departure));
    v_count := v_count + 1;
  end loop;
  return v_count;
end $$;

create or replace function app.change_trip_boat(p_trip_id bigint, p_boat_id bigint, p_actor_id uuid) returns void
language plpgsql set search_path = app, public as $$
declare v_trip trips%rowtype; v_cap int;
begin
  perform set_actor(p_actor_id);
  perform require_role(p_actor_id, array['admin']::user_role[]);

  select * into v_trip from trips where id = p_trip_id for update;
  if not found then raise exception 'TRIP_NOT_FOUND'; end if;
  if v_trip.status not in ('scheduled', 'boarding') then raise exception 'TRIP_NOT_OPEN'; end if;

  select passenger_capacity into v_cap from boats where id = p_boat_id and status = 'active';
  if not found then raise exception 'BOAT_NOT_AVAILABLE'; end if;

  begin
    -- the capacity trigger rejects a boat too small for the seats already sold
    update trips set boat_id = p_boat_id, capacity = v_cap where id = p_trip_id;
  exception when exclusion_violation then
    raise exception 'BOAT_BUSY';
  end;
end $$;

create or replace function app.start_boarding(p_trip_id bigint, p_staff_id uuid) returns void
language plpgsql set search_path = app, public as $$
begin
  perform set_actor(p_staff_id);
  perform require_role(p_staff_id, array['staff', 'admin']::user_role[]);
  update trips set status = 'boarding' where id = p_trip_id and status = 'scheduled';
  if not found then raise exception 'TRIP_NOT_OPEN'; end if;
end $$;

-- Checks in all passengers of a booking, or only p_passenger_ids. Returns how many.
create or replace function app.check_in(p_reference text, p_trip_id bigint, p_staff_id uuid, p_passenger_ids bigint[] default null)
returns int
language plpgsql set search_path = app, public as $$
declare v_trip trips%rowtype; v_booking bookings%rowtype; v_count int;
begin
  perform set_actor(p_staff_id);
  perform require_role(p_staff_id, array['staff', 'admin']::user_role[]);

  select * into v_trip from trips where id = p_trip_id for update;
  if not found then raise exception 'TRIP_NOT_FOUND'; end if;
  if v_trip.status not in ('scheduled', 'boarding') then raise exception 'TRIP_NOT_BOARDING'; end if;

  select * into v_booking from bookings where reference = upper(trim(p_reference)) for update;
  if not found then raise exception 'BOOKING_NOT_FOUND'; end if;
  if v_booking.trip_id <> p_trip_id then raise exception 'WRONG_TRIP'; end if;
  if v_booking.status <> 'confirmed' then raise exception 'NOT_CONFIRMED'; end if;

  update booking_passengers
  set boarding_status = 'boarded', checked_in_at = now(), checked_in_by = p_staff_id
  where booking_id = v_booking.id and boarding_status = 'not_boarded'
    and (p_passenger_ids is null or id = any (p_passenger_ids));
  get diagnostics v_count = row_count;
  if v_count = 0 then raise exception 'ALREADY_CHECKED_IN'; end if;
  return v_count;
end $$;

-- Locks the manifest. p_staff_id null = system job. Returns the no-show count.
create or replace function app.mark_departed(p_trip_id bigint, p_staff_id uuid) returns int
language plpgsql set search_path = app, public as $$
declare v_trip trips%rowtype; v_no_show int;
begin
  perform set_actor(p_staff_id);
  if p_staff_id is not null then
    perform require_role(p_staff_id, array['staff', 'admin']::user_role[]);
  end if;

  select * into v_trip from trips where id = p_trip_id for update;
  if not found then raise exception 'TRIP_NOT_FOUND'; end if;
  if v_trip.status not in ('scheduled', 'boarding') then raise exception 'TRIP_NOT_BOARDING'; end if;

  update trips set status = 'departed' where id = p_trip_id;

  update booking_passengers bp set boarding_status = 'no_show'
  from bookings b
  where b.id = bp.booking_id and b.trip_id = p_trip_id
    and b.status = 'confirmed' and bp.boarding_status = 'not_boarded';
  get diagnostics v_no_show = row_count;

  update bookings set status = 'expired' where trip_id = p_trip_id and status = 'held';
  return v_no_show;
end $$;

-- ---------------------------------------------------------------- jobs (called by pg_cron)

create or replace function app.expire_holds() returns int
language plpgsql set search_path = app, public as $$
declare v_count int;
begin
  -- tidy-up only: expired holds already stopped counting as seats
  update bookings set status = 'expired' where status = 'held' and hold_expires_at <= now();
  get diagnostics v_count = row_count;
  return v_count;
end $$;

create or replace function app.close_overdue_trips() returns int
language plpgsql set search_path = app, public as $$
declare v_id bigint; v_count int := 0;
begin
  for v_id in select id from trips where status in ('scheduled', 'boarding') and departure_at < now() - interval '6 hours' loop
    perform mark_departed(v_id, null);
    v_count := v_count + 1;
  end loop;
  return v_count;
end $$;

-- Creates trips from schedules for the next p_days days. Safe to run again.
create or replace function app.generate_trips(p_days int default 30) returns int
language plpgsql set search_path = app, public as $$
declare
  v_s     record;
  v_day   date;
  v_dep   timestamptz;
  v_rows  int;
  v_count int := 0;
  v_today date := (now() at time zone 'Asia/Manila')::date;
begin
  for v_s in
    select s.*, r.duration_minutes, r.base_fare_centavos, b.passenger_capacity
    from schedules s
    join routes r on r.id = s.route_id
    join boats b on b.id = s.boat_id
    where s.is_active and r.is_active and b.status = 'active'
  loop
    for i in 0..p_days loop
      v_day := v_today + i;
      continue when v_day < v_s.valid_from or (v_s.valid_to is not null and v_day > v_s.valid_to);
      continue when not (extract(dow from v_day)::int = any (v_s.days_of_week));
      v_dep := (v_day + v_s.departure_time) at time zone 'Asia/Manila';
      continue when v_dep <= now();
      begin
        insert into trips (route_id, boat_id, schedule_id, departure_at, arrival_at, capacity, fare_centavos)
        values (v_s.route_id, v_s.boat_id, v_s.id, v_dep, v_dep + make_interval(mins => v_s.duration_minutes),
                v_s.passenger_capacity, v_s.base_fare_centavos)
        on conflict (schedule_id, departure_at) where schedule_id is not null do nothing;
        get diagnostics v_rows = row_count;
        v_count := v_count + v_rows;
      exception when exclusion_violation then
        raise notice 'Skipped schedule % on %: boat already busy', v_s.id, v_day;
      end;
    end loop;
  end loop;
  return v_count;
end $$;

-- ---------------------------------------------------------------- triggers

-- New Supabase Auth user -> profile row.
create or replace function app.handle_new_user() returns trigger
language plpgsql security definer set search_path = app, public as $$
begin
  insert into profiles (id, full_name, mobile)
  values (new.id, coalesce(new.raw_user_meta_data ->> 'full_name', ''), new.raw_user_meta_data ->> 'mobile')
  on conflict (id) do nothing;
  return new;
end $$;
drop trigger if exists on_auth_user_created on auth.users;
create trigger on_auth_user_created after insert on auth.users
  for each row execute function app.handle_new_user();

-- Trip capacity can't exceed the boat's limit or drop below seats sold.
create or replace function app.trips_capacity_guard() returns trigger
language plpgsql set search_path = app, public as $$
begin
  if new.capacity > (select passenger_capacity from boats where id = new.boat_id) then
    raise exception 'CAPACITY_OVER_BOAT_LIMIT';
  end if;
  if tg_op = 'UPDATE' and new.capacity < trip_seats_taken(new.id) then
    raise exception 'CAPACITY_BELOW_BOOKED';
  end if;
  return new;
end $$;
drop trigger if exists trips_capacity_guard on app.trips;
create trigger trips_capacity_guard before insert or update of capacity, boat_id on app.trips
  for each row execute function app.trips_capacity_guard();

-- Lowering a boat's approved capacity must not leave open trips above it.
create or replace function app.boats_capacity_guard() returns trigger
language plpgsql set search_path = app, public as $$
begin
  if new.passenger_capacity < old.passenger_capacity and exists (
    select 1 from trips
    where boat_id = new.id and status in ('scheduled', 'boarding') and capacity > new.passenger_capacity
  ) then
    raise exception 'BOAT_HAS_TRIPS_ABOVE_CAPACITY';
  end if;
  return new;
end $$;
drop trigger if exists boats_capacity_guard on app.boats;
create trigger boats_capacity_guard before update of passenger_capacity on app.boats
  for each row execute function app.boats_capacity_guard();

-- Audit: who changed what. Actor comes from set_actor() / PHP's tx helper.
create or replace function app.audit_row() returns trigger
language plpgsql set search_path = app, public as $$
declare v_old jsonb; v_new jsonb;
begin
  if tg_op <> 'INSERT' then v_old := to_jsonb(old); end if;
  if tg_op <> 'DELETE' then v_new := to_jsonb(new); end if;
  insert into audit_logs (actor_id, action, table_name, row_id, before, after)
  values (nullif(current_setting('app.actor_id', true), '')::uuid, tg_op, tg_table_name,
          coalesce(v_new ->> 'id', v_old ->> 'id', v_new ->> 'key', v_old ->> 'key', v_new ->> 'code', v_old ->> 'code'),
          v_old, v_new);
  return coalesce(new, old);
end $$;

do $$
declare t text;
begin
  foreach t in array array['profiles', 'ports', 'routes', 'boats', 'schedules', 'trips', 'fare_types',
                           'settings', 'bookings', 'booking_passengers', 'payments', 'refunds', 'advisories'] loop
    execute format('drop trigger if exists audit on app.%I', t);
    execute format('create trigger audit after insert or update or delete on app.%I
                    for each row execute function app.audit_row()', t);
  end loop;
end $$;

-- ---------------------------------------------------------------- views

create or replace view app.trip_availability as
select t.id, t.route_id, t.boat_id, t.departure_at, t.arrival_at, t.capacity, t.fare_centavos,
       t.status, t.cancel_reason,
       r.origin_port_id, r.destination_port_id, r.via_port_id, r.duration_minutes,
       o.name as origin_name, d.name as destination_name, v.name as via_name,
       b.name as boat_name, b.type as boat_type, b.photo_path,
       s.seats_taken,
       t.capacity - s.seats_taken as seats_left
from app.trips t
join app.routes r on r.id = t.route_id
join app.ports o on o.id = r.origin_port_id
join app.ports d on d.id = r.destination_port_id
left join app.ports v on v.id = r.via_port_id
join app.boats b on b.id = t.boat_id
cross join lateral (select app.trip_seats_taken(t.id) as seats_taken) s;

-- functions get EXECUTE for PUBLIC by default; app is private, but close it anyway
revoke execute on all functions in schema app from public;

-- Supabase Auth inserts users as supabase_auth_admin; let it reach the profile trigger.
do $$
begin
  if exists (select 1 from pg_roles where rolname = 'supabase_auth_admin') then
    execute 'grant usage on schema app to supabase_auth_admin';
    execute 'grant execute on function app.handle_new_user() to supabase_auth_admin';
  end if;
end $$;
