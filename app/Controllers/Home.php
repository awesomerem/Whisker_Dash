<?php

namespace App\Controllers;

use App\Libraries\LeaderboardService;
use Config\Plans;

class Home extends WdController
{
    public function index(): string
    {
        $lb = new LeaderboardService();

        return $this->page('home', [
            'title'  => 'Whisker Dash — dodge, dash, rank up',
            'plans'  => config(Plans::class)->plans,
            'boards' => $lb->boards(5),
            'cards'  => config(Plans::class)->cardTypes,
        ]);
    }

    /** Public dashboard: top 10 of both leagues, best score and longest survival. Visitors included. */
    public function leaderboard(): string
    {
        return $this->page('leaderboard', [
            'title'  => 'Leaderboards — Whisker Dash',
            'boards' => (new LeaderboardService())->boards(10),
            'season' => (new \App\Libraries\SeasonService())->active(),
            'full'   => false,
        ]);
    }

    public function terms(): string
    {
        return $this->page('legal/terms', ['title' => 'Terms of Service', 'cfg' => config(Plans::class)]);
    }

    public function privacy(): string
    {
        return $this->page('legal/privacy', ['title' => 'Privacy Notice', 'cfg' => config(Plans::class)]);
    }
}
