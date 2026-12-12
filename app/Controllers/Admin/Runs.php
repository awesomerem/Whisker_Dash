<?php

namespace App\Controllers\Admin;

use App\Libraries\Audit;
use CodeIgniter\HTTP\RedirectResponse;

class Runs extends AdminController
{
    public function index(): string
    {
        $status = (string) $this->request->getGet('status');
        $page   = max(1, (int) $this->request->getGet('page'));
        $per    = 40;
        $b      = db_connect()->table('runs')->select('runs.id, runs.score, runs.duration_ms, runs.league, runs.plan_at_time, runs.validation_status, runs.validation_note, runs.ranked, runs.death_cause, runs.max_speed, runs.dogs_dodged, runs.near_misses, runs.max_streak, runs.powerups_used, runs.sim_version, runs.season_id, runs.started_at, runs.status, users.display_name, users.id AS user_id')
            ->join('users', 'users.id = runs.user_id', 'left');
        if (in_array($status, ['flagged', 'valid', 'rejected', 'pending'], true)) {
            $b->where('runs.validation_status', $status);
        }
        $total = (clone $b)->countAllResults(false);
        $rows  = $b->orderBy('runs.id', 'DESC')->limit($per, ($page - 1) * $per)->get()->getResultArray();

        return $this->admin('admin/runs', ['title' => 'Runs', 'rows' => $rows, 'status' => $status, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'total' => $total,
            'flagged' => db_connect()->table('runs')->where('validation_status', 'flagged')->countAllResults(), ]);
    }

    /** Approve (counts on the board) or reject/remove (never on any board). */
    public function decide(int $runId): RedirectResponse
    {
        $run = db_connect()->table('runs')->where('id', $runId)->get()->getRowArray();
        if ($run === null) {
            return redirect()->back()->with('error', 'Run not found.');
        }
        $approve = $this->request->getPost('action') === 'approve';
        db_connect()->table('runs')->where('id', $runId)->update([
            'validation_status' => $approve ? 'valid' : 'rejected', 'ranked' => $approve ? 1 : 0,
            'validation_note'   => trim(($run['validation_note'] ?? '') . ' | admin ' . ($approve ? 'approved' : 'rejected')),
        ]);
        if ($approve) {
            (new \App\Libraries\MilestoneService())->sync((int) $run['tenant_id'], $runId);   // pay coin milestones the run now counts toward
        }
        Audit::log((int) $this->me()['id'], $approve ? 'run.approve' : 'run.reject', 'run', $runId, 'score ' . $run['score']);

        return redirect()->back()->with('success', $approve ? 'Run approved and added to the leaderboard.' : 'Run removed from the leaderboards.');
    }
}
