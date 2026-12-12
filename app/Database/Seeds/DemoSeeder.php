<?php

namespace App\Database\Seeds;

use App\Libraries\CardService;
use App\Libraries\Clock;
use App\Libraries\SubscriptionService;
use CodeIgniter\Database\Seeder;

/**
 * Dummy data for the demo (no real personal data). Creates:
 *   admin@whiskerdash.test    Platform Admin                 password Admin#12345
 *   free@ / regular@ / premium@ / trial@ / grace@ whiskerdash.test   password Demo#12345
 *   plus ~14 leaderboard players, recent runs, chat messages and sample access cards.
 */
class DemoSeeder extends Seeder
{
    private const DEMO_PASSWORD  = 'Demo#12345';
    private const ADMIN_PASSWORD = 'Admin#12345';

    public function run(): void
    {
        $db   = $this->db;
        $now  = Clock::now();
        $subs = new SubscriptionService();
        mt_srand(20261202);

        if ($db->table('users')->where('email', 'admin@whiskerdash.test')->countAllResults() > 0) {
            echo "Demo data already present — skipping.\n";

            return;
        }
        $defaultSkin = (int) $db->table('skins')->where('is_default', 1)->get()->getRow('id');
        $skinIds     = array_map('intval', array_column($db->table('skins')->select('id')->orderBy('id')->get()->getResultArray(), 'id'));

        $make = function (string $email, string $name, string $role, string $password) use ($db, $now, $defaultSkin): array {
            $db->table('tenants')->insert(['name' => $name, 'status' => 'active', 'coin_balance' => 0, 'equipped_skin_id' => $defaultSkin, 'created_at' => gmdate('Y-m-d H:i:s', $now - random_int(2, 30) * 86400)]);
            $tid = (int) $db->insertID();
            $db->table('users')->insert([
                'tenant_id' => $tid, 'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'display_name' => $name,
                'role' => $role, 'status' => 'active', 'email_verified_at' => gmdate('Y-m-d H:i:s', $now), 'age_confirmed_at' => gmdate('Y-m-d H:i:s', $now),
                'created_at' => gmdate('Y-m-d H:i:s', $now - random_int(2, 30) * 86400),
            ]);

            return [$tid, (int) $db->insertID()];
        };

        // ---- operator + five named demo players, one per plan state ----
        [$adminTid]                 = $make('admin@whiskerdash.test', 'Moderator Mia', 'platform_admin', self::ADMIN_PASSWORD);
        $subs->grant($adminTid, 'premium', $now + 3650 * 86400);

        [$freeTid, $freeUid]        = $make('free@whiskerdash.test', 'FreePaws', 'tenant_admin', self::DEMO_PASSWORD);
        $subs->grant($freeTid, 'free', $now);
        $db->table('subscriptions')->where('tenant_id', $freeTid)->update(['plan_key' => 'free', 'expires_at' => null, 'started_at' => null]);

        [$regTid, $regUid]          = $make('regular@whiskerdash.test', 'RegularRuby', 'tenant_admin', self::DEMO_PASSWORD);
        $subs->grant($regTid, 'regular', $now + 20 * 86400 + 5 * 3600);
        $db->table('tenants')->where('id', $regTid)->update(['coin_balance' => 150]);
        $db->table('coin_ledger')->insert(['tenant_id' => $regTid, 'type' => 'card', 'amount' => 150, 'balance_after' => 150, 'ref' => 'Demo starter coins', 'created_at' => gmdate('Y-m-d H:i:s', $now)]);

        [$premTid, $premUid]        = $make('premium@whiskerdash.test', 'PremiumPounce', 'tenant_admin', self::DEMO_PASSWORD);
        $subs->grant($premTid, 'premium', $now + 25 * 86400);

        [$trialTid, $trialUid]      = $make('trial@whiskerdash.test', 'TrialTabby', 'tenant_admin', self::DEMO_PASSWORD);
        $subs->grant($trialTid, 'regular', $now + 5 * 86400);
        $db->table('subscriptions')->where('tenant_id', $trialTid)->update(['is_trial' => 1]);

        [$graceTid, $graceUid]      = $make('grace@whiskerdash.test', 'GraceGinger', 'tenant_admin', self::DEMO_PASSWORD);
        $subs->grant($graceTid, 'regular', $now - 30 * 3600);   // expired 30h ago -> inside the 72h grace window

        // a skin the Regular demo player already owns
        $db->table('user_skins')->insert(['tenant_id' => $regTid, 'skin_id' => $skinIds[1], 'price_paid' => 40, 'purchased_at' => gmdate('Y-m-d H:i:s', $now - 86400)]);

        // ---- leaderboard players ----
        $names = ['MochiMeow', 'NekoNinja', 'SirPounce', 'BiscuitPaws', 'LunaLeap', 'TunaTornado', 'PixelPurr', 'WhiskerWolf',
            'CaptainKibble', 'MangoMeowth', 'SushiStripe', 'ToastyTail', 'ClawdiaJump', 'OreoOrbit', ];
        $players = [[$freeTid, $freeUid, 'free'], [$regTid, $regUid, 'regular'], [$premTid, $premUid, 'premium'], [$trialTid, $trialUid, 'regular'], [$graceTid, $graceUid, 'regular']];
        foreach ($names as $i => $n) {
            [$tid, $uid] = $make(strtolower($n) . '@demo.whiskerdash.test', $n, 'tenant_admin', self::DEMO_PASSWORD);
            $plan        = ($i % 4 === 0) ? 'free' : (($i % 4 === 3) ? 'premium' : 'regular');
            $subs->grant($tid, $plan === 'free' ? 'free' : $plan, $now + 15 * 86400);
            if ($plan === 'free') {
                $db->table('subscriptions')->where('tenant_id', $tid)->update(['plan_key' => 'free', 'expires_at' => null]);
            }
            $players[] = [$tid, $uid, $plan];
        }

        $seasonId = (int) $db->table('seasons')->where('status', 'active')->get()->getRow('id');
        foreach ($players as [$tid, $uid, $plan]) {
            $n = random_int(4, 14);
            for ($k = 0; $k < $n; $k++) {
                $score  = (int) max(0, round(abs(mt_rand(0, 1000) / 1000 + mt_rand(0, 1000) / 1000 + mt_rand(0, 1000) / 1000 - 1.1) * 38));
                $ms     = (int) ($score * random_int(1900, 2600) + random_int(1500, 4000));
                $start  = $now - random_int(0, 13 * 86400) - random_int(0, 80000);
                $dogs = $score > 20 ? random_int(0, intdiv($score, 14)) : 0;
                $db->table('runs')->insert([
                    'sim_version' => 2, 'season_id' => $seasonId, 'dogs_dodged' => $dogs, 'near_misses' => random_int(0, intdiv($score, 6) + 1), 'max_streak' => random_int(0, $score),
                    'tenant_id' => $tid, 'user_id' => $uid, 'token' => bin2hex(random_bytes(16)), 'seed' => random_int(1, 2147483646),
                    'status' => 'finished', 'validation_status' => 'valid', 'validation_note' => null,
                    'plan_at_time' => $plan, 'league' => $plan === 'free' ? 'free' : 'paid', 'ranked' => 1,
                    'skin_id' => $defaultSkin, 'score' => $score, 'duration_ms' => $ms, 'max_speed' => min(900, 360 + intdiv($ms, 1000) * 12),
                    'obstacles_spawned' => $score + 1, 'death_cause' => ['crate', 'cone', 'bush', 'tall'][random_int(0, 3)],
                    'input_log' => null, 'client_info' => 'seed data', 'started_at' => gmdate('Y-m-d H:i:s', $start), 'ended_at' => gmdate('Y-m-d H:i:s', $start + intdiv($ms, 1000)),
                ]);
            }
        }
        // one flagged run so the admin review queue is not empty
        $db->table('runs')->insert([
            'sim_version' => 2, 'season_id' => $seasonId,
            'tenant_id' => $players[6][0], 'user_id' => $players[6][1], 'token' => bin2hex(random_bytes(16)), 'seed' => 4242, 'status' => 'finished',
            'validation_status' => 'flagged', 'validation_note' => 'claim mismatch (client 480/62000, server 31/9100)', 'plan_at_time' => 'regular', 'league' => 'paid',
            'ranked' => 0, 'skin_id' => $defaultSkin, 'score' => 31, 'duration_ms' => 75833, 'max_speed' => 900, 'obstacles_spawned' => 32,
            'death_cause' => 'tall', 'input_log' => '[]', 'client_info' => 'seed data', 'started_at' => gmdate('Y-m-d H:i:s', $now - 3600), 'ended_at' => gmdate('Y-m-d H:i:s', $now - 3500),
        ]);

        // ---- chat ----
        $lines = ['hey everyone!', 'anyone beat 150 yet?', 'that tall crate at 30s is brutal', 'just got the Midnight skin 😺', 'hold the jump for the double crates',
            'gg Luna', 'new personal best: 87!', 'is premium worth it?', 'all skins unlocked, yes', 'speed at 60s is wild', ];
        $t = $now - 3600;
        foreach ($lines as $k => $line) {
            [$tid, $uid, $plan] = $players[5 + ($k % 8)];
            if ($plan === 'free') {
                [$tid, $uid, $plan] = $players[6];
            }
            $user = $db->table('users')->where('id', $uid)->get()->getRowArray();
            $db->table('chat_messages')->insert(['tenant_id' => $tid, 'user_id' => $uid, 'display_name' => $user['display_name'], 'badge' => $plan === 'premium' ? 'PRO' : null,
                'body' => $line, 'hidden' => 0, 'created_at' => gmdate('Y-m-d H:i:s', $t += 240), ]);
        }

        // ---- sample access cards (plain codes written once to writable/demo_cards.txt) ----
        $cards = new CardService();
        $out   = "Whisker Dash — sample access cards (demo only). Each code works once.\n\n";
        foreach (['regular_30' => 3, 'premium_30' => 3, 'coins_100' => 2, 'coins_250' => 2, 'coins_500' => 1] as $type => $qty) {
            $batch = $cards->generateBatch($type, $qty, $adminTid);
            $out  .= config(\Config\Plans::class)->cardTypes[$type]['label'] . "\n  " . implode("\n  ", $batch['codes']) . "\n\n";
        }
        file_put_contents(WRITEPATH . 'demo_cards.txt', $out);

        echo "Demo data created.\n  Admin:   admin@whiskerdash.test / " . self::ADMIN_PASSWORD . "\n  Players: free@ regular@ premium@ trial@ grace@ whiskerdash.test / " . self::DEMO_PASSWORD
            . "\n  Sample access-card codes: writable/demo_cards.txt\n";
    }
}
