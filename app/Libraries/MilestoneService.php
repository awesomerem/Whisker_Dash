<?php

namespace App\Libraries;

use App\Models\MilestoneAwardModel;
use App\Models\RunModel;
use Config\Plans;

/**
 * Hidden coin milestones. Lifetime totals (valid runs only) of score and of dogs dodged each climb the same
 * ladder: 100, 500, 1 000, 5 000, 10 000, 50 000 ... Reaching a rung pays coins once (unique per player,
 * track and threshold), with no daily limit. The player only ever sees a small "+N" pop-up and a "Bonus" line
 * in the coin history; the ladder itself is not published anywhere in the UI.
 */
class MilestoneService
{
    public const TRACKS = ['score', 'dogs'];

    /** Threshold of rung $i (0-based): 100, 500, 1000, 5000, 10000 ... */
    public static function threshold(int $i): int
    {
        return (($i % 2) === 0 ? 1 : 5) * (10 ** (2 + intdiv($i, 2)));
    }

    /** Coins paid by rung $i. */
    public static function coins(int $i): int
    {
        $cfg  = config(Plans::class);
        $list = $cfg->milestoneCoins;
        if (isset($list[$i])) {
            return (int) $list[$i];
        }

        return (int) end($list) + $cfg->milestoneCoinStep * ($i - count($list) + 1);
    }

    /** @return array{score:int,dogs:int} lifetime totals from valid runs */
    public function totals(int $tenantId): array
    {
        $row = RunModel::forTenant($tenantId)->select('COALESCE(SUM(score),0) AS s, COALESCE(SUM(dogs_dodged),0) AS d')
            ->where('status', 'finished')->where('validation_status', 'valid')->first();

        return ['score' => (int) ($row['s'] ?? 0), 'dogs' => (int) ($row['d'] ?? 0)];
    }

    /**
     * Pay every rung the player has newly reached. Safe to call any time (idempotent).
     *
     * @return array{coins:int,tiers:int}
     */
    public function sync(int $tenantId, ?int $runId = null): array
    {
        $totals = $this->totals($tenantId);
        $model  = MilestoneAwardModel::forTenant($tenantId);
        $paid   = [];
        foreach ($model->findAll() as $a) {
            $paid[$a['track'] . ':' . $a['threshold']] = true;
        }

        $coins = 0;
        $tiers = 0;
        $db    = db_connect();
        $db->transStart();
        foreach (self::TRACKS as $track) {
            for ($i = 0; self::threshold($i) <= $totals[$track]; $i++) {
                $th = self::threshold($i);
                if (isset($paid[$track . ':' . $th])) {
                    continue;
                }
                $c = self::coins($i);
                try {
                    MilestoneAwardModel::forTenant($tenantId)->insert([
                        'track' => $track, 'threshold' => $th, 'coins' => $c, 'run_id' => $runId, 'created_at' => wd_dt(),
                    ], false);
                } catch (\Throwable) {
                    continue;   // a parallel request paid this rung first
                }
                $coins += $c;
                $tiers++;
            }
        }
        if ($coins > 0) {
            (new CoinService())->credit($tenantId, $coins, 'bonus', 'Bonus');
        }
        $db->transComplete();

        return ['coins' => $db->transStatus() ? $coins : 0, 'tiers' => $tiers];
    }
}
