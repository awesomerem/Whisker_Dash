<?php

namespace App\Libraries;

use App\Models\UserSkinModel;

/**
 * Skin rules (see Terms):
 *  - Skins a player BUYS with Paw Coins are owned forever.
 *  - What a player can USE depends only on the current plan:
 *      Free    -> default skin only (owned skins stay in the account, locked)
 *      Regular -> default + skins they bought
 *      Premium -> every skin while Premium is active (not owned; nothing is written)
 *  - Only Regular players can buy; the shop is closed to Free and Premium.
 */
class SkinService
{
    /** @return list<array<string,mixed>> */
    public function catalog(bool $onlyActive = true): array
    {
        $b = db_connect()->table('skins')->orderBy('is_default', 'DESC')->orderBy('price_coins')->orderBy('id');
        if ($onlyActive) {
            $b->where('is_active', 1);
        }

        return $b->get()->getResultArray();
    }

    public function find(int $id): ?array
    {
        return db_connect()->table('skins')->where('id', $id)->get()->getRowArray();
    }

    public function defaultSkin(): array
    {
        return db_connect()->table('skins')->where('is_default', 1)->get()->getRowArray();
    }

    /** @return list<int> ids of skins this tenant bought */
    public function ownedIds(int $tenantId): array
    {
        $rows = UserSkinModel::forTenant($tenantId)->findAll();

        return array_map(static fn ($r) => (int) $r['skin_id'], $rows);
    }

    /** @return array<int,array<string,mixed>> usable skins keyed by id */
    public function usable(int $tenantId, string $plan): array
    {
        $cfg = wd_plan($plan);
        $out = [];
        $owned = $this->ownedIds($tenantId);
        foreach ($this->catalog() as $s) {
            $use = (bool) $s['is_default']
                || $cfg['all_skins']
                || ($cfg['use_bought_skins'] && in_array((int) $s['id'], $owned, true));
            if ($use) {
                $out[(int) $s['id']] = $s;
            }
        }

        return $out;
    }

    /** The skin to draw: the equipped one if the plan allows it, else the default. */
    public function equipped(int $tenantId, string $plan): array
    {
        $eq     = db_connect()->table('tenants')->select('equipped_skin_id')->where('id', $tenantId)->get()->getRow('equipped_skin_id');
        $usable = $this->usable($tenantId, $plan);

        return $usable[(int) $eq] ?? $this->defaultSkin();
    }

    /**
     * Shop view-model: one entry per skin with a state the UI turns into a badge/button.
     *
     * @return list<array<string,mixed>>
     */
    public function shop(int $tenantId, string $plan): array
    {
        $cfg      = wd_plan($plan);
        $owned    = $this->ownedIds($tenantId);
        $usable   = $this->usable($tenantId, $plan);
        $equipped = $this->equipped($tenantId, $plan);
        $balance  = (new CoinService())->balance($tenantId);
        $out      = [];

        foreach ($this->catalog() as $s) {
            $id = (int) $s['id'];
            if ($id === (int) $equipped['id']) {
                $state = 'equipped';
            } elseif (isset($usable[$id])) {
                $state = 'usable';          // can equip
            } elseif (in_array($id, $owned, true)) {
                $state = 'locked';          // owned but plan does not allow using it
            } elseif ($cfg['buy_skins']) {
                $state = $balance >= (int) $s['price_coins'] ? 'buyable' : 'too_expensive';
            } else {
                $state = 'closed';          // Free / Premium cannot buy
            }
            $s['state']   = $state;
            $s['owned']   = in_array($id, $owned, true) || (bool) $s['is_default'];
            $s['included'] = $cfg['all_skins'] && ! in_array($id, $owned, true) && ! $s['is_default'];
            $out[]        = $s;
        }

        return $out;
    }

    /** @return array{ok:bool,error?:string,message?:string} */
    public function buy(int $tenantId, string $plan, int $skinId): array
    {
        $cfg  = wd_plan($plan);
        $skin = $this->find($skinId);
        if ($skin === null || ! (int) $skin['is_active'] || (int) $skin['is_default']) {
            return ['ok' => false, 'error' => 'That skin is not available.'];
        }
        if (! $cfg['buy_skins']) {
            return ['ok' => false, 'error' => $plan === 'premium'
                ? 'Premium already includes every skin — nothing to buy.'
                : 'Skins can be bought on the Regular plan. Redeem a Regular card to unlock the shop.', ];
        }
        if (in_array($skinId, $this->ownedIds($tenantId), true)) {
            return ['ok' => false, 'error' => 'You already own this skin.'];
        }

        $db = db_connect();
        $db->transStart();
        $balance = (new CoinService())->spend($tenantId, (int) $skin['price_coins'], 'Skin: ' . $skin['name']);
        if ($balance === null) {
            $db->transComplete();

            return ['ok' => false, 'error' => 'Not enough Paw Coins. Redeem a coin card to top up.'];
        }
        UserSkinModel::forTenant($tenantId)->insert(['skin_id' => $skinId, 'price_paid' => (int) $skin['price_coins'], 'purchased_at' => wd_dt()], false);
        $db->transComplete();

        return ['ok' => $db->transStatus(), 'message' => "{$skin['name']} is yours forever. Equip it from the shop!"];
    }

    /** @return array{ok:bool,error?:string,message?:string} */
    public function equip(int $tenantId, string $plan, int $skinId): array
    {
        $usable = $this->usable($tenantId, $plan);
        if (! isset($usable[$skinId])) {
            return ['ok' => false, 'error' => 'You cannot use that skin on your current plan.'];
        }
        db_connect()->table('tenants')->where('id', $tenantId)->update(['equipped_skin_id' => $skinId]);

        return ['ok' => true, 'message' => $usable[$skinId]['name'] . ' equipped.'];
    }
}
