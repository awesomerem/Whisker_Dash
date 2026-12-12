<?php

namespace App\Controllers\Admin;

use App\Libraries\Audit;
use App\Libraries\CardService;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Plans;

class Cards extends AdminController
{
    public function index(): string
    {
        $db      = db_connect();
        $batches = $db->table('access_batches')->select('access_batches.*, users.display_name AS creator')->join('users', 'users.id = access_batches.created_by', 'left')
            ->orderBy('access_batches.id', 'DESC')->limit(30)->get()->getResultArray();
        foreach ($batches as &$b) {
            $counts = [];
            foreach ($db->table('access_cards')->select('status, COUNT(*) AS n')->where('batch_id', $b['id'])->groupBy('status')->get()->getResultArray() as $c) {
                $counts[$c['status']] = (int) $c['n'];
            }
            $b['counts'] = $counts;
        }

        return $this->admin('admin/cards', [
            'title'      => 'Access cards',
            'types'      => config(Plans::class)->cardTypes,
            'batches'    => $batches,
            'redemptions' => $db->table('access_cards')->select('access_cards.type, access_cards.code_hint, access_cards.redeemed_at, tenants.name AS player')
                ->join('tenants', 'tenants.id = access_cards.redeemed_by_tenant', 'left')->where('access_cards.status', 'redeemed')->orderBy('access_cards.redeemed_at', 'DESC')->limit(25)->get()->getResultArray(),
            'attempts'   => $db->table('card_attempts')->where('success', 0)->where('created_at >=', wd_dt(wd_now() - 86400))->countAllResults(),
        ]);
    }

    /** Creates a batch and shows the plain codes ONCE (they are stored hashed and cannot be shown again). */
    public function generate(): string|RedirectResponse
    {
        $type = (string) $this->request->getPost('type');
        $qty  = (int) $this->request->getPost('quantity');
        $days = (int) $this->request->getPost('expires_days');
        if (! isset(config(Plans::class)->cardTypes[$type]) || $qty < 1 || $qty > 500) {
            return redirect()->to('/admin/cards')->with('error', 'Choose a card type and a quantity between 1 and 500.');
        }
        $res = (new CardService())->generateBatch($type, $qty, (int) $this->me()['id'], $days > 0 ? wd_now() + $days * 86400 : null);
        Audit::log((int) $this->me()['id'], 'cards.generate', 'batch', $res['batch_id'], "{$qty} x {$type}");

        return $this->admin('admin/cards_generated', [
            'title' => 'Cards generated', 'codes' => $res['codes'], 'type' => config(Plans::class)->cardTypes[$type], 'typeKey' => $type, 'batchId' => $res['batch_id'],
            'expires' => $days > 0 ? wd_local(wd_now() + $days * 86400) : null,
        ]);
    }

    public function voidBatch(int $batchId): RedirectResponse
    {
        $n = (new CardService())->voidBatch($batchId);
        Audit::log((int) $this->me()['id'], 'cards.void_batch', 'batch', $batchId, "{$n} cards");

        return redirect()->to('/admin/cards')->with('success', "{$n} unused cards in batch #{$batchId} voided.");
    }

    public function voidCode(): RedirectResponse
    {
        $cs   = new CardService();
        $hash = $cs->hash((string) $this->request->getPost('code'));
        $card = db_connect()->table('access_cards')->where('code_hash', $hash)->get()->getRowArray();
        if ($card === null) {
            return redirect()->to('/admin/cards')->with('error', 'No card with that code.');
        }
        $ok = $cs->voidCard((int) $card['id']);
        Audit::log((int) $this->me()['id'], 'cards.void', 'card', (int) $card['id'], '…' . $card['code_hint']);

        return redirect()->to('/admin/cards')->with($ok ? 'success' : 'error', $ok ? 'Card voided.' : 'That card was already used or voided.');
    }
}
