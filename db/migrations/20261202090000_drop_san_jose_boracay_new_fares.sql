-- Stop the Caluya <-> San Jose and Caluya <-> Boracay services and set new fares (P500-P700). Run after 004, as postgres.
-- Routes, schedules and the ports are switched off, not deleted: old bookings still point at them.
begin;
set local lock_timeout = '10s';

-- San Jose and Boracay routes are looked up inline (no temp table) so the script works in the Supabase SQL editor.
update app.schedules set is_active = false where route_id in (select r.id from app.routes r join app.ports p on p.id in (r.origin_port_id, r.destination_port_id) where p.name in ('San Jose', 'Boracay'));
update app.routes set is_active = false where id in (select r.id from app.routes r join app.ports p on p.id in (r.origin_port_id, r.destination_port_id) where p.name in ('San Jose', 'Boracay'));
update app.ports set is_active = false where name in ('San Jose', 'Boracay');

-- Future San Jose and Boracay trips: delete the never-booked ones, cancel the ones with no live booking.
-- Trips with a live reservation still sail, so those tickets stay valid.
delete from app.trips t
where t.route_id in (select r.id from app.routes r join app.ports p on p.id in (r.origin_port_id, r.destination_port_id) where p.name in ('San Jose', 'Boracay')) and t.status = 'scheduled' and t.departure_at > now()
  and not exists (select 1 from app.bookings b where b.trip_id = t.id);
update app.trips t set status = 'cancelled', cancel_reason = 'Route discontinued'
where t.route_id in (select r.id from app.routes r join app.ports p on p.id in (r.origin_port_id, r.destination_port_id) where p.name in ('San Jose', 'Boracay')) and t.status = 'scheduled' and t.departure_at > now()
  and not exists (select 1 from app.bookings b where b.trip_id = t.id and b.status in ('held', 'confirmed'));

-- Fares by distance, same both ways. Booked tickets keep the price they were booked at.
update app.routes r set base_fare_centavos = x.fare
from app.ports o, app.ports d,
     (values ('Sibay', 50000), ('Semirara', 55000), ('Culasi', 70000)) as x (port, fare)
where o.id = r.origin_port_id and d.id = r.destination_port_id and x.port in (o.name, d.name);

update app.trips t set fare_centavos = r.base_fare_centavos
from app.routes r
where r.id = t.route_id and t.status = 'scheduled' and t.departure_at > now();

commit;
