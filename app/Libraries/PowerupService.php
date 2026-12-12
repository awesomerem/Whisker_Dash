<?php

namespace App\Libraries;

use App\Models\PlayerPowerupModel;
use App\Models\PowerupModel;
use Config\Plans;

/**
 * Store-bought power-ups (never dropped during play). Every plan may buy them with Paw Coins.
 * Holding some and leaving them switched on means one of each is used up when a run starts;
 * the server tells the browser (and its own replay) which ones that run has.
 */
class PowerupService
{
    /** @return list<array<string,mixed>> */
    public function catalog(): array
    {
        return (new PowerupModel())->where('is_active', 1)->orderBy('price_coins')->orderBy('id')->findAll();
    }

    /** @return list<array<string,mixed>> catalog rows plus qty / equipped for this player */
    public function inventory(int $tenantId): array
    {
        $held = [];
        foreach (PlayerPowerupModel::forTenant($tenantId)->findAll() as $r) {
            $held[(int) $r['powerup_id']] = $r;
        }
        $out = [];
        foreach ($this->catalog() as $p) {
            $h             = $held[(int) $p['id']] ?? null;
            $p['qty']      = (int) ($h['qty'] ?? 0);
            $p['equipped'] = (int) ($h['equipped'] ?? 1);   // on by default; it only matters once the player holds some
            $out[]         = $p;
        }

        return $out;
    }

    /** @return array{ok:bool,error?:string,message?:string} */
    public function buy(int $tenantId, int $powerupId): array
    {
        $p = (new PowerupModel())->where('is_active', 1)->find($powerupId);
        if ($p === null) {
            return ['ok' => false, 'error' => 'That power-up is not available.'];
        }
        $max = config(Plans::class)->powerupMax;
        $db  = db_connect();
        $row = PlayerPowerupModel::forTenant($tenantId)->where('powerup_id', $powerupId)->first();
        if ($row !== null && (int) $row['qty'] >= $max) {
            return ['ok' => false, 'error' => "You can hold up to {$max} {$p['name']}."];
        }

        $db->transStart();
        $balance = (new CoinService())->spend($tenantId, (int) $p['price_coins'], 'Power-up: ' . $p['name']);
        if ($balance === null) {
            $db->transComplete();

            return ['ok' => false, 'error' => 'Not enough Paw Coins.'];
        }
        if ($row === null) {
            PlayerPowerupModel::forTenant($tenantId)->insert(['powerup_id' => $powerupId, 'qty' => 1, 'equipped' => 1], false);
        } else {
            $db->query('UPDATE player_powerups SET qty = qty + 1 WHERE tenant_id = ? AND powerup_id = ?', [$tenantId, $powerupId]);
        }
        $db->transComplete();

        return $db->transStatus()
            ? ['ok' => true, 'message' => "{$p['name']} added. It is used automatically at the start of your next run."]
            : ['ok' => false, 'error' => 'Purchase failed. Nothing was charged.'];
    }

    /** Switch a held power-up on/off for upcoming runs. */
    public function toggle(int $tenantId, int $powerupId): array
    {
        $row = PlayerPowerupModel::forTenant($tenantId)->where('powerup_id', $powerupId)->first();
        if ($row === null) {
            return ['ok' => false, 'error' => 'You do not have that power-up yet.'];
        }
        $new = (int) $row['equipped'] === 1 ? 0 : 1;
        db_connect()->table('player_powerups')->where('tenant_id', $tenantId)->where('powerup_id', $powerupId)->update(['equipped' => $new]);

        return ['ok' => true, 'message' => $new ? 'Power-up switched on.' : 'Power-up switched off.'];
    }

    /**
     * Use up one of each switched-on power-up for a run that is starting.
     *
     * @return array{slow:int,shield:int}
     */
    public function issueForRun(int $tenantId): array
    {
        $out = ['slow' => 0, 'shield' => 0];
        $db  = db_connect();
        foreach ($this->catalog() as $p) {
            if (! array_key_exists($p['slug'], $out)) {
                continue;
            }
            $db->query('UPDATE player_powerups SET qty = qty - 1 WHERE tenant_id = ? AND powerup_id = ? AND qty > 0 AND equipped = 1', [$tenantId, (int) $p['id']]);
            if ($db->affectedRows() === 1) {
                $out[$p['slug']] = 1;
            }
        }

        return $out;
    }
}
