-- SakayCaluya: 004 starting data. Safe to run again.
-- Ports, boats, routes, fares and times are SAMPLE values for the demo.
-- Replace them with the operator's real data in the admin panel.

insert into app.settings (key, value, description) values
  ('hold_minutes',          '15', 'Minutes seats stay held while the passenger pays'),
  ('online_cutoff_minutes', '60', 'Online booking closes this many minutes before departure'),
  ('cancel_cutoff_hours',   '24', 'Passengers get a refund only if they cancel at least this many hours before departure'),
  ('cancel_fee_percent',    '10', 'Fee kept when a passenger cancels before the cutoff'),
  ('max_pax_per_booking',   '10', 'Most passengers in one booking'),
  ('max_active_holds',      '2',  'Most unpaid bookings one user can have at a time')
on conflict (key) do nothing;

-- Student (RA 11314), senior (RA 9994), PWD (RA 10754): 20% by law.
-- Child and infant fares are the operator's policy: placeholders.
insert into app.fare_types (code, label, discount_percent, requires_id, min_age, max_age, sort_order) values
  ('regular', 'Regular',        0,   false, null, null, 1),
  ('student', 'Student',        20,  true,  null, null, 2),
  ('senior',  'Senior Citizen', 20,  true,  60,   null, 3),
  ('pwd',     'PWD',            20,  true,  null, null, 4),
  ('child',   'Child (2-11)',   50,  false, 2,    11,   5),
  ('infant',  'Infant (0-1)',   100, false, 0,    1,    6)
on conflict (code) do nothing;

insert into app.ports (name, island) values
  ('Caluya',   'Caluya Island'),
  ('Semirara', 'Semirara Island'),
  ('Sibay',    'Sibay Island'),
  ('San Jose', 'Panay'),
  ('Culasi',   'Panay'),
  ('Boracay',  'Boracay')
on conflict (name) do nothing;

-- 10 boats. photo_path = file in public/img.
insert into app.boats (name, type, marina_reg_no, passenger_capacity, photo_path, amenities) values
  ('MV Caluya Express',   'fastcraft',  'CLY-2026-001', 150, 'boat-mv-caluya-express.webp',   '{aircon,restroom,luggage,life_vests,tv,charging}'),
  ('MV Harigue Star',     'fastcraft',  'CLY-2026-002', 160, 'boat-mv-harigue-star.webp',     '{aircon,restroom,luggage,life_vests,snacks}'),
  ('MV Sibolo Star',      'fastcraft',  'CLY-2026-003', 120, 'boat-mv-sibolo-star.webp',      '{aircon,restroom,luggage,life_vests,charging}'),
  ('MV Sabang Breeze',    'fastcraft',  'CLY-2026-004', 130, 'boat-mv-sabang-breeze.webp',    '{aircon,restroom,luggage,life_vests}'),
  ('MV Semirara Pearl',   'fastcraft',  'CLY-2026-005', 200, 'boat-mv-semirara-pearl.webp',   '{aircon,restroom,luggage,life_vests,tv,snacks,charging}'),
  ('MV Antique Sunrise',  'fastcraft',  'CLY-2026-006', 180, 'boat-mv-antique-sunrise.webp',  '{aircon,restroom,luggage,life_vests,tv,snacks}'),
  ('MB Panagatan Spirit', 'motorbanca', 'CLY-2026-007', 45,  'boat-mb-panagatan-spirit.webp', '{life_vests,open_deck,luggage}'),
  ('MB Sibato Cliffs',    'motorbanca', 'CLY-2026-008', 35,  'boat-mb-sibato-cliffs.webp',    '{life_vests,open_deck}'),
  ('MB Sibay Voyager',    'motorbanca', 'CLY-2026-009', 40,  'boat-mb-sibay-voyager.webp',    '{life_vests,open_deck,luggage}'),
  ('MB Liwagao Runner',   'motorbanca', 'CLY-2026-010', 30,  'boat-mb-liwagao-runner.webp',   '{life_vests,open_deck}')
on conflict (marina_reg_no) do nothing;

insert into app.routes (origin_port_id, destination_port_id, via_port_id, duration_minutes, base_fare_centavos)
select o.id, d.id, v.id, x.minutes, x.fare
from (values
  ('Caluya',   'San Jose', null,     90,  15000),
  ('San Jose', 'Caluya',   null,     90,  15000),
  ('Caluya',   'Culasi',   null,     90,  15000),
  ('Culasi',   'Caluya',   null,     90,  15000),
  ('Caluya',   'Boracay',  'Culasi', 150, 20000),
  ('Boracay',  'Caluya',   'Culasi', 150, 20000),
  ('Caluya',   'Semirara', null,     45,  8000),
  ('Semirara', 'Caluya',   null,     45,  8000),
  ('Caluya',   'Sibay',    null,     40,  7000),
  ('Sibay',    'Caluya',   null,     40,  7000)
) as x (origin, destination, via, minutes, fare)
join app.ports o on o.name = x.origin
join app.ports d on d.name = x.destination
left join app.ports v on v.name = x.via
on conflict do nothing;

-- Daily schedules. Times never overlap for the same boat.
insert into app.schedules (route_id, boat_id, departure_time, days_of_week)
select r.id, b.id, x.dep::time, array[0, 1, 2, 3, 4, 5, 6]::smallint[]
from (values
  ('Caluya',   'San Jose', 'MV Caluya Express',   '08:00'),
  ('San Jose', 'Caluya',   'MV Caluya Express',   '13:00'),
  ('San Jose', 'Caluya',   'MV Harigue Star',     '07:00'),
  ('Caluya',   'San Jose', 'MV Harigue Star',     '15:00'),
  ('Caluya',   'Culasi',   'MV Sibolo Star',      '11:00'),
  ('Culasi',   'Caluya',   'MV Sibolo Star',      '15:00'),
  ('Culasi',   'Caluya',   'MV Sabang Breeze',    '07:30'),
  ('Caluya',   'Culasi',   'MV Sabang Breeze',    '16:00'),
  ('Boracay',  'Caluya',   'MV Semirara Pearl',   '07:00'),
  ('Caluya',   'Boracay',  'MV Semirara Pearl',   '14:00'),
  ('Caluya',   'Boracay',  'MV Antique Sunrise',  '06:30'),
  ('Boracay',  'Caluya',   'MV Antique Sunrise',  '12:00'),
  ('Caluya',   'Semirara', 'MB Panagatan Spirit', '06:00'),
  ('Semirara', 'Caluya',   'MB Panagatan Spirit', '07:30'),
  ('Caluya',   'Semirara', 'MB Sibato Cliffs',    '13:00'),
  ('Semirara', 'Caluya',   'MB Sibato Cliffs',    '16:00'),
  ('Caluya',   'Sibay',    'MB Sibay Voyager',    '09:00'),
  ('Sibay',    'Caluya',   'MB Sibay Voyager',    '11:00'),
  ('Sibay',    'Caluya',   'MB Liwagao Runner',   '06:30'),
  ('Caluya',   'Sibay',    'MB Liwagao Runner',   '15:30')
) as x (origin, destination, boat, dep)
join app.ports o on o.name = x.origin
join app.ports d on d.name = x.destination
join app.routes r on r.origin_port_id = o.id and r.destination_port_id = d.id
join app.boats b on b.name = x.boat
on conflict do nothing;

select app.generate_trips(30);
