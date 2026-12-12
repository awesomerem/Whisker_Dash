Whisker Dash — database files (MySQL 5.7+ / MariaDB 10.3+)

01_schema.sql                      REQUIRED. All tables + the leaderboard view. No data.
02_optional_default_skins.sql      The 7-skin catalog (the default skin "ginger" must exist for the game to work).
03_optional_first_admin_TEMPLATE.sql  Create the first admin from phpMyAdmin (edit email/name/hash first).

How to import (phpMyAdmin / Hostinger hPanel):
 1. Create an empty database, collation utf8mb4_unicode_ci. Note the db name, user and password.
 2. Select it -> Import -> choose 01_schema.sql -> Go.  Then 02_..., then (edited) 03_...
 3. Put the same db name/user/password in the app's .env (database.default.*, DBDriver = MySQLi).
 4. Log in at /login with the admin you created.

Because 01_schema.sql already records the migration, you do NOT need to run "php spark migrate" afterwards.
Re-importing 01_schema.sql into a database that already has data is safe (it only creates what is missing), but it re-creates the leaderboard view.
