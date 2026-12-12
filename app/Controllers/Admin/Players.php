<?php

namespace App\Controllers\Admin;

use App\Libraries\Audit;
use App\Libraries\LeaderboardService;
use CodeIgniter\HTTP\RedirectResponse;

class Players extends AdminController
{
    public function index(): string
    {
        $db   = db_connect();
        $q    = trim((string) $this->request->getGet('q'));
        $plan = (string) $this->request->getGet('plan');
        $stat = (string) $this->request->getGet('status');
        $page = max(1, (int) $this->request->getGet('page'));
        $per  = 25;

        $b = $db->table('users')->select('users.id, users.email, users.display_name, users.created_at, users.last_login_at, tenants.status AS tenant_status, tenants.coin_balance, '
            . 'subscriptions.plan_key, subscriptions.is_trial, subscriptions.expires_at, subscriptions.banked_seconds, subscriptions.queued_hours, subscriptions.started_at, subscriptions.tenant_id')
            ->join('tenants', 'tenants.id = users.tenant_id')->join('subscriptions', 'subscriptions.tenant_id = users.tenant_id', 'left')
            ->where('users.role', 'tenant_admin')->where('users.status !=', 'deleted');
        if ($q !== '') {
            $b->groupStart()->like('users.email', $q)->orLike('users.display_name', $q)->groupEnd();
        }
        if (in_array($plan, ['free', 'regular', 'premium'], true)) {
            $b->where('subscriptions.plan_key', $plan);
        }
        if ($stat === 'suspended') {
            $b->where('tenants.status', 'suspended');
        }
        $total = (clone $b)->countAllResults(false);
        $rows  = $b->orderBy('users.id', 'DESC')->limit($per, ($page - 1) * $per)->get()->getResultArray();
        foreach ($rows as &$r) {
            $r['state'] = $this->stateOf($r + ['plan_key' => $r['plan_key'] ?? 'free']);
        }

        return $this->admin('admin/players', [
            'title' => 'Players', 'rows' => $rows, 'q' => $q, 'plan' => $plan, 'status' => $stat, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'total' => $total,
        ]);
    }

    public function show(int $userId): string|RedirectResponse
    {
        $db   = db_connect();
        $user = $db->table('users')->where('id', $userId)->get()->getRowArray();
        if ($user === null || $user['role'] !== 'tenant_admin') {
            return redirect()->to('/admin/players')->with('error', 'Player not found.');
        }
        $tid    = (int) $user['tenant_id'];
        $tenant = $db->table('tenants')->where('id', $tid)->get()->getRowArray();
        $subRow = $db->table('subscriptions')->where('tenant_id', $tid)->get()->getRowArray() ?? ['tenant_id' => $tid, 'plan_key' => 'free', 'is_trial' => 0, 'expires_at' => null, 'banked_seconds' => 0, 'queued_hours' => 0];

        return $this->admin('admin/player', [
            'title'    => $user['display_name'],
            'u'        => $user,
            'tenant'   => $tenant,
            'state'    => $this->stateOf($subRow),
            'stats'    => (new LeaderboardService())->stats($tid),
            'runs'     => $db->table('runs')->where('tenant_id', $tid)->orderBy('id', 'DESC')->limit(20)->get()->getResultArray(),
            'invoices' => $db->table('invoices')->where('tenant_id', $tid)->orderBy('id', 'DESC')->limit(20)->get()->getResultArray(),
            'ledger'   => $db->table('coin_ledger')->where('tenant_id', $tid)->orderBy('id', 'DESC')->limit(15)->get()->getResultArray(),
            'skins'    => $db->table('user_skins')->select('skins.name, user_skins.price_paid, user_skins.purchased_at')->join('skins', 'skins.id = user_skins.skin_id')->where('user_skins.tenant_id', $tid)->get()->getResultArray(),
            'chat'     => $db->table('chat_messages')->where('user_id', $userId)->orderBy('id', 'DESC')->limit(15)->get()->getResultArray(),
            'modlog'   => $db->table('moderation_log')->where('target_type', 'user')->where('target_id', $userId)->orderBy('id', 'DESC')->limit(15)->get()->getResultArray(),
        ]);
    }

    public function status(int $userId): RedirectResponse
    {
        $db   = db_connect();
        $user = $db->table('users')->where('id', $userId)->get()->getRowArray();
        if ($user === null || $user['role'] !== 'tenant_admin') {
            return redirect()->to('/admin/players')->with('error', 'Player not found.');
        }
        $suspend = $this->request->getPost('action') === 'suspend';
        $db->table('tenants')->where('id', $user['tenant_id'])->update(['status' => $suspend ? 'suspended' : 'active']);
        Audit::log((int) $this->me()['id'], $suspend ? 'player.suspend' : 'player.reactivate', 'user', $userId, (string) $this->request->getPost('reason'));

        return redirect()->to('/admin/players/' . $userId)->with('success', $suspend ? 'Player suspended. They can no longer log in.' : 'Player reactivated.');
    }
}
