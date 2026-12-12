<?php

namespace App\Controllers;

use App\Libraries\LeaderboardService;
use App\Libraries\SkinService;
use App\Models\RunModel;
use Config\Plans;

class Player extends WdController
{
    public function dashboard(): string
    {
        $me   = $this->me();
        $tid  = (int) $me['tenant_id'];
        $sub  = $this->sub();
        $plan = wd_plan($sub['plan']);
        $lb   = new LeaderboardService();

        // runs left today (Free plan only)
        $runsLeft = null;
        if ($plan['runs_per_day'] !== null) {
            $used     = (int) db_connect()->table('usage_daily')->select('runs_started')->where('tenant_id', $tid)->where('day', wd_today())->get()->getRow('runs_started');
            $runsLeft = max(0, $plan['runs_per_day'] - $used);
        }

        $ranks = null;
        if ($plan['own_rank']) {
            $ranks = ['score' => $lb->rankOf($tid, $plan['league'], 'score'), 'time' => $lb->rankOf($tid, $plan['league'], 'time')];
        }

        return $this->page('player/dashboard', [
            'title'    => 'Dashboard',
            'sub'      => $sub,
            'plan'     => $plan,
            'stats'    => $lb->stats($tid),
            'ranks'    => $ranks,
            'boards'   => $lb->boards(10),
            'runsLeft' => $runsLeft,
            'recent'   => (new RunModel())->orderBy('id', 'DESC')->limit(8)->findAll(),
            'skin'     => (new SkinService())->equipped($tid, $sub['plan']),
            'season'   => (new \App\Libraries\SeasonService())->active(),
            'chatMax'  => config(Plans::class)->chatMaxLength,
            'canChat'  => (bool) $plan['chat_post'],
        ]);
    }

    /** Full rankings (Regular and Premium). */
    public function rankings(): string|\CodeIgniter\HTTP\RedirectResponse
    {
        $sub  = $this->sub();
        $plan = wd_plan($sub['plan']);
        if (! $plan['full_rankings']) {
            return redirect()->to('/dashboard')->with('error', 'Full rankings are part of the Regular and Premium plans.');
        }
        $lb     = new LeaderboardService();
        $league = $plan['league'] === 'free' ? 'free' : (($this->request->getGet('league') === 'free') ? 'free' : 'paid');
        $metric = in_array($this->request->getGet('metric'), ['time', 'dogs'], true) ? (string) $this->request->getGet('metric') : 'score';
        $pageNo = max(1, (int) $this->request->getGet('page'));
        $per    = 25;
        $total  = $lb->count($league, $metric);

        return $this->page('player/rankings', [
            'title'  => 'Full rankings',
            'rows'   => $lb->top($league, $metric, $per, ($pageNo - 1) * $per),
            'league' => $league, 'metric' => $metric, 'page' => $pageNo, 'pages' => max(1, (int) ceil($total / $per)), 'total' => $total,
            'mine'   => $lb->rankOf((int) $this->me()['tenant_id'], $league, $metric),
        ]);
    }
}
