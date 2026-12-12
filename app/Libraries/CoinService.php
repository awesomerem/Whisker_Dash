<?php

namespace App\Libraries;

use App\Models\CoinLedgerModel;

/**
 * Paw Coins. The balance lives on the tenant row for fast reads; every change
 * is also written to coin_ledger (credit / purchase / adjust) with balance_after.
 * Call inside a DB transaction when combined with other writes.
 */
class CoinService
{
    public function balance(int $tenantId): int
    {
        return (int) db_connect()->table('tenants')->select('coin_balance')->where('id', $tenantId)->get()->getRow('coin_balance');
    }

    public function credit(int $tenantId, int $amount, string $type, ?string $ref = null): int
    {
        $db = db_connect();
        $db->query('UPDATE tenants SET coin_balance = coin_balance + ? WHERE id = ?', [$amount, $tenantId]);
        $balance = $this->balance($tenantId);
        CoinLedgerModel::forTenant($tenantId)->insert([
            'type' => $type, 'amount' => $amount, 'balance_after' => $balance, 'ref' => $ref, 'created_at' => wd_dt(),
        ], false);

        return $balance;
    }

    /** Atomic spend: returns the new balance, or null when the player cannot afford it. */
    public function spend(int $tenantId, int $amount, string $ref): ?int
    {
        $db = db_connect();
        $db->query('UPDATE tenants SET coin_balance = coin_balance - ? WHERE id = ? AND coin_balance >= ?', [$amount, $tenantId, $amount]);
        if ($db->affectedRows() !== 1) {
            return null;
        }
        $balance = $this->balance($tenantId);
        CoinLedgerModel::forTenant($tenantId)->insert([
            'type' => 'purchase', 'amount' => -$amount, 'balance_after' => $balance, 'ref' => $ref, 'created_at' => wd_dt(),
        ], false);

        return $balance;
    }
}
