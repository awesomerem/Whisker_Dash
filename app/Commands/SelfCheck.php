<?php

namespace App\Commands;

use App\Libraries\Auth;
use App\Libraries\CardService;
use App\Libraries\ChatService;
use App\Libraries\Clock;
use App\Libraries\CoinService;
use App\Libraries\LeaderboardService;
use App\Libraries\RunService;
use App\Libraries\RunSimulator;
use App\Libraries\SkinService;
use App\Libraries\SubscriptionService;
use App\Libraries\TenantContext;
use App\Models\CoinLedgerModel;
use App\Models\InvoiceModel;
use App\Models\PaymentModel;
use App\Models\RunModel;
use App\Models\UserModel;
use App\Models\UserSkinModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

/**
 * php spark wd:selfcheck
 *
 * Runs the project's rule checks against a throw-away in-memory SQLite database
 * (your real data is never touched). Covers sign-up rules, trial and access-card
 * timelines, entitlements, tenant isolation, anti-cheat replay, skins, chat and
 * leaderboards. Exit code 1 if any check fails.
 */
class SelfCheck extends BaseCommand
{
    protected $group       = 'Whisker Dash';
    protected $name        = 'wd:selfcheck';
    protected $description = 'Run the built-in rule checks against a temporary in-memory database.';

    private int $pass     = 0;
    private array $failed = [];
    private int $seq      = 0;
    private SubscriptionService $subs;
    private CardService $cards;

    public function run(array $params)
    {
        // never touch the real database: swap the default group for an in-memory SQLite DB
        $cfg          = config(Database::class);
        $cfg->default = array_merge($cfg->default, ['DBDriver' => 'SQLite3', 'database' => ':memory:', 'DBDebug' => true, 'foreignKeys' => false]);
        putenv('CARD_CODE_PEPPER=selfcheck-pepper-0123456789');
        $_SERVER['CARD_CODE_PEPPER'] = 'selfcheck-pepper-0123456789';
        $_ENV['CARD_CODE_PEPPER']    = 'selfcheck-pepper-0123456789';

        service('migrations')->latest();
        Database::seeder()->call('SkinSeeder');

        $this->subs  = new SubscriptionService();
        $this->cards = new CardService();

        CLI::write('Whisker Dash self-check (in-memory database)', 'yellow');
        CLI::newLine();

        foreach ($this->checks() as $group => $list) {
            CLI::write($group, 'light_cyan');
            foreach ($list as $name => $fn) {
                Clock::freeze(1_790_000_000 + $this->seq * 7);   // fixed, distinct start time per check
                TenantContext::set(null);

                try {
                    $fn();
                    $this->pass++;
                    CLI::write('  ✔ ' . $name, 'green');
                } catch (\Throwable $e) {
                    $this->failed[] = $name . ' — ' . $e->getMessage();
                    CLI::write('  ✘ ' . $name, 'red');
                    CLI::write('      ' . $e->getMessage() . '  (' . basename($e->getFile()) . ':' . $e->getLine() . ')', 'red');
                } finally {
                    Clock::reset();
                    TenantContext::set(null);
                }
            }
            CLI::newLine();
        }

        $total = $this->pass + count($this->failed);
        if ($this->failed === []) {
            CLI::write("All {$total} checks passed.", 'green');

            return EXIT_SUCCESS;
        }
        CLI::write(count($this->failed) . " of {$total} checks FAILED.", 'red');

        return EXIT_ERROR;
    }

    // ------------------------------------------------------------------ helpers

    private function ok(bool $cond, string $msg): void
    {
        if (! $cond) {
            throw new \RuntimeException($msg);
        }
    }

    private function eq(mixed $actual, mixed $expected, string $msg): void
    {
        if ($actual !== $expected) {
            throw new \RuntimeException($msg . ' — expected ' . json_encode($expected) . ', got ' . json_encode($actual));
        }
    }

    /** Register a new player (starts on the 7-day trial). */
    private function player(string $tag = 'p'): array
    {
        $n   = ++$this->seq;
        $res = (new Auth())->register("{$tag}{$n}@check.test", "{$tag}Cat{$n}", 'Passw0rd' . $n, true, true);
        $this->ok($res['ok'], 'could not register test player: ' . json_encode($res['errors'] ?? []));
        $user = $res['user'];
        TenantContext::set((int) $user['tenant_id']);

        return $user;
    }

    /** A player forced onto the Free plan (trial removed). */
    private function freePlayer(): array
    {
        $u = $this->player('free');
        db_connect()->table('subscriptions')->where('tenant_id', $u['tenant_id'])->update(['plan_key' => 'free', 'is_trial' => 0, 'expires_at' => null]);

        return $u;
    }

    private function redeemType(array $user, string $type, ?int $expiresAt = null): array
    {
        $code = $this->cards->generateBatch($type, 1, 1, $expiresAt)['codes'][0];

        return $this->cards->redeem($user, $code);
    }

    private function state(array $user): array
    {
        return $this->subs->current((int) $user['tenant_id']);
    }

    private function fakeRun(int $tid, int $uid, int $score, string $league = 'paid', string $validation = 'valid'): int
    {
        return (int) RunModel::forTenant($tid)->insert([
            'user_id' => $uid, 'token' => bin2hex(random_bytes(16)), 'seed' => random_int(1, 99999), 'status' => 'finished',
            'validation_status' => $validation, 'plan_at_time' => $league === 'free' ? 'free' : 'regular', 'league' => $league,
            'ranked' => $validation === 'valid' ? 1 : 0, 'sim_version' => 2, 'season_id' => (new \App\Libraries\SeasonService())->activeId(), 'dogs_dodged' => intdiv($score, 10), 'score' => $score, 'duration_ms' => $score * 2000, 'started_at' => wd_dt(), 'ended_at' => wd_dt(),
        ]);
    }

    /** Leaderboard checks start from an empty board (checks share one in-memory database). */
    private function clearRuns(): void
    {
        db_connect()->table('runs')->emptyTable();
    }

    private function golden(int $seed): array
    {
        foreach (json_decode(file_get_contents(ROOTPATH . 'tests/_support/golden_runs.json'), true) as $g) {
            if ($g['seed'] === $seed) {
                return $g;
            }
        }

        throw new \RuntimeException("golden run {$seed} not found");
    }

    /** Start a run for $user and force its seed (so a recorded golden input log can be replayed). */
    private function startRunWithSeed(array $user, int $seed): array
    {
        $s = (new RunService())->start($user, 'selfcheck');
        $this->ok($s['ok'], 'run did not start');
        RunModel::forTenant((int) $user['tenant_id'])->update($s['run']['id'], ['seed' => $seed]);

        return $s['run'];
    }

    // ------------------------------------------------------------------ the checks

    /** @return array<string,array<string,callable>> */
    private function checks(): array
    {
        return [
            'Accounts and identity' => [
                'Email must be unique (case-insensitive)' => function () {
                    $a = new Auth();
                    $this->ok($a->register('dup@check.test', 'DupOne', 'Passw0rd1', true, true)['ok'], 'first registration failed');
                    $r = $a->register('DUP@Check.Test', 'DupTwo', 'Passw0rd1', true, true);
                    $this->ok(! $r['ok'] && isset($r['errors']['email']), 'duplicate email was accepted');
                },
                'Weak passwords are rejected' => function () {
                    foreach (['short1', 'onlyletters', '12345678', str_repeat('a1', 40)] as $pw) {
                        $r = (new Auth())->register('w' . ++$this->seq . '@check.test', 'Weak' . $this->seq, $pw, true, true);
                        $this->ok(! $r['ok'] && isset($r['errors']['password']), "password '{$pw}' was accepted");
                    }
                },
                'Display names are unique and reserved names are blocked' => function () {
                    $a = new Auth();
                    $a->register('n1@check.test', 'Whiskers', 'Passw0rd1', true, true);
                    $r = $a->register('n2@check.test', 'whiskers', 'Passw0rd1', true, true);
                    $this->ok(isset($r['errors']['display_name']), 'duplicate display name accepted');
                    $r = $a->register('n3@check.test', 'Admin', 'Passw0rd1', true, true);
                    $this->ok(isset($r['errors']['display_name']), 'reserved name accepted');
                },
                'Age confirmation and terms are required' => function () {
                    $r = (new Auth())->register('age@check.test', 'AgeCat', 'Passw0rd1', false, false);
                    $this->ok(isset($r['errors']['age'], $r['errors']['terms']), 'sign-up without age/terms accepted');
                },
                'Wrong password and unknown email give the same error' => function () {
                    $u = $this->player();
                    $a = (new Auth())->attempt($u['email'], 'WrongPass1');
                    $b = (new Auth())->attempt('nobody@check.test', 'WrongPass1');
                    $this->ok(! $a['ok'] && ! $b['ok'] && $a['error'] === $b['error'], 'login errors leak whether the email exists');
                    $c = (new Auth())->attempt($u['email'], 'Passw0rd' . $this->seq);
                    $this->ok($c['ok'], 'correct password rejected');
                },
            ],

            'Trial, access cards and the clock' => [
                'New registration starts a 168-hour trial with Regular benefits' => function () {
                    $s = $this->state($this->player());
                    $this->eq($s['status'], 'trialing', 'status');
                    $this->eq($s['plan'], 'regular', 'plan');
                    $this->eq($s['remaining'], 168 * 3600, 'remaining seconds');
                },
                'Trial ends on the dot and drops straight to Free (no grace)' => function () {
                    $u = $this->player();
                    Clock::advance(168 * 3600 - 1);
                    $this->eq($this->state($u)['status'], 'trialing', 'one second before the end');
                    Clock::advance(2);
                    $s = $this->state($u);
                    $this->eq($s['status'], 'free', 'status after trial');
                    $this->eq($s['plan'], 'free', 'plan after trial');
                },
                'A plan card activates 720 hours and creates an invoice + payment' => function () {
                    $u = $this->freePlayer();
                    $r = $this->redeemType($u, 'regular_30');
                    $this->ok($r['ok'], 'redeem failed: ' . ($r['error'] ?? ''));
                    $s = $this->state($u);
                    $this->eq([$s['status'], $s['plan'], $s['remaining']], ['active', 'regular', 720 * 3600], 'state after redeem');
                    $inv = InvoiceModel::forTenant((int) $u['tenant_id'])->findAll();
                    $pay = PaymentModel::forTenant((int) $u['tenant_id'])->findAll();
                    $this->eq([count($inv), count($pay), $pay[0]['method']], [1, 1, 'Access Card'], 'invoice/payment');
                    $this->eq((float) $inv[0]['amount'], 49.0, 'invoice amount');
                },
                'A card works once only (even for a different player)' => function () {
                    $u1   = $this->freePlayer();
                    $u2   = $this->freePlayer();
                    $code = $this->cards->generateBatch('regular_30', 1, 1)['codes'][0];
                    $this->ok($this->cards->redeem($u1, $code)['ok'], 'first redeem failed');
                    $this->ok(! $this->cards->redeem($u2, $code)['ok'], 'second redeem succeeded');
                    $this->ok(! $this->cards->redeem($u1, strtolower(str_replace('-', ' ', $code)))['ok'], 'reformatted code reused');
                },
                'Plain codes are never stored (HMAC hash only)' => function () {
                    $code = $this->cards->generateBatch('coins_100', 1, 1)['codes'][0];
                    $raw  = json_encode(db_connect()->table('access_cards')->get()->getResultArray());
                    $this->ok(! str_contains($raw, $code) && ! str_contains($raw, str_replace('-', '', $code)), 'plain code found in database');
                    $row = db_connect()->table('access_cards')->where('code_hash', $this->cards->hash($code))->get()->getRowArray();
                    $this->ok($row !== null && strlen($row['code_hash']) === 64, 'hash lookup failed');
                },
                'Same-plan cards stack onto the existing expiry (2 cards = 1,440 hours)' => function () {
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'regular_30');
                    Clock::advance(5 * 3600);                       // redeem the second card 5 hours later
                    $this->redeemType($u, 'regular_30');
                    $this->eq($this->state($u)['remaining'], 1440 * 3600 - 5 * 3600, 'remaining after stacking');
                },
                'Clock jump: +721h -> grace (benefits kept), +793h -> Free' => function () {
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'regular_30');
                    Clock::advance(721 * 3600);
                    $s = $this->state($u);
                    $this->eq([$s['status'], $s['plan']], ['grace', 'regular'], 'inside grace');
                    Clock::advance(72 * 3600);
                    $s = $this->state($u);
                    $this->eq([$s['status'], $s['plan']], ['free', 'free'], 'after grace');
                },
                'Premium card on Regular: Premium starts now, Regular time is paused and resumes' => function () {
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'regular_30');
                    Clock::advance(240 * 3600);                      // 480h of Regular left
                    $this->redeemType($u, 'premium_30');
                    $s = $this->state($u);
                    $this->eq([$s['plan'], $s['remaining'], $s['banked_seconds']], ['premium', 720 * 3600, 480 * 3600], 'right after upgrade');
                    Clock::advance(721 * 3600);                      // Premium over
                    $s = $this->state($u);
                    $this->eq([$s['plan'], $s['status']], ['regular', 'active'], 'back on Regular');
                    $this->eq($s['remaining'], 479 * 3600, 'paused Regular time resumed');
                },
                'Regular card on Premium is queued until Premium ends' => function () {
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'premium_30');
                    $this->redeemType($u, 'regular_30');
                    $s = $this->state($u);
                    $this->eq([$s['plan'], $s['queued_hours']], ['premium', 720], 'queued');
                    Clock::advance(721 * 3600);
                    $s = $this->state($u);
                    $this->eq([$s['plan'], $s['status'], $s['remaining']], ['regular', 'active', 719 * 3600], 'queued time started');
                },
                'Five failed redemptions lock the player out, even for a valid code' => function () {
                    $u = $this->freePlayer();
                    for ($i = 0; $i < 5; $i++) {
                        $this->ok(! $this->cards->redeem($u, 'ABCD-EFGH-JKM' . $i)['ok'], 'bad code accepted');
                    }
                    $good = $this->cards->generateBatch('regular_30', 1, 1)['codes'][0];
                    $r    = $this->cards->redeem($u, $good);
                    $this->ok(! $r['ok'] && str_contains($r['error'], 'Too many'), 'lockout not applied');
                    Clock::advance(3601);
                    $this->ok($this->cards->redeem($u, $good)['ok'], 'lockout did not expire after an hour');
                },
                'Expired and voided cards are refused' => function () {
                    $u    = $this->freePlayer();
                    $code = $this->cards->generateBatch('regular_30', 1, 1, Clock::now() + 60)['codes'][0];
                    Clock::advance(120);
                    $r = $this->cards->redeem($u, $code);
                    $this->ok(! $r['ok'] && str_contains($r['error'], 'expired'), 'expired card accepted');
                    $b = $this->cards->generateBatch('regular_30', 2, 1);
                    $this->eq($this->cards->voidBatch($b['batch_id']), 2, 'voided count');
                    $this->ok(! $this->cards->redeem($u, $b['codes'][0])['ok'], 'voided card accepted');
                },
                'Coin cards credit Paw Coins and write the ledger' => function () {
                    $u = $this->freePlayer();
                    $this->ok($this->redeemType($u, 'coins_250')['ok'], 'coin card failed');
                    $this->eq((new CoinService())->balance((int) $u['tenant_id']), 250, 'balance');
                    $led = CoinLedgerModel::forTenant((int) $u['tenant_id'])->findAll();
                    $this->eq([count($led), (int) $led[0]['amount'], (int) $led[0]['balance_after']], [1, 250, 250], 'ledger');
                },
            ],

            'Plan limits and entitlements' => [
                'Free plan: 5 runs per day, the 6th is refused, the limit resets the next day' => function () {
                    $u = $this->freePlayer();
                    $rs = new RunService();
                    for ($i = 1; $i <= 5; $i++) {
                        $this->ok($rs->start($u)['ok'], "run {$i} refused");
                    }
                    $r = $rs->start($u);
                    $this->ok(! $r['ok'] && $r['code'] === 'limit_reached', '6th run was allowed');
                    Clock::advance(86400);
                    $this->ok($rs->start($u)['ok'], 'limit did not reset next day');
                },
                'Regular and Premium: unlimited runs' => function () {
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'regular_30');
                    for ($i = 0; $i < 12; $i++) {
                        $this->ok((new RunService())->start($u)['ok'], 'paid run refused');
                    }
                },
                'Chat: Free is read-only, trial/paid can post' => function () {
                    $free = $this->freePlayer();
                    $r    = (new ChatService())->post($free, 'free', 'hello');
                    $this->ok(! $r['ok'], 'Free player could post');
                    $paid = $this->player();       // trial = Regular benefits
                    $this->ok((new ChatService())->post($paid, 'regular', 'hello')['ok'], 'trial player could not post');
                },
            ],

            'Tenant isolation (FR-03)' => [
                'Player A cannot read, change or delete Player B\'s rows' => function () {
                    $a = $this->player('A');
                    $b = $this->player('B');
                    $tb = (int) $b['tenant_id'];
                    $rb = $this->fakeRun($tb, (int) $b['id'], 50);
                    $this->redeemType($b, 'coins_100');
                    $ib = InvoiceModel::forTenant($tb)->first()['id'];
                    $lb = CoinLedgerModel::forTenant($tb)->first()['id'];
                    UserSkinModel::forTenant($tb)->insert(['skin_id' => 2, 'price_paid' => 40, 'purchased_at' => wd_dt()], false);
                    $sb = UserSkinModel::forTenant($tb)->first()['id'];

                    TenantContext::set((int) $a['tenant_id']);          // now acting as A
                    $this->eq((new RunModel())->find($rb), null, 'A can read B\'s run');
                    $this->eq((new InvoiceModel())->find($ib), null, 'A can read B\'s invoice');
                    $this->eq((new CoinLedgerModel())->find($lb), null, 'A can read B\'s ledger entry');
                    $this->eq((new UserSkinModel())->find($sb), null, 'A can read B\'s skins');
                    $this->eq(count((new RunModel())->findAll()), 0, 'A sees runs it does not own');

                    (new RunModel())->update($rb, ['score' => 9999]);
                    (new RunModel())->delete($rb);
                    $row = RunModel::forTenant($tb)->find($rb);
                    $this->ok($row !== null && (int) $row['score'] === 50, 'A changed or deleted B\'s run');
                },
                'Writing a row for another tenant is refused' => function () {
                    $a = $this->player('A');
                    $b = $this->player('B');
                    $threw = false;
                    try {
                        RunModel::forTenant((int) $a['tenant_id'])->insert(['tenant_id' => (int) $b['tenant_id'], 'user_id' => 1, 'token' => 'x', 'seed' => 1, 'plan_at_time' => 'free', 'league' => 'free', 'started_at' => wd_dt()]);
                    } catch (\LogicException) {
                        $threw = true;
                    }
                    $this->ok($threw, 'cross-tenant insert was not refused');
                },
                'A tenant model with no tenant in context fails loudly' => function () {
                    TenantContext::set(null);
                    $threw = false;

                    try {
                        (new RunModel())->findAll();
                    } catch (\LogicException) {
                        $threw = true;
                    }
                    $this->ok($threw, 'unscoped query ran silently');
                },
                'The leaderboard view exposes no email or account data' => function () {
                    $u = $this->player();
                    $this->fakeRun((int) $u['tenant_id'], (int) $u['id'], 10);
                    $cols = array_keys(db_connect()->table('v_board_best')->limit(1)->get()->getRowArray() ?? []);
                    sort($cols);
                    $this->eq($cols, ['best_dogs', 'best_duration_ms', 'best_score', 'display_name', 'last_played', 'league', 'season_id', 'tenant_id'], 'view columns');
                    $row  = (new LeaderboardService())->top('paid', 'score', 1)[0];
                    $keys = array_keys($row);
                    sort($keys);
                    $this->eq($keys, ['dogs', 'duration_ms', 'last_played', 'name', 'rank', 'score'], 'public row keys');
                },
            ],

            'Runs and anti-cheat' => [
                'An honest run (recorded inputs) replays identically and is ranked' => function () {
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'regular_30');
                    $g   = $this->golden(9004);
                    $run = $this->startRunWithSeed($u, 9004);
                    Clock::advance((int) ceil($g['result']['ticks'] / 120) + 2);
                    $f = (new RunService())->finish($u, $run['id'], ['token' => $run['token'], 'inputs' => $g['inputs'], 'score' => $g['result']['score'], 'ticks' => $g['result']['ticks']]);
                    $this->ok($f['ok'] && $f['result']['valid'], 'honest run was not accepted: ' . json_encode($f));
                    $this->eq($f['result']['score'], 255, 'server score');
                    $this->ok($f['result']['rank'] !== null, 'paid player got no rank');
                    $top = (new LeaderboardService())->top('paid', 'score', 5)[0];
                    $this->eq([$top['name'], $top['score']], [$u['display_name'], 255], 'leaderboard row');
                },
                'A tampered score is flagged and never ranked' => function () {
                    $this->clearRuns();
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'regular_30');
                    $g   = $this->golden(9004);
                    $run = $this->startRunWithSeed($u, 9004);
                    Clock::advance(200);
                    $f = (new RunService())->finish($u, $run['id'], ['token' => $run['token'], 'inputs' => $g['inputs'], 'score' => 5000, 'ticks' => $g['result']['ticks']]);
                    $this->ok($f['ok'] && ! $f['result']['valid'], 'tampered score accepted');
                    $this->eq($f['result']['score'], 255, 'server kept its own score');
                    $this->eq((new LeaderboardService())->count('paid', 'score'), 0, 'flagged run reached the board');
                    $row = RunModel::forTenant((int) $u['tenant_id'])->find($run['id']);
                    $this->eq([$row['validation_status'], (int) $row['ranked']], ['flagged', 0], 'stored status');
                },
                'A run replayed faster than real time is flagged' => function () {
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'regular_30');
                    $g   = $this->golden(9004);
                    $run = $this->startRunWithSeed($u, 9004);              // 134 s of play submitted instantly
                    $f   = (new RunService())->finish($u, $run['id'], ['token' => $run['token'], 'inputs' => $g['inputs'], 'score' => 255, 'ticks' => $g['result']['ticks']]);
                    $this->ok($f['ok'] && ! $f['result']['valid'], 'instant 134-second run accepted');
                },
                'Made-up inputs cannot fake a high score' => function () {
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'regular_30');
                    $run = $this->startRunWithSeed($u, 4242);
                    Clock::advance(120);
                    // claims a long run but sends no jumps: the replay dies at the first obstacle
                    $f = (new RunService())->finish($u, $run['id'], ['token' => $run['token'], 'inputs' => [], 'score' => 300, 'ticks' => 40000]);
                    $this->ok($f['ok'] && ! $f['result']['valid'] && $f['result']['score'] <= 1, 'fabricated run accepted');
                },
                'Wrong token, double submit and malformed logs are rejected' => function () {
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'regular_30');
                    $run = $this->startRunWithSeed($u, 12345);
                    $rs  = new RunService();
                    $this->ok(! $rs->finish($u, $run['id'], ['token' => 'nope', 'inputs' => [], 'score' => 0, 'ticks' => 377])['ok'], 'wrong token accepted');
                    $this->ok(! $rs->finish($u, $run['id'], ['token' => $run['token'], 'inputs' => [[10, 1], [5, 0]], 'score' => 0, 'ticks' => 377])['ok'], 'out-of-order inputs accepted');
                    $this->ok(! $rs->finish($u, $run['id'], ['token' => $run['token'], 'inputs' => [['a', 1]], 'score' => 0, 'ticks' => 377])['ok'], 'non-integer inputs accepted');
                    Clock::advance(10);
                    $this->ok($rs->finish($u, $run['id'], ['token' => $run['token'], 'inputs' => [], 'score' => 0, 'ticks' => 377])['ok'], 'honest zero run refused');
                    $this->ok(! $rs->finish($u, $run['id'], ['token' => $run['token'], 'inputs' => [], 'score' => 0, 'ticks' => 377])['ok'], 'double submit accepted');
                },
                'A player cannot finish someone else\'s run' => function () {
                    $a   = $this->player('A');
                    $run = (new RunService())->start($a)['run'];
                    $b   = $this->player('B');                              // context is now B
                    $r   = (new RunService())->finish($b, $run['id'], ['token' => $run['token'], 'inputs' => [], 'score' => 0, 'ticks' => 377]);
                    $this->ok(! $r['ok'], 'run of another tenant was finished');
                },
            ],

            'Game v2: version, power-ups, coin milestones, seasons, ghost, special skins' => [
                'An out-of-date game client is told to refresh' => function () {
                    $u = $this->player();
                    $r = (new RunService())->start($u, 'selfcheck', 1);
                    $this->ok(! $r['ok'] && ($r['code'] ?? '') === 'outdated', 'old client was allowed to start');
                    $this->ok((new RunService())->start($u, 'selfcheck', \App\Libraries\RunSimulator::VERSION)['ok'], 'current client refused');
                },
                'A run started under older rules is stored rejected, never ranked' => function () {
                    $this->clearRuns();
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'regular_30');
                    $g   = $this->golden(9004);
                    $run = $this->startRunWithSeed($u, 9004);
                    RunModel::forTenant((int) $u['tenant_id'])->update($run['id'], ['sim_version' => 1]);
                    Clock::advance(140);
                    $f = (new RunService())->finish($u, $run['id'], ['token' => $run['token'], 'inputs' => $g['inputs'], 'score' => 255, 'ticks' => $g['result']['ticks']]);
                    $this->ok($f['ok'] && ! $f['result']['valid'], 'stale-version run accepted');
                    $this->eq((new LeaderboardService())->count('paid', 'score'), 0, 'stale run reached the board');
                },
                'Every plan can buy power-ups; one of each is issued per run and consumed' => function () {
                    $ps = new \App\Libraries\PowerupService();
                    foreach (['free', 'premium'] as $plan) {
                        $u   = $this->freePlayer();
                        $tid = (int) $u['tenant_id'];
                        $this->redeemType($u, 'coins_250');
                        if ($plan === 'premium') {
                            $this->redeemType($u, 'premium_30');
                        }
                        $inv = $ps->inventory($tid);
                        $this->eq(array_column($inv, 'price_coins'), [10, 20], 'catalog prices');
                        $slow = (int) $inv[0]['id'];
                        $this->ok($ps->buy($tid, $slow)['ok'], "{$plan} could not buy Slow-Mo");
                        $this->ok($ps->buy($tid, (int) $inv[1]['id'])['ok'], "{$plan} could not buy Shield");
                        $this->eq((new CoinService())->balance($tid), 250 - 30, 'coins after buying');
                        $run = (new RunService())->start($u, 'selfcheck');
                        $this->ok($run['ok'], 'start failed');
                        $this->eq($run['run']['powerups'] ?? null, ['slow' => 1, 'shield' => 1], 'issued power-ups');
                        $left = array_column($ps->inventory($tid), 'qty');
                        $this->eq($left, [0, 0], 'quantities after the run started');
                        $this->ok(! $ps->buy($tid, 9999)['ok'], 'bought a power-up that does not exist');
                    }
                },
                'Power-ups: switched off means not issued; holding is capped at 9' => function () {
                    $ps  = new \App\Libraries\PowerupService();
                    $u   = $this->freePlayer();
                    $tid = (int) $u['tenant_id'];
                    $this->redeemType($u, 'coins_500');
                    $slow = (int) $ps->inventory($tid)[0]['id'];
                    for ($i = 0; $i < 9; $i++) {
                        $this->ok($ps->buy($tid, $slow)['ok'], "buy #{$i} failed");
                    }
                    $this->ok(! $ps->buy($tid, $slow)['ok'], 'bought a 10th');
                    $this->ok($ps->toggle($tid, $slow)['ok'], 'toggle failed');
                    $run = (new RunService())->start($u, 'selfcheck');
                    $this->eq($run['run']['powerups']['slow'] ?? null, 0, 'switched-off power-up was issued');
                    $this->eq((int) $ps->inventory($tid)[0]['qty'], 9, 'switched-off power-up was consumed');
                },
                'Coin milestones pay once per rung, from valid runs only (hidden economy)' => function () {
                    $this->clearRuns();
                    $u   = $this->player();
                    $tid = (int) $u['tenant_id'];
                    $ms  = new \App\Libraries\MilestoneService();
                    $this->eq([$ms->threshold(0), $ms->threshold(1), $ms->threshold(2), $ms->threshold(3), $ms->threshold(4), $ms->threshold(5)], [100, 500, 1000, 5000, 10000, 50000], 'thresholds');
                    $this->eq([$ms->coins(0), $ms->coins(1), $ms->coins(6), $ms->coins(7)], [1, 2, 20, 30], 'coin ladder');
                    $before = (new CoinService())->balance($tid);
                    $this->fakeRun($tid, (int) $u['id'], 60, 'paid', 'flagged');
                    $this->eq($ms->sync($tid)['coins'], 0, 'flagged run paid a milestone');
                    $rid = $this->fakeRun($tid, (int) $u['id'], 60);
                    $this->eq($ms->sync($tid, $rid)['coins'], 0, 'below the first rung');
                    $rid = $this->fakeRun($tid, (int) $u['id'], 50);                     // lifetime score 110 -> 100 rung
                    $this->eq($ms->sync($tid, $rid)['coins'], 1, 'first rung');
                    $this->eq($ms->sync($tid, $rid)['coins'], 0, 'paid twice');
                    $rid = $this->fakeRun($tid, (int) $u['id'], 400);                    // 510 -> 500 rung (+2) ; dogs 5+40+... -> 100 dogs? no
                    $this->eq($ms->sync($tid, $rid)['coins'], 2, 'second rung');
                    $this->eq((new CoinService())->balance($tid) - $before, 3, 'ledger total');
                    $this->eq(db_connect()->table('milestone_awards')->where('tenant_id', $tid)->countAllResults(), 2, 'award rows');
                },
                'Ending a season records the top 3, grants the skin, clears the boards' => function () {
                    $this->clearRuns();
                    db_connect()->table('season_awards')->emptyTable();
                    $ss   = new \App\Libraries\SeasonService();
                    $lb   = new LeaderboardService();
                    $ps   = [];
                    foreach ([90, 80, 70, 60] as $i => $sc) {
                        $ps[$i] = $this->player('S');
                        $this->fakeRun((int) $ps[$i]['tenant_id'], (int) $ps[$i]['id'], $sc);
                    }
                    $this->eq(count($ss->podium($ss->activeId())['paid']), 3, 'podium size');
                    $old  = $ss->activeId();
                    $skin = (int) db_connect()->table('skins')->where('slug', 'royal')->get()->getRow('id');
                    $res  = $ss->endAndStartNew(1, 'Season 2', $skin);
                    $this->ok($res['ok'], 'season did not end: ' . ($res['error'] ?? ''));
                    $this->ok($ss->activeId() !== $old, 'no new season');
                    $this->eq($lb->count('paid', 'score'), 0, 'board not cleared');
                    $this->eq(db_connect()->table('season_awards')->where('season_id', $old)->countAllResults(), 3, 'award rows');
                    $this->eq(count($ss->badgesFor((int) $ps[0]['tenant_id'])), 1, 'winner badge');
                    $this->eq(count($ss->badgesFor((int) $ps[3]['tenant_id'])), 0, '4th place got a badge');
                    $this->ok(in_array($skin, (new SkinService())->ownedIds((int) $ps[0]['tenant_id']), true), 'winner did not get the skin');
                    $this->ok(! in_array($skin, (new SkinService())->ownedIds((int) $ps[3]['tenant_id']), true), '4th place got the skin');
                },
                'The ghost is the best valid run of the current rules, and only that' => function () {
                    $this->clearRuns();
                    $u = $this->freePlayer();
                    $this->redeemType($u, 'regular_30');
                    $lb = new LeaderboardService();
                    $this->eq($lb->ghost((int) $u['tenant_id'], 'paid', 'me'), null, 'ghost with no runs');
                    $g   = $this->golden(9004);
                    $run = $this->startRunWithSeed($u, 9004);
                    Clock::advance(140);
                    $f = (new RunService())->finish($u, $run['id'], ['token' => $run['token'], 'inputs' => $g['inputs'], 'score' => 255, 'ticks' => $g['result']['ticks']]);
                    $this->ok($f['result']['valid'], 'golden run invalid');
                    $gh = $lb->ghost((int) $u['tenant_id'], 'paid', 'me');
                    $this->ok($gh !== null && $gh['score'] === 255, 'ghost missing');
                    $this->eq($lb->ghost((int) $u['tenant_id'], 'paid', 'top')['score'], 255, 'top ghost');
                    $this->eq($lb->ghost((int) $u['tenant_id'], 'free', 'top'), null, 'ghost crossed leagues');
                    RunModel::forTenant((int) $u['tenant_id'])->update($run['id'], ['sim_version' => 1]);
                    $this->eq($lb->ghost((int) $u['tenant_id'], 'paid', 'me'), null, 'legacy-rules run became a ghost');
                },
                'Special skins: 200 coins, Regular can buy, Free cannot, Premium wears them' => function () {
                    $ss = new SkinService();
                    foreach (['mateo', 'perseus', 'sniffer'] as $slug) {
                        $row = db_connect()->table('skins')->where('slug', $slug)->get()->getRowArray();
                        $this->ok($row !== null && (int) $row['price_coins'] === 200 && (int) $row['bulky'] === 1 && (int) $row['is_special'] === 1, "{$slug} misconfigured");
                    }
                    $mateo = (int) db_connect()->table('skins')->where('slug', 'mateo')->get()->getRow('id');
                    $f = $this->freePlayer();
                    $this->redeemType($f, 'coins_250');
                    $this->ok(! $ss->buy((int) $f['tenant_id'], 'free', $mateo)['ok'], 'Free bought a special skin');
                    $r = $this->freePlayer();
                    $this->redeemType($r, 'coins_250');
                    $this->redeemType($r, 'regular_30');
                    $this->ok($ss->buy((int) $r['tenant_id'], 'regular', $mateo)['ok'], 'Regular could not buy Mateo');
                    $p = $this->freePlayer();
                    $this->redeemType($p, 'premium_30');
                    $this->ok($ss->equip((int) $p['tenant_id'], 'premium', $mateo)['ok'], 'Premium could not wear Mateo');
                    $this->ok(! $ss->buy((int) $p['tenant_id'], 'premium', $mateo)['ok'], 'Premium bought a skin');
                },
            ],

            'Leaderboards' => [
                'Flagged runs and opted-out players never appear' => function () {
                    $this->clearRuns();
                    $a = $this->player('A');
                    $b = $this->player('B');
                    $this->fakeRun((int) $a['tenant_id'], (int) $a['id'], 40);
                    $this->fakeRun((int) $b['tenant_id'], (int) $b['id'], 99, 'paid', 'flagged');
                    $this->fakeRun((int) $b['tenant_id'], (int) $b['id'], 30);
                    $lb = new LeaderboardService();
                    $this->eq($lb->top('paid', 'score')[0]['name'], $a['display_name'], 'flagged 99 won the board');
                    (new UserModel())->update((int) $a['id'], ['leaderboard_optout' => 1]);
                    $names = array_column($lb->top('paid', 'score'), 'name');
                    $this->ok(! in_array($a['display_name'], $names, true), 'opted-out player still listed');
                },
                'Free and Paid leagues are separate; own rank is computed per league' => function () {
                    $this->clearRuns();
                    $f = $this->freePlayer();
                    $p = $this->player('P');
                    $this->fakeRun((int) $f['tenant_id'], (int) $f['id'], 70, 'free');
                    $this->fakeRun((int) $p['tenant_id'], (int) $p['id'], 20, 'paid');
                    $lb = new LeaderboardService();
                    $this->eq(array_column($lb->top('free', 'score'), 'name'), [$f['display_name']], 'free board');
                    $this->eq(array_column($lb->top('paid', 'score'), 'name'), [$p['display_name']], 'paid board');
                    $this->eq($lb->rankOf((int) $p['tenant_id'], 'paid', 'score')['rank'], 1, 'rank');
                    $this->eq($lb->rankOf((int) $p['tenant_id'], 'free', 'score'), null, 'no free-league rank for a paid-only player');
                },
            ],

            'Skins and the shop' => [
                'Free cannot buy or use bought skins; the shop is closed' => function () {
                    $u  = $this->freePlayer();
                    $ss = new SkinService();
                    $this->ok(! $ss->buy((int) $u['tenant_id'], 'free', 2)['ok'], 'Free player bought a skin');
                    $this->eq(count($ss->usable((int) $u['tenant_id'], 'free')), 1, 'usable skins');
                },
                'Regular buys with coins; ownership survives downgrade and returns on upgrade' => function () {
                    $u   = $this->freePlayer();
                    $tid = (int) $u['tenant_id'];
                    $ss  = new SkinService();
                    $this->redeemType($u, 'coins_250');
                    $this->redeemType($u, 'regular_30');
                    $b = $ss->buy($tid, 'regular', 2);              // Midnight, 40 coins
                    $this->ok($b['ok'], 'purchase failed: ' . ($b['error'] ?? ''));
                    $this->eq((new CoinService())->balance($tid), 210, 'balance after purchase');
                    $this->ok(! $ss->buy($tid, 'regular', 2)['ok'], 'bought the same skin twice');
                    $this->ok($ss->equip($tid, 'regular', 2)['ok'], 'could not equip owned skin');
                    $this->eq($ss->equipped($tid, 'regular')['slug'], 'midnight', 'equipped skin');
                    Clock::advance(800 * 3600);                      // plan lapses -> Free
                    $this->eq($this->state($u)['plan'], 'free', 'plan lapsed');
                    $this->eq($ss->equipped($tid, 'free')['slug'], 'ginger', 'Free falls back to the default skin');
                    $this->eq(count($ss->ownedIds($tid)), 1, 'skin still owned while on Free');
                    $this->redeemType($u, 'regular_30');
                    $this->eq($ss->equipped($tid, 'regular')['slug'], 'midnight', 'skin returned after re-upgrade');
                },
                'Premium can use every skin but cannot buy; dropping to Regular keeps only bought skins' => function () {
                    $u   = $this->freePlayer();
                    $tid = (int) $u['tenant_id'];
                    $ss  = new SkinService();
                    $all = count($ss->catalog());
                    $this->redeemType($u, 'coins_250');
                    $this->redeemType($u, 'regular_30');
                    $this->ok($ss->buy($tid, 'regular', 2)['ok'], 'regular purchase failed');
                    $this->redeemType($u, 'premium_30');
                    $this->eq($this->state($u)['plan'], 'premium', 'on Premium');
                    $this->eq(count($ss->usable($tid, 'premium')), $all, 'Premium uses all skins');
                    $this->ok(! $ss->buy($tid, 'premium', 3)['ok'], 'Premium player could buy');
                    $this->eq(count($ss->ownedIds($tid)), 1, 'Premium wrote ownership rows');
                    Clock::advance(721 * 3600);                      // back to paused Regular
                    $s = $this->state($u);
                    $this->eq($s['plan'], 'regular', 'back on Regular');
                    $this->eq(count($ss->usable($tid, $s['plan'])), 2, 'default + the one bought skin');
                },
            ],

            'Global chat' => [
                'Messages are plain text: links masked, bad words and long text refused, HTML neutralised' => function () {
                    $u = $this->player();
                    $c = new ChatService();
                    $r = $c->post($u, 'regular', '<script>alert(1)</script> visit http://evil.example.com now');
                    $this->ok($r['ok'], 'post failed: ' . ($r['error'] ?? ''));
                    $this->ok(str_contains($r['message']['body'], '[link removed]') && ! str_contains($r['message']['body'], 'evil'), 'link not masked');
                    $safe = e($r['message']['body']);
                    $this->ok(! str_contains($safe, '<script>') && str_contains($safe, '&lt;script&gt;'), 'output not escaped');
                    Clock::advance(5);
                    $this->ok(! $c->post($u, 'regular', 'what the fuck')['ok'], 'blocked word accepted');
                    Clock::advance(5);
                    $this->ok(! $c->post($u, 'regular', str_repeat('a', 201))['ok'], '201-character message accepted');
                },
                'Cooldown, mute and ban are enforced' => function () {
                    $u = $this->player();
                    $c = new ChatService();
                    $this->ok($c->post($u, 'regular', 'one')['ok'], 'first message refused');
                    $this->ok(! $c->post($u, 'regular', 'two')['ok'], 'no cooldown');
                    Clock::advance(4);
                    $this->ok($c->post($u, 'regular', 'two')['ok'], 'cooldown did not end');
                    $c->mute((int) $u['id'], 10, 1);
                    Clock::advance(4);
                    $this->ok(! $c->post((new UserModel())->find((int) $u['id']), 'regular', 'three')['ok'], 'muted player posted');
                    Clock::advance(11 * 60);
                    $this->ok($c->post((new UserModel())->find((int) $u['id']), 'regular', 'four')['ok'], 'mute did not expire');
                    $c->ban((int) $u['id'], true, 1);
                    Clock::advance(4);
                    $this->ok(! $c->post((new UserModel())->find((int) $u['id']), 'regular', 'five')['ok'], 'banned player posted');
                },
                'Moderators can hide any message; hidden text never leaves the server; old messages are purged' => function () {
                    $u = $this->player();
                    $c = new ChatService();
                    $m = $c->post($u, 'regular', 'secret words')['message'];
                    $this->ok($c->hide($m['id'], 1), 'hide failed');
                    $poll = $c->poll(0);
                    $mine = array_values(array_filter($poll['messages'], static fn ($x) => $x['id'] === $m['id']));
                    $this->ok($mine !== [] && $mine[0]['hidden'] === true && $mine[0]['body'] === null, 'hidden body was sent to clients');
                    $this->ok(! str_contains(json_encode($c->poll(0)), 'secret'), 'hidden text leaked');
                    $this->ok(in_array($m['id'], $c->poll($m['id'] + 1)['removed'], true), 'live clients are not told about the removal');
                    db_connect()->table('chat_messages')->insert(['tenant_id' => (int) $u['tenant_id'], 'user_id' => (int) $u['id'], 'display_name' => $u['display_name'],
                        'body' => 'ancient', 'hidden' => 0, 'created_at' => wd_dt(Clock::now() - 40 * 86400), ]);
                    $this->ok($c->purge() >= 1, 'retention purge deleted nothing');
                    $this->eq(db_connect()->table('chat_messages')->where('body', 'ancient')->countAllResults(), 0, 'old message survived');
                },
            ],
        ];
    }
}
