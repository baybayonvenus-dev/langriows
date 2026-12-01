-- SakayCaluya: 003 scheduled jobs (Supabase only: needs pg_cron)
-- Vercel Hobby cron runs once a day, so timed jobs run inside Postgres instead.
-- pg_cron times are UTC. Manila = UTC+8.

create extension if not exists pg_cron;

select cron.schedule('sc-expire-holds',       '* * * * *',  $$select app.expire_holds()$$);
select cron.schedule('sc-generate-trips',     '10 16 * * *', $$select app.generate_trips(30)$$);     -- 00:10 Manila
select cron.schedule('sc-close-overdue',      '5 * * * *',   $$select app.close_overdue_trips()$$);
select cron.schedule('sc-cleanup',            '30 19 * * *', $$
  delete from app.php_sessions where expires_at < now();
  delete from app.auth_attempts where created_at < now() - interval '7 days';
$$);  -- 03:30 Manila

-- Phase 7 (notifications): uncomment after the /cron/notifications endpoint exists.
-- Store the secret in Vault first:
--   select vault.create_secret('<same value as CRON_SECRET in Vercel>', 'cron_secret');
--
-- create extension if not exists pg_net;
-- select cron.schedule('sc-send-notifications', '* * * * *', $$
--   select net.http_post(
--     url     := 'https://YOUR-APP.vercel.app/cron/notifications',
--     headers := jsonb_build_object('Authorization', 'Bearer ' ||
--                (select decrypted_secret from vault.decrypted_secrets where name = 'cron_secret'))
--   )
-- $$);
