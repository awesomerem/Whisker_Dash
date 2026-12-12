<?php

namespace App\Controllers\Admin;

use App\Libraries\LeaderboardService;
use App\Libraries\SeasonService;
use App\Libraries\SkinService;
use CodeIgniter\HTTP\RedirectResponse;

class Seasons extends AdminController
{
    public function index(): string
    {
        $svc    = new SeasonService();
        $active = $svc->active();
        $past   = [];
        foreach ($svc->all() as $s) {
            if ($s['status'] === 'ended') {
                $s['awards'] = $svc->awards((int) $s['id']);
                $past[]      = $s;
            }
        }

        return $this->admin('admin/seasons', [
            'title'  => 'Seasons',
            'active' => $active,
            'podium' => $svc->podium((int) $active['id']),
            'past'   => $past,
            'skins'  => array_values(array_filter((new SkinService())->catalog(false), static fn ($s) => ! (int) $s['is_default'])),
            'boards' => (new LeaderboardService())->boards(1),
        ]);
    }

    /** End the active season: record the top 3 per league, optionally grant an exclusive skin, start the next season. */
    public function end(): RedirectResponse
    {
        if ($this->request->getPost('confirm') !== 'END') {
            return redirect()->to('/admin/seasons')->with('error', 'Type END to confirm. Ending a season clears the leaderboards.');
        }
        $skin = (int) $this->request->getPost('skin_id');
        $res  = (new SeasonService())->endAndStartNew((int) $this->me()['id'], (string) $this->request->getPost('next_name'), $skin > 0 ? $skin : null);

        return redirect()->to('/admin/seasons')->with($res['ok'] ? 'success' : 'error', $res['ok'] ? $res['message'] : $res['error']);
    }
}
