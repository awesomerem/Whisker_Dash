<?php

namespace App\Libraries;

use App\Models\SeasonAwardModel;
use App\Models\UserSkinModel;

/**
 * Leaderboard seasons. Exactly one season is active; runs started during it are tagged with its id
 * and only those runs rank. Ending a season records the top 3 of each league (a badge) and can
 * grant them an exclusive skin, then opens the next season with empty boards.
 */
class SeasonService
{
    private ?array $cache = null;

    public function active(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        $db  = db_connect();
        $row = $db->table('seasons')->where('status', 'active')->orderBy('id', 'DESC')->get()->getRowArray();
        if ($row === null) {
            $db->table('seasons')->insert(['name' => 'Season 1', 'status' => 'active', 'starts_at' => wd_dt()]);
            $row = $db->table('seasons')->where('id', $db->insertID())->get()->getRowArray();
        }

        return $this->cache = $row;
    }

    public function activeId(): int
    {
        return (int) $this->active()['id'];
    }

    /** @return list<array<string,mixed>> newest first */
    public function all(): array
    {
        return db_connect()->table('seasons')->orderBy('id', 'DESC')->get()->getResultArray();
    }

    /** @return array{paid:list<array<string,mixed>>,free:list<array<string,mixed>>} current top 3 per league by best score */
    public function podium(int $seasonId): array
    {
        $out = ['paid' => [], 'free' => []];
        foreach (array_keys($out) as $league) {
            $out[$league] = db_connect()->table('v_board_best')
                ->select('tenant_id, display_name, best_score')
                ->where('season_id', $seasonId)->where('league', $league)->where('best_score >', 0)
                ->orderBy('best_score', 'DESC')->orderBy('last_played', 'ASC')->orderBy('display_name', 'ASC')
                ->limit(3)->get()->getResultArray();
        }

        return $out;
    }

    /** Winners of ended seasons, for the admin history. @return list<array<string,mixed>> */
    public function awards(int $seasonId): array
    {
        return db_connect()->table('season_awards a')
            ->select('a.league, a.rank, a.skin_id, t.name AS player, s.name AS skin')
            ->join('tenants t', 't.id = a.tenant_id', 'left')->join('skins s', 's.id = a.skin_id', 'left')
            ->where('a.season_id', $seasonId)->orderBy('a.league')->orderBy('a.rank')->get()->getResultArray();
    }

    /** Badges a player has earned, newest first. */
    public function badgesFor(int $tenantId): array
    {
        $rows = SeasonAwardModel::forTenant($tenantId)->orderBy('id', 'DESC')->findAll();
        $db   = db_connect();
        foreach ($rows as &$r) {
            $r['season'] = (string) $db->table('seasons')->select('name')->where('id', $r['season_id'])->get()->getRow('name');
        }

        return $rows;
    }

    /**
     * End the active season and open the next one.
     *
     * @return array{ok:bool,error?:string,message?:string}
     */
    public function endAndStartNew(int $adminId, string $newName, ?int $awardSkinId): array
    {
        $newName = trim($newName);
        if ($newName === '' || mb_strlen($newName) > 60) {
            return ['ok' => false, 'error' => 'Give the next season a name (up to 60 characters).'];
        }
        $db     = db_connect();
        $season = $this->active();
        $podium = $this->podium((int) $season['id']);
        if ($awardSkinId !== null && $awardSkinId > 0 && $db->table('skins')->where('id', $awardSkinId)->countAllResults() === 0) {
            return ['ok' => false, 'error' => 'That skin does not exist.'];
        }

        $db->transStart();
        $given = 0;
        foreach ($podium as $league => $rows) {
            foreach ($rows as $i => $r) {
                $tid = (int) $r['tenant_id'];
                $sid = ($awardSkinId ?? 0) > 0 ? $awardSkinId : null;
                SeasonAwardModel::forTenant($tid)->insert([
                    'season_id' => (int) $season['id'], 'league' => $league, 'rank' => $i + 1, 'skin_id' => $sid, 'created_at' => wd_dt(),
                ], false);
                if ($sid !== null && ! in_array($sid, array_map(static fn ($o) => (int) $o['skin_id'], UserSkinModel::forTenant($tid)->findAll()), true)) {
                    UserSkinModel::forTenant($tid)->insert(['skin_id' => $sid, 'price_paid' => 0, 'purchased_at' => wd_dt()], false);
                    $given++;
                }
            }
        }
        $db->table('seasons')->where('id', $season['id'])->update(['status' => 'ended', 'ends_at' => wd_dt()]);
        $db->table('seasons')->insert(['name' => $newName, 'status' => 'active', 'starts_at' => wd_dt()]);
        $db->transComplete();
        $this->cache = null;
        if (! $db->transStatus()) {
            return ['ok' => false, 'error' => 'Could not end the season. Nothing was changed.'];
        }
        Audit::log($adminId, 'season.end', 'season', (int) $season['id'], "Started '{$newName}'; skins granted: {$given}");

        return ['ok' => true, 'message' => "{$season['name']} ended. {$newName} has begun with empty leaderboards."];
    }
}
