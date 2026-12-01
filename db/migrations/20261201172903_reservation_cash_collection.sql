-- Reservation-only booking: run after 004, as postgres. No table or grant changes.
-- Confirmed means seats reserved; cash receipt is tracked separately in payments.
begin;
set local lock_timeout = '10s';

-- Keep lock order consistent with booking, cancellation and boarding functions.
-- Only convert holds whose seats are still counted. Expired holds stay expired.
do $$
begin
  perform 1 from app.trips t where exists (
    select 1 from app.bookings b where b.trip_id=t.id and b.status='held'
      and b.hold_expires_at>now() and t.departure_at>now()
      and t.status in ('scheduled','boarding')) order by t.id for update;
  update app.bookings b set status='confirmed', confirmed_at=now(), hold_expires_at=null
  from app.trips t where t.id=b.trip_id and b.status='held'
    and b.hold_expires_at>now() and t.departure_at>now()
    and t.status in ('scheduled','boarding');
end $$;

-- Called only after the server validates a collector's scan review and receipt.
-- The expected balance prevents a stale review from recording the wrong cash amount.
create or replace function app.collect_cash_and_check_in(
  p_reference text, p_trip_id bigint, p_staff_id uuid, p_expected_due int
) returns int
language plpgsql set search_path = app, public as $$
declare
  v_trip trips%rowtype;
  v_booking bookings%rowtype;
  v_due int;
begin
  perform set_actor(p_staff_id);
  perform require_role(p_staff_id, array['staff', 'admin']::user_role[]);
  select * into v_trip from trips where id=p_trip_id for update;
  if not found then raise exception 'TRIP_NOT_FOUND'; end if;
  if v_trip.status not in ('scheduled','boarding') then raise exception 'TRIP_NOT_BOARDING'; end if;
  select * into v_booking from bookings where reference=upper(trim(p_reference)) for update;
  if not found then raise exception 'BOOKING_NOT_FOUND'; end if;
  if v_booking.trip_id<>p_trip_id then raise exception 'WRONG_TRIP'; end if;
  if v_booking.status<>'confirmed' then raise exception 'NOT_CONFIRMED'; end if;
  if not exists (select 1 from booking_passengers where booking_id=v_booking.id and boarding_status='not_boarded') then
    raise exception 'ALREADY_CHECKED_IN';
  end if;
  v_due := greatest(0, v_booking.total_centavos-booking_net_paid(v_booking.id));
  if p_expected_due is distinct from v_due then raise exception 'FARE_CHANGED_RESCAN'; end if;
  if v_due>0 then
    insert into payments(booking_id,provider,amount_centavos,status,paid_at,created_by)
    values(v_booking.id,'cash',v_due,'paid',now(),p_staff_id);
  end if;
  -- A failed check-in rolls back the receipt as well.
  return check_in(p_reference,p_trip_id,p_staff_id);
end $$;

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
          'confirmed'::booking_status,
          v_pax, 0,
          null,
          p_idempotency_key, p_actor_id,
          now())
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



  return v_id;
end $$;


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

  if booking_net_paid(v_booking.id) < v_booking.total_centavos then raise exception 'CASH_NOT_RECEIVED'; end if;

  update booking_passengers
  set boarding_status = 'boarded', checked_in_at = now(), checked_in_by = p_staff_id
  where booking_id = v_booking.id and boarding_status = 'not_boarded'
    and (p_passenger_ids is null or id = any (p_passenger_ids));
  get diagnostics v_count = row_count;
  if v_count = 0 then raise exception 'ALREADY_CHECKED_IN'; end if;
  return v_count;
end $$;

commit;

