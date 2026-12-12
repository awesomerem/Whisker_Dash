-- OPTIONAL TEMPLATE. Creates the first Platform Admin without SSH. Edit the three values on the SET lines, then import.
-- 1) Make a password hash (bcrypt) on any PHP machine:   php -r "echo password_hash('YourStrongPassword1', PASSWORD_DEFAULT);"
--    (it looks like $2y$10$....). Never put a plain password below.
-- 2) Display name: 3-20 characters.   3) Run this ONCE.
SET @admin_email = 'you@example.com';
SET @admin_name  = 'AdminMia';
SET @admin_hash  = 'PASTE_THE_HASH_HERE';

INSERT INTO `tenants` (`name`, `status`, `coin_balance`, `created_at`) VALUES (@admin_name, 'active', 0, UTC_TIMESTAMP());
SET @tid = LAST_INSERT_ID();
INSERT INTO `users` (`tenant_id`, `email`, `password_hash`, `display_name`, `role`, `status`, `email_verified_at`, `age_confirmed_at`, `created_at`)
VALUES (@tid, LOWER(@admin_email), @admin_hash, @admin_name, 'platform_admin', 'active', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP());
INSERT INTO `subscriptions` (`tenant_id`, `plan_key`, `is_trial`, `started_at`, `expires_at`, `updated_at`)
VALUES (@tid, 'premium', 0, UTC_TIMESTAMP(), DATE_ADD(UTC_TIMESTAMP(), INTERVAL 3650 DAY), UTC_TIMESTAMP());
