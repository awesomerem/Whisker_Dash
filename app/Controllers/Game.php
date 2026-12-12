<?php

namespace App\Controllers;

use App\Libraries\LeaderboardService;
use App\Libraries\PowerupService;
use App\Libraries\RunService;
use App\Libraries\RunSimulator;
use App\Libraries\SeasonService;
use App\Libraries\SkinService;
use App\Models\RunModel;
use CodeIgniter\HTTP\ResponseInterface;

class Game extends WdController
{
    public function play(): string
    {
        $sub  = $this->sub();
        $plan = wd_plan($sub['plan']);
        $tid  = (int) $this->me()['tenant_id'];

        $runsLeft = null;
        if ($plan['runs_per_day'] !== null) {
            $used     = (int) db_connect()->table('usage_daily')->select('runs_started')->where('tenant_id', $tid)->where('day', wd_today())->get()->getRow('runs_started');
            $runsLeft = max(0, $plan['runs_per_day'] - $used);
        }
        $skin = (new SkinService())->equipped($tid, $sub['plan']);

        return $this->page('player/game', [
            'title' => 'Play',
            'skin' => wd_skin($skin) + ['name' => $skin['name']],
            'runsLeft' => $runsLeft, 'plan' => $plan, 'league' => $plan['league'], 'ownRank' => (bool) $plan['own_rank'],
            'powerups' => (new PowerupService())->inventory($tid), 'season' => (new SeasonService())->active()['name'], 'version' => RunSimulator::VERSION,
        ]);
    }

    public function start(): ResponseInterface
    {
        if (! $this->allow('runstart:' . $this->me()['id'], 30, 60)) {
            return $this->json(['error' => 'Slow down a little.'], 429);
        }
        $body    = $this->request->getJSON(true);
        $version = is_array($body) ? (int) ($body['version'] ?? 0) : 0;
        $res     = (new RunService())->start($this->me(), (string) $this->request->getUserAgent()->getAgentString(), $version);
        if (! $res['ok']) {
            $code = $res['code'] ?? 'error';

            return $this->json(['error' => $res['error'], 'code' => $code, 'upgrade' => $code === 'limit_reached'], $code === 'limit_reached' ? 403 : ($code === 'outdated' ? 409 : 400));
        }

        return $this->json($res['run']);
    }

    public function finish(int $runId): ResponseInterface
    {
        if (! $this->allow('runfinish:' . $this->me()['id'], 30, 60)) {
            return $this->json(['error' => 'Slow down a little.'], 429);
        }
        $payload = $this->request->getJSON(true);
        if (! is_array($payload)) {
            return $this->json(['error' => 'Invalid request.'], 400);
        }
        $res = (new RunService())->finish($this->me(), $runId, $payload);

        return $res['ok'] ? $this->json($res['result']) : $this->json(['error' => $res['error']], 422);
    }

    /** JSON for one of the player's own runs. Another player's run id returns 404 (FR-03). */
    public function show(int $runId): ResponseInterface
    {
        $run = (new RunModel())->find($runId);
        if ($run === null) {
            return $this->json(['error' => 'Not found.'], 404);
        }
        unset($run['token'], $run['input_log']);

        return $this->json($run);
    }

    /** A recorded run to race: ?source=me (own best of the season) or ?source=top (the league's #1). */
    public function ghost(): ResponseInterface
    {
        if (! $this->allow('ghost:' . $this->me()['id'], 20, 60)) {
            return $this->json(['error' => 'Slow down a little.'], 429);
        }
        $source = $this->request->getGet('source') === 'top' ? 'top' : 'me';
        $plan   = wd_plan($this->sub()['plan']);
        $g      = (new LeaderboardService())->ghost((int) $this->me()['tenant_id'], $plan['league'], $source);
        if ($g === null) {
            return $this->json(['ghost' => null]);
        }

        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON(['ghost' => $g, 'version' => RunSimulator::VERSION]);
    }
}
