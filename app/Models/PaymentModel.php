<?php

namespace App\Models;


class PaymentModel extends TenantModel
{
    protected $table         = 'payments';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['tenant_id','invoice_id','method','reference','amount','status','paid_at'];
}
