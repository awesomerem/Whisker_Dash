# 🐾 Whisker Dash — SaaS endless runner (CodeIgniter 4, offline build)

A multi-tenant SaaS game for MCS 534. Players (= tenants) sign up with a unique email, get a **7-day free trial**,
extend access with prepaid **access cards**, climb **public leaderboards**, buy **skins** with Paw Coins, and chat
in a **global chat**. A **Platform Admin** console monitors every player, run, card and chat message.

* PHP 8.1+ (built and tested on 8.3) · CodeIgniter 4.7 (already included in `vendor/`, no Composer needed)
* Database: MySQL/MariaDB (XAMPP, Laragon, Hostinger) **or** SQLite (zero setup)
* No CDNs, fonts or external APIs — runs fully offline.

## 1. Run it locally

**Option A — SQLite (fastest, nothing to install but PHP)**
```bash
cp .env.example .env            # Windows: copy .env.example .env
# edit .env: comment out the MySQL block, un-comment the two SQLite lines, set a CARD_CODE_PEPPER
php spark migrate
php spark db:seed DatabaseSeeder      # skins + demo players, runs, chat and sample access cards
php spark serve                       # http://localhost:8080
```

**Option B — XAMPP / Laragon + MySQL**
1. Start Apache + MySQL. In phpMyAdmin create a database `whiskerdash` (utf8mb4_unicode_ci).
2. `copy .env.example .env`, set `CARD_CODE_PEPPER`, keep the MySQL block (adjust username/password).
3. Same three `php spark …` commands as above. (`php spark serve` works with XAMPP's PHP too.)

Need only the real catalogue and no demo data? Run `php spark db:seed SkinSeeder` instead of `DatabaseSeeder`,
then `php spark wd:make-admin you@example.com "StrongPass123"`.

### Demo accounts (from `DemoSeeder`)
| Email | Password | State |
|---|---|---|
| admin@whiskerdash.test | `Admin#12345` | Platform Admin → `/admin` |
| free@whiskerdash.test | `Demo#12345` | Free plan (5 runs/day, read-only chat) |
| regular@whiskerdash.test | `Demo#12345` | Regular, 150 Paw Coins |
| premium@whiskerdash.test | `Demo#12345` | Premium (all skins, PRO badge) |
| trial@whiskerdash.test | `Demo#12345` | Inside the 7-day free trial |
| grace@whiskerdash.test | `Demo#12345` | Paid time ended, inside the 72 h grace period |

Sample **access-card codes** are written to `writable/demo_cards.txt`. Generate more in **Admin → Access cards**
(codes are shown once; only an HMAC hash is stored). **Delete the demo accounts before any real deployment.**

## 2. What the app does
**Player:** register/login (unique email) · Dashboard with **Play** button, stats, leaderboards and **Twitch-style global chat** ·
Game (jump with Space/↑/tap; speed and obstacle density rise with time; +1 per cleared obstacle; survival time recorded) ·
Profile (live subscription countdown, redeem cards, invoices, coin history, run history, data export, delete account) ·
Shop (skins) · Full rankings (Regular/Premium).

**Admin:** overview KPIs · players (search, plan, suspend) · every run (review flagged runs) · chat moderation (delete any message,
mute/ban, reports, audit log) · access-card batches (generate/void/print) · skin catalog · system health and logs.

### Business rules (single source of truth: `app/Config/Plans.php`)
| | Free | Regular ₱49 / 30 d | Premium ₱99 / 30 d |
|---|---|---|---|
| Runs | 5 per day | unlimited | unlimited |
| League | Free | Paid | Paid |
| Rankings / own rank | top 10 only | full + own rank | full + own rank |
| Chat | read only | post | post + PRO badge |
| Skins | default only | buy, and use bought skins | use **all** skins (not owned) |

* Trial = 168 h of Regular benefits, then straight to Free. Paid expiry has a 72 h grace period.
* A card adds 720 h. Same-plan cards stack; Premium card on Regular starts Premium and pauses the Regular rest; Regular card on Premium is queued.
* Bought skins are owned forever; which skins you can *use* depends only on the current plan.
* Time is stored in UTC and always checked on the server; display and the daily run reset use Asia/Manila.

### Security / SaaS design notes
* **Tenant isolation:** every tenant-owned model extends `TenantModel`, which adds `WHERE tenant_id = <you>` to every query and blocks cross-tenant writes. Cross-tenant data is exposed only through the leaderboard view and chat.
* **Anti-cheat:** the browser records inputs; the server re-plays them with the same deterministic simulation (`public/assets/js/sim.js` ↔ `app/Libraries/RunSimulator.php`) and trusts only its own result. Unverifiable runs are never ranked.
* CSRF on every form and API call, escaped output, rate limits on login/sign-up/redeem/chat/runs, hashed passwords and card codes.

## 3. Test it
```bash
php spark wd:selfcheck       # 38 rule checks on a throw-away in-memory DB (does not touch your data)
```
`wd:selfcheck` replaces PHPUnit (which could not be installed in the build environment). The HTTP smoke test
used during the build is in `tools/smoke_test.py` (needs Python `requests`, a running server, and the demo data).

## 4. Maintenance commands
| Command | Purpose |
|---|---|
| `php spark wd:maintenance` | write pending plan transitions, purge chat older than 30 days, tidy stale rows (run hourly via cron) |
| `php spark wd:backup` | SQLite file copy / `mysqldump` / JSON dump into `writable/backups/` |
| `php spark wd:make-admin <email> <password> [name]` | create or promote a Platform Admin |

## 5. Deploying to Hostinger yourself (when you are ready)
1. Create a MySQL database + user in hPanel → note host, name, user, password.
2. Upload the project (zip → File Manager → extract) to a folder **above** `public_html`, e.g. `/home/USER/whiskerdash/`.
3. Copy everything inside `whiskerdash/public/` into `public_html/` and edit `public_html/index.php`:
   `require FCPATH . '../whiskerdash/app/Config/Paths.php';`
   (or, if hPanel lets you set the domain's document root, point it straight at `whiskerdash/public`).
4. Create `/home/USER/whiskerdash/.env` from `.env.example`: `CI_ENVIRONMENT = production`, your `https://` base URL,
   the MySQL credentials, a **new** `CARD_CODE_PEPPER`. In `app/Config/App.php` set `forceGlobalSecureRequests = true` once SSL is active.
5. Run migrations (hPanel SSH, or temporarily import the schema locally and upload via phpMyAdmin):
   `php spark migrate` then `php spark wd:make-admin …` (skip the demo seed; run `php spark db:seed SkinSeeder`).
6. hPanel → Cron Jobs → hourly: `php /home/USER/whiskerdash/spark wd:maintenance`.
7. Make sure `writable/` is writable and **not** inside `public_html`.

## 6. Known limits / honest notes
* Authentication is a small custom session login (not CodeIgniter Shield); plans live in `Plans.php`, not a database table.
* The FR-02 "Tenant User" role is not implemented — there are two roles (Platform Admin, player/tenant admin). Confirm with your instructor.
* Chat uses 3-second polling (shared hosting cannot keep WebSockets open). Game streaming is on hold.
* Access cards are prototype codes; no payment gateway is wired in.
* The brief says "no paid cloud subscription" — get your instructor's written OK that your existing Hostinger plan is acceptable.
