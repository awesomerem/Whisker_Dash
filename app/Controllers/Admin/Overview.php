<?php

namespace App\Controllers\Admin;

class Overview extends AdminController
{
    public function index(): string
    {
        $db  = db_connect();
        $now = wd_now();

        // plan mix + trial / grace counts (computed from subscription rows with the same rules the app enforces)
        $mix   = ['free' => 0, 'regular' => 0, 'premium' => 0];
        $trial = $grace = 0;
        foreach ($db->table('subscriptions')->select('subscriptions.*')->join('tenants', 'tenants.id = subscriptions.tenant_id')->where('tenants.status', 'active')
            ->join('users', "users.tenant_id = subscriptions.tenant_id AND users.role = 'tenant_admin'")->get()->getResultArray() as $row) {
            $st = $this->stateOf($row);
            $mix[$st['plan']]++;
            $trial += $st['status'] === 'trialing' ? 1 : 0;
            $grace += $st['status'] === 'grace' ? 1 : 0;
        }

        // last 14 days (Manila calendar days)
        $days = $runsPerDay = $signups = [];
        for ($i = 13; $i >= 0; $i--) {
            $d        = wd_today($now - $i * 86400);
            $days[]   = $d;
            $runsPerDay[$d] = 0;
            $signups[$d]    = 0;
        }
        $since = wd_dt($now - 15 * 86400);
        foreach ($db->table('runs')->select('started_at')->where('started_at >=', $since)->get()->getResultArray() as $r) {
            $k = wd_local($r['started_at'], 'Y-m-d');
            if (isset($runsPerDay[$k])) {
                $runsPerDay[$k]++;
            }
        }
        foreach ($db->table('users')->select('created_at')->where('created_at >=', $since)->where('role', 'tenant_admin')->get()->getResultArray() as $r) {
            $k = wd_local($r['created_at'], 'Y-m-d');
            if (isset($signups[$k])) {
                $signups[$k]++;
            }
        }

        $monthStart = wd_dt(strtotime(gmdate('Y-m-01 00:00:00', $now)));
        $dayStart   = wd_dt($this->todayStart());

        return $this->admin('admin/overview', [
            'title'  => 'Admin overview',
            'cards'  => [
                'players'  => $db->table('users')->where('role', 'tenant_admin')->where('status', 'active')->countAllResults(),
                'trial'    => $trial,
                'grace'    => $grace,
                'active24' => $db->table('users')->where('last_login_at >=', wd_dt($now - 86400))->countAllResults(),
                'runs'     => $db->table('runs')->where('started_at >=', $dayStart)->countAllResults(),
                'redeemed' => $db->table('access_cards')->where('status', 'redeemed')->where('redeemed_at >=', $monthStart)->countAllResults(),
                'revenue'  => (float) ($db->table('payments')->selectSum('amount', 'total')->where('status', 'succeeded')->get()->getRow('total') ?? 0),
            ],
            'mix'    => $mix,
            'days'   => array_map(static fn ($d) => substr($d, 5), $days),
            'runsPerDay' => array_values($runsPerDay),
            'signups'    => array_values($signups),
            'alerts' => [
                'reports' => $db->table('chat_reports')->where('status', 'open')->countAllResults(),
                'flagged' => $db->table('runs')->where('validation_status', 'flagged')->countAllResults(),
                'db'      => 'ok',
            ],
        ]);
    }
}
