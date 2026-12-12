<?php

namespace App\Libraries;

use App\Models\RunModel;
use App\Models\UsageDailyModel;

/**
 * Run lifecycle.
 *   start  : checks the plan's runs-per-day limit, issues run id + secret token + RNG seed.
 *   finish : re-plays the submitted input log with RunSimulator and trusts only that result.
 *            A run whose claim does not match the replay (or that ran faster than real time,
 *            or has superhuman input rates) is stored as "flagged" and never ranked.
 */
class RunService
{
    private const MAX_INPUTS = 30000;

    public function __construct(private ?SubscriptionService $subs = null)
    {
        $this->subs ??= new SubscriptionService();
    }

    /** @return array{ok:bool,error?:string,code?:string,run?:array<string,mixed>} */
    public function start(array $user, string $clientInfo = '', int $clientVersion = RunSimulator::VERSION): array
    {
        if ($clientVersion !== RunSimulator::VERSION) {
            return ['ok' => false, 'code' => 'outdated', 'error' => 'Whisker Dash was updated. Please refresh the page (Ctrl+F5) and press Play again.'];
        }
        $tid   = (int) $user['tenant_id'];
        $now   = Clock::now();
        $state = $this->subs->current($tid, $now);
        $plan  = wd_plan($state['plan']);
        $limit = $plan['runs_per_day'];
        $day   = wd_today($now);
        $db    = db_connect();

        $usage = UsageDailyModel::forTenant($tid);
        if ($usage->where('day', $day)->first() === null) {
            try {
                $usage->insert(['day' => $day, 'runs_started' => 0], false);
            } catch (\Throwable) {
                // a parallel request created it first: fine
            }
        }

        // atomic, race-free "use one run"
        $sql  = 'UPDATE usage_daily SET runs_started = runs_started + 1 WHERE tenant_id = ? AND day = ?';
        $args = [$tid, $day];
        if ($limit !== null) {
            $sql  .= ' AND runs_started < ?';
            $args[] = $limit;
        }
        $db->query($sql, $args);
        if ($db->affectedRows() !== 1) {
            return ['ok' => false, 'code' => 'limit_reached',
                'error' => "You have used all {$limit} free runs for today. Redeem a Regular or Premium card for unlimited runs.", ];
        }

        $skin    = (new SkinService())->equipped($tid, $state['plan']);
        $seed    = random_int(1, 2147483646);
        $token   = bin2hex(random_bytes(16));
        $season  = (new SeasonService())->active();
        $power   = (new PowerupService())->issueForRun($tid);
        $issued  = implode(',', array_keys(array_filter($power)));
        $id      = RunModel::forTenant($tid)->insert([
            'user_id' => (int) $user['id'], 'token' => $token, 'seed' => $seed, 'status' => 'started', 'validation_status' => 'pending',
            'plan_at_time' => $state['plan'], 'league' => $plan['league'], 'ranked' => 0, 'skin_id' => (int) $skin['id'],
            'client_info' => mb_substr($clientInfo, 0, 120), 'started_at' => wd_dt($now),
            'sim_version' => RunSimulator::VERSION, 'season_id' => (int) $season['id'], 'powerups' => $issued !== '' ? $issued : null,
        ]);

        $used = (int) $db->table('usage_daily')->select('runs_started')->where('tenant_id', $tid)->where('day', $day)->get()->getRow('runs_started');

        return ['ok' => true, 'run' => [
            'id' => (int) $id, 'token' => $token, 'seed' => $seed,
            'runs_left' => $limit === null ? null : max(0, $limit - $used),
            'league' => $plan['league'], 'version' => RunSimulator::VERSION, 'powerups' => $power, 'season' => $season['name'],
        ]];
    }

    /**
     * Validate and sanitize the client's input log.
     *
     * @return list<array{0:int,1:int}>|null
     */
    public static function cleanInputs(mixed $raw): ?array
    {
        if (! is_array($raw) || count($raw) > self::MAX_INPUTS) {
            return null;
        }
        $out  = [];
        $prev = 0;
        foreach ($raw as $e) {
            if (! is_array($e) || count($e) !== 2 || ! is_int($e[0]) || ! is_int($e[1]) || ($e[1] !== 0 && $e[1] !== 1 && $e[1] !== 2)
                || $e[0] < $prev || $e[0] > RunSimulator::MAX_TICKS) {
                return null;
            }
            $prev  = $e[0];
            $out[] = [$e[0], $e[1]];
        }

        return $out;
    }

    /** @return array{ok:bool,error?:string,result?:array<string,mixed>} */
    public function finish(array $user, int $runId, array $payload): array
    {
        $tid = (int) $user['tenant_id'];
        $now = Clock::now();
        $m   = RunModel::forTenant($tid);
        $run = $m->find($runId);

        if ($run === null) {
            return ['ok' => false, 'error' => 'Run not found.'];
        }
        if ($run['status'] !== 'started') {
            return ['ok' => false, 'error' => 'This run was already submitted.'];
        }
        if (! hash_equals($run['token'], (string) ($payload['token'] ?? ''))) {
            return ['ok' => false, 'error' => 'Invalid run token.'];
        }
        $startedAt = wd_ts($run['started_at']);
        if ($now - $startedAt > 4 * 3600) {
            return ['ok' => false, 'error' => 'This run expired.'];
        }

        $inputs = self::cleanInputs($payload['inputs'] ?? null);
        if ($inputs === null) {
            return ['ok' => false, 'error' => 'Malformed input log.'];
        }

        // ---- authoritative replay (with exactly the power-ups the server issued at start) ----
        $issued = $run['powerups'] !== null && $run['powerups'] !== '' ? explode(',', (string) $run['powerups']) : [];
        $sim    = RunSimulator::replay((int) $run['seed'], $inputs, RunSimulator::MAX_TICKS, [
            'shield' => in_array('shield', $issued, true) ? 1 : 0, 'slow' => in_array('slow', $issued, true) ? 1 : 0,
        ]);
        $claimScore = (int) ($payload['score'] ?? -1);
        $claimTicks = (int) ($payload['ticks'] ?? -1);
        $simMs      = (int) round($sim['ticks'] * 1000 / RunSimulator::TICK_RATE);
        $wallMs     = ($now - $startedAt) * 1000;

        $notes = [];
        $stale = (int) $run['sim_version'] !== RunSimulator::VERSION;   // the rules were upgraded while this run was in progress
        if ($stale) {
            $notes[] = 'game was updated during this run';
        }
        if (! $sim['dead']) {
            $notes[] = 'replay did not end in a collision';
        }
        if ($claimScore !== $sim['score'] || $claimTicks !== $sim['ticks']) {
            $notes[] = "claim mismatch (client {$claimScore}/{$claimTicks}, server {$sim['score']}/{$sim['ticks']})";
        }
        if ($wallMs + 3000 < $simMs) {
            $notes[] = 'run was faster than real time';
        }
        $presses = count(array_filter($inputs, static fn ($e) => $e[1] === 1));
        $slowPresses = count(array_filter($inputs, static fn ($e) => $e[1] === 2));
        if ($slowPresses > 50) {
            $notes[] = 'implausible input rate';
        }
        if ($presses > ($simMs / 1000) * 12 + 20) {
            $notes[] = 'implausible input rate';
        }

        $valid = $notes === [];
        $prev  = $m->selectMax('score')->where('validation_status', 'valid')->where('id !=', $runId)->where('season_id', (int) $run['season_id'])->first();
        $prevBest = (int) ($prev['score'] ?? 0);

        $m->update($runId, [
            'status' => 'finished', 'ended_at' => wd_dt($now),
            'validation_status' => $valid ? 'valid' : ($stale ? 'rejected' : 'flagged'), 'validation_note' => $valid ? null : mb_substr(implode('; ', $notes), 0, 255),
            'ranked' => $valid ? 1 : 0,
            'score' => $sim['score'], 'duration_ms' => $simMs, 'max_speed' => $sim['max_speed'],
            'obstacles_spawned' => $sim['spawned'], 'death_cause' => $sim['cause'],
            'input_log' => json_encode($inputs),
            'dogs_dodged' => $sim['dogs'], 'near_misses' => $sim['near_misses'], 'max_streak' => $sim['max_streak'],
            'powerups_used' => implode(',', array_filter([$sim['shield_used'] ? 'shield' : '', $sim['slow_used'] ? 'slow' : ''])) ?: null,
        ]);

        $state  = $this->subs->current($tid, $now);
        $plan   = wd_plan($state['plan']);
        $result = [
            'valid' => $valid, 'score' => $sim['score'], 'duration_ms' => $simMs, 'duration' => wd_duration($simMs),
            'cause' => $sim['cause'], 'new_best' => $valid && $sim['score'] > $prevBest, 'previous_best' => $prevBest,
            'league' => $run['league'], 'rank' => null,
            'dogs' => $sim['dogs'], 'near_misses' => $sim['near_misses'], 'max_streak' => $sim['max_streak'], 'bonus' => 0,
        ];
        if (! $valid) {
            $result['message'] = $stale
                ? 'Whisker Dash was updated while you were playing, so this run was not counted. Refresh the page to play the new version.'
                : 'This run could not be verified, so it will not count toward the leaderboards.';
        } else {
            $result['bonus'] = (new MilestoneService())->sync($tid, $runId)['coins'];   // hidden coin milestones
        }
        if ($valid && $plan['own_rank']) {
            $result['rank'] = (new LeaderboardService())->rankOf($tid, $plan['league'], 'score');
        }

        return ['ok' => true, 'result' => $result];
    }
}
