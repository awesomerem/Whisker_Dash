<?php

namespace App\Controllers;

use App\Libraries\Auth;
use App\Libraries\CardService;
use App\Libraries\CoinService;
use App\Libraries\LeaderboardService;
use App\Libraries\SkinService;
use App\Models\CoinLedgerModel;
use App\Models\InvoiceModel;
use App\Models\PaymentModel;
use App\Models\RunModel;
use App\Models\UserModel;
use App\Models\UserSkinModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Plans;

class Profile extends WdController
{
    public function index(): string
    {
        $me  = $this->me();
        $tid = (int) $me['tenant_id'];
        $sub = $this->sub();

        $invoices = (new InvoiceModel())->orderBy('id', 'DESC')->findAll(20);
        $payments = [];
        foreach ((new PaymentModel())->findAll() as $p) {
            $payments[(int) $p['invoice_id']] = $p;
        }

        return $this->page('player/profile', [
            'title'    => 'Profile',
            'sub'      => $sub,
            'plan'     => wd_plan($sub['plan']),
            'stats'    => (new LeaderboardService())->stats($tid),
            'invoices' => $invoices,
            'payments' => $payments,
            'ledger'   => (new CoinLedgerModel())->orderBy('id', 'DESC')->findAll(10),
            'runs'     => (new RunModel())->orderBy('id', 'DESC')->findAll(15),
            'cfg'      => config(Plans::class),
            'skin'     => (new SkinService())->equipped($tid, $sub['plan']),
            'badges'   => (new \App\Libraries\SeasonService())->badgesFor($tid),
        ]);
    }

    public function update(): RedirectResponse
    {
        $me     = $this->me();
        $action = (string) $this->request->getPost('action');
        $users  = new UserModel();

        if ($action === 'privacy') {
            $users->update((int) $me['id'], ['leaderboard_optout' => $this->request->getPost('optout') ? 1 : 0]);

            return redirect()->to('/profile#privacy')->with('success', 'Privacy setting saved.');
        }

        if ($action === 'name') {
            $name = trim((string) $this->request->getPost('display_name'));
            if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{2,19}$/', $name)) {
                return redirect()->to('/profile#account')->with('error', 'Display name: 3–20 characters, letters, numbers, spaces, _ or -.');
            }
            $taken = db_connect()->table('users')->where('LOWER(display_name) = ' . db_connect()->escape(strtolower($name)), null, false)->where('id !=', $me['id'])->countAllResults();
            if ($taken > 0 || in_array(strtolower($name), ['admin', 'administrator', 'moderator', 'system', 'staff'], true)) {
                return redirect()->to('/profile#account')->with('error', 'That display name is not available.');
            }
            $users->update((int) $me['id'], ['display_name' => $name]);

            return redirect()->to('/profile#account')->with('success', 'Display name updated.');
        }

        if ($action === 'password') {
            $new = (string) $this->request->getPost('new_password');
            if (! password_verify((string) $this->request->getPost('current_password'), $me['password_hash'])) {
                return redirect()->to('/profile#account')->with('error', 'Your current password is incorrect.');
            }
            if (strlen($new) < 8 || strlen($new) > 72 || ! preg_match('/[A-Za-z]/', $new) || ! preg_match('/\d/', $new)) {
                return redirect()->to('/profile#account')->with('error', 'New password: 8–72 characters with at least one letter and one number.');
            }
            $users->update((int) $me['id'], ['password_hash' => password_hash($new, PASSWORD_DEFAULT)]);

            return redirect()->to('/profile#account')->with('success', 'Password changed.');
        }

        return redirect()->to('/profile');
    }

    public function redeem(): RedirectResponse
    {
        if (! $this->allow('redeem:' . $this->me()['id'], 20, 60)) {
            return redirect()->to('/profile#redeem')->with('error', 'Slow down a little.');
        }
        $res = (new CardService())->redeem($this->me(), (string) $this->request->getPost('code'));

        return redirect()->to('/profile#redeem')->with($res['ok'] ? 'success' : 'error', $res['ok'] ? ($res['card']['label'] . ' redeemed. ' . $res['message']) : $res['error']);
    }

    // ---- FR-11: export ----

    private function bundle(): array
    {
        $me  = $this->me();
        $tid = (int) $me['tenant_id'];
        $sub = $this->sub();
        $runs = (new RunModel())->orderBy('id')->findAll();
        foreach ($runs as &$r) {
            unset($r['token']);
        }

        return [
            'exported_at'  => gmdate('c'),
            'profile'      => ['email' => $me['email'], 'display_name' => $me['display_name'], 'created_at' => $me['created_at'], 'leaderboard_optout' => (bool) $me['leaderboard_optout']],
            'subscription' => ['plan' => $sub['plan'], 'status' => $sub['status'], 'expires_at' => $sub['expires_at'] ? gmdate('c', $sub['expires_at']) : null],
            'coin_balance' => (new CoinService())->balance($tid),
            'invoices'     => (new InvoiceModel())->orderBy('id')->findAll(),
            'payments'     => (new PaymentModel())->orderBy('id')->findAll(),
            'coin_ledger'  => (new CoinLedgerModel())->orderBy('id')->findAll(),
            'owned_skins'  => (new UserSkinModel())->findAll(),
            'season_badges' => (new \App\Models\SeasonAwardModel())->findAll(),
            'powerups'     => (new \App\Models\PlayerPowerupModel())->findAll(),
            'bonus_awards' => (new \App\Models\MilestoneAwardModel())->findAll(),
            'runs'         => $runs,
            'chat_messages' => db_connect()->table('chat_messages')->select('id, body, hidden, created_at')->where('user_id', $me['id'])->orderBy('id')->get()->getResultArray(),
        ];
    }

    public function export(): ResponseInterface
    {
        $data   = $this->bundle();
        $format = $this->request->getGet('format') === 'csv' ? 'csv' : 'json';

        if ($format === 'json') {
            return $this->response->setHeader('Content-Disposition', 'attachment; filename="whiskerdash-export.json"')
                ->setJSON($data)->setBody(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        $table = (string) $this->request->getGet('table');
        $rows  = match ($table) {
            'invoices' => $data['invoices'], 'payments' => $data['payments'], 'ledger' => $data['coin_ledger'], 'chat' => $data['chat_messages'], default => $data['runs'],
        };
        $table = in_array($table, ['invoices', 'payments', 'ledger', 'chat'], true) ? $table : 'runs';
        $out   = fopen('php://temp', 'r+');
        if ($rows !== []) {
            fputcsv($out, array_keys($rows[0]));
            foreach ($rows as $row) {
                // neutralise spreadsheet formula injection in text cells
                fputcsv($out, array_map(static fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $row));
            }
        }
        rewind($out);

        return $this->response->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="whiskerdash-' . $table . '.csv"')->setBody((string) stream_get_contents($out));
    }

    /** Delete account: personal data is erased; billing records stay (detached from any identity). */
    public function delete(): RedirectResponse
    {
        $me = $this->me();
        if (! password_verify((string) $this->request->getPost('password'), $me['password_hash']) || $this->request->getPost('confirm') !== 'DELETE') {
            return redirect()->to('/profile#privacy')->with('error', 'To delete your account enter your password and type DELETE.');
        }
        $tid = (int) $me['tenant_id'];
        $db  = db_connect();
        $db->transStart();
        $db->table('runs')->where('tenant_id', $tid)->delete();
        $db->table('user_skins')->where('tenant_id', $tid)->delete();
        $db->table('player_powerups')->where('tenant_id', $tid)->delete();
        $db->table('milestone_awards')->where('tenant_id', $tid)->delete();
        $db->table('season_awards')->where('tenant_id', $tid)->delete();
        $db->table('usage_daily')->where('tenant_id', $tid)->delete();
        $db->table('coin_ledger')->where('tenant_id', $tid)->delete();
        $db->table('card_attempts')->where('user_id', $me['id'])->delete();
        $db->table('chat_reports')->where('reporter_id', $me['id'])->delete();
        $db->table('chat_messages')->where('user_id', $me['id'])->update(['user_id' => null, 'display_name' => 'Deleted player', 'tenant_id' => 0, 'badge' => null]);
        $db->table('subscriptions')->where('tenant_id', $tid)->update(['plan_key' => 'free', 'expires_at' => null, 'banked_seconds' => 0, 'queued_hours' => 0]);
        $db->table('users')->where('id', $me['id'])->update([
            'email' => 'deleted-' . $me['id'] . '-' . bin2hex(random_bytes(4)) . '@deleted.invalid', 'password_hash' => '!', 'display_name' => 'deleted-' . $me['id'],
            'status' => 'deleted', 'verify_token' => null,
        ]);
        $db->table('tenants')->where('id', $tid)->update(['status' => 'deleted', 'name' => 'deleted', 'coin_balance' => 0]);
        $db->transComplete();

        (new Auth())->logout();

        return redirect()->to('/')->with('success', 'Your account and personal data have been deleted.');
    }

    // ---- ID-addressed JSON (used by the isolation test: another player's id must return 404) ----

    public function invoice(int $id): ResponseInterface
    {
        $row = (new InvoiceModel())->find($id);

        return $row ? $this->json($row) : $this->json(['error' => 'Not found.'], 404);
    }

    public function ledgerEntry(int $id): ResponseInterface
    {
        $row = (new CoinLedgerModel())->find($id);

        return $row ? $this->json($row) : $this->json(['error' => 'Not found.'], 404);
    }
}
