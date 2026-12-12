<?php

namespace App\Libraries;

use App\Models\RunModel;

/**
 * Two leagues (paid / free) x two boards (score / time).
 *
 * Reads ONLY the read-only view v_board_best, which holds display name + best values
 * per player per league and already excludes opted-out players and any run that is
 * flagged or rejected. This is the one deliberate cross-tenant read of run data.
 */
class LeaderboardService
{
    private ?int $season = null;

    /** Only runs of the active season rank. */
    private function seasonId(): int
    {
        return $this->season ??= (new SeasonService())->activeId();
    }

    private function col(string $metric): string
    {
        return match ($metric) {
            'time' => 'best_duration_ms', 'dogs' => 'best_dogs', default => 'best_score',
        };
    }

    /**
     * @return list<array{rank:int,name:string,score:int,duration_ms:int,dogs:int,last_played:?string}>
     */
    public function top(string $league, string $metric, int $limit = 10, int $offset = 0): array
    {
        $col  = $this->col($metric);
        $rows = db_connect()->table('v_board_best')
            ->select('display_name, best_score, best_duration_ms, best_dogs, last_played')
            ->where('season_id', $this->seasonId())->where('league', $league === 'free' ? 'free' : 'paid')
            ->where($col . ' >', 0)
            ->orderBy($col, 'DESC')->orderBy('last_played', 'ASC')->orderBy('display_name', 'ASC')
            ->limit($limit, $offset)->get()->getResultArray();

        $out = [];
        foreach ($rows as $i => $r) {
            $out[] = ['rank' => $offset + $i + 1, 'name' => $r['display_name'], 'score' => (int) $r['best_score'],
                'duration_ms' => (int) $r['best_duration_ms'], 'dogs' => (int) $r['best_dogs'], 'last_played' => $r['last_played'], ];
        }

        return $out;
    }

    public function count(string $league, string $metric): int
    {
        return db_connect()->table('v_board_best')->where('season_id', $this->seasonId())->where('league', $league === 'free' ? 'free' : 'paid')
            ->where($this->col($metric) . ' >', 0)->countAllResults();
    }

    /** All six boards (2 leagues x score / time / dogs) for the public dashboard. */
    public function boards(int $limit = 10): array
    {
        $out = [];
        foreach (['paid', 'free'] as $lg) {
            foreach (['score', 'time', 'dogs'] as $mt) {
                $out[$lg][$mt] = $this->top($lg, $mt, $limit);
            }
        }

        return $out;
    }

    /** @return array{rank:int,total:int,value:int}|null */
    public function rankOf(int $tenantId, string $league, string $metric): ?array
    {
        $col  = $this->col($metric);
        $db   = db_connect();
        $sid  = $this->seasonId();
        $mine = $db->table('v_board_best')->where('season_id', $sid)->where('tenant_id', $tenantId)->where('league', $league)->get()->getRowArray();
        if ($mine === null || (int) $mine[$col] <= 0) {
            return null;
        }
        $v      = (int) $mine[$col];
        $better = $db->table('v_board_best')->where('season_id', $sid)->where('league', $league)->where($col . ' >', $v)->countAllResults();
        $tied   = $db->table('v_board_best')->where('season_id', $sid)->where('league', $league)->where($col, $v)->where('last_played <', $mine['last_played'])->countAllResults();

        return ['rank' => $better + $tied + 1, 'total' => $this->count($league, $metric), 'value' => $v];
    }

    /** Personal stats from this tenant's own (scoped) runs. */
    public function stats(int $tenantId): array
    {
        $m   = RunModel::forTenant($tenantId);
        $row = $m->select('COUNT(*) AS runs, MAX(score) AS best_score, MAX(duration_ms) AS best_ms, SUM(duration_ms) AS total_ms, MAX(dogs_dodged) AS best_dogs, COALESCE(SUM(dogs_dodged),0) AS dogs_total, COALESCE(SUM(near_misses),0) AS near_total, MAX(max_streak) AS best_streak')
            ->where('status', 'finished')->where('validation_status', 'valid')->first();

        return [
            'runs'       => (int) ($row['runs'] ?? 0),
            'best_score' => (int) ($row['best_score'] ?? 0),
            'best_ms'    => (int) ($row['best_ms'] ?? 0),
            'total_ms'   => (int) ($row['total_ms'] ?? 0),
            'best_dogs'  => (int) ($row['best_dogs'] ?? 0),
            'dogs_total' => (int) ($row['dogs_total'] ?? 0),
            'near_total' => (int) ($row['near_total'] ?? 0),
            'best_streak' => (int) ($row['best_streak'] ?? 0),
        ];
    }

    /**
     * A recorded run to race against: the player's own best of this season ('me') or the #1 of their league ('top').
     * Only runs played under the current rules can be replayed, so only those are offered.
     *
     * @return array{name:string,score:int,duration_ms:int,seed:int,inputs:array,opts:array}|null
     */
    public function ghost(int $tenantId, string $league, string $source): ?array
    {
        $b = db_connect()->table('runs r')->select('r.seed, r.input_log, r.powerups, r.score, r.duration_ms, u.display_name')
            ->join('users u', 'u.id = r.user_id')
            ->where('r.season_id', $this->seasonId())->where('r.sim_version', RunSimulator::VERSION)
            ->where('r.ranked', 1)->where('r.validation_status', 'valid');
        if ($source === 'me') {
            $b->where('r.tenant_id', $tenantId);
        } else {
            $b->where('r.league', $league === 'free' ? 'free' : 'paid')->where('u.leaderboard_optout', 0)->where('u.status', 'active');
        }
        $row = $b->orderBy('r.score', 'DESC')->orderBy('r.id', 'ASC')->limit(1)->get()->getRowArray();
        if ($row === null) {
            return null;
        }
        $issued = $row['powerups'] ? explode(',', (string) $row['powerups']) : [];

        return [
            'name' => $source === 'me' ? 'Your best' : $row['display_name'], 'score' => (int) $row['score'], 'duration_ms' => (int) $row['duration_ms'],
            'seed' => (int) $row['seed'], 'inputs' => json_decode((string) $row['input_log'], true) ?: [],
            'opts' => ['shield' => in_array('shield', $issued, true) ? 1 : 0, 'slow' => in_array('slow', $issued, true) ? 1 : 0],
        ];
    }
}
