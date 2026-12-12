<?php

namespace App\Controllers;

use App\Libraries\CoinService;
use App\Libraries\PowerupService;
use App\Libraries\SkinService;
use App\Models\CoinLedgerModel;
use CodeIgniter\HTTP\RedirectResponse;

class Shop extends WdController
{
    public function index(): string
    {
        $tid = (int) $this->me()['tenant_id'];
        $sub = $this->sub();

        return $this->page('player/shop', [
            'title'   => 'Skin shop',
            'sub'     => $sub,
            'plan'    => wd_plan($sub['plan']),
            'skins'   => (new SkinService())->shop($tid, $sub['plan']),
            'balance' => (new CoinService())->balance($tid),
            'powerups' => (new PowerupService())->inventory($tid),
            'powerupMax' => config(\Config\Plans::class)->powerupMax,
            'ledger'  => (new CoinLedgerModel())->orderBy('id', 'DESC')->findAll(8),
        ]);
    }

    public function buy(int $skinId): RedirectResponse
    {
        $res = (new SkinService())->buy((int) $this->me()['tenant_id'], $this->sub()['plan'], $skinId);

        return redirect()->to('/shop')->with($res['ok'] ? 'success' : 'error', $res['ok'] ? $res['message'] : $res['error']);
    }

    public function equip(int $skinId): RedirectResponse
    {
        $res = (new SkinService())->equip((int) $this->me()['tenant_id'], $this->sub()['plan'], $skinId);

        return redirect()->to('/shop')->with($res['ok'] ? 'success' : 'error', $res['ok'] ? $res['message'] : $res['error']);
    }

    public function buyPowerup(int $id): RedirectResponse
    {
        $res = (new PowerupService())->buy((int) $this->me()['tenant_id'], $id);

        return redirect()->to('/shop#powerups')->with($res['ok'] ? 'success' : 'error', $res['ok'] ? $res['message'] : $res['error']);
    }

    public function togglePowerup(int $id): RedirectResponse
    {
        $res = (new PowerupService())->toggle((int) $this->me()['tenant_id'], $id);

        return redirect()->to('/shop#powerups')->with($res['ok'] ? 'success' : 'error', $res['ok'] ? $res['message'] : $res['error']);
    }
}
