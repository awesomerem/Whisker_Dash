<?php

namespace App\Models;


class CoinLedgerModel extends TenantModel
{
    protected $table         = 'coin_ledger';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['tenant_id','type','amount','balance_after','ref','created_at'];
}
