<?php

namespace App\Models;


class InvoiceModel extends TenantModel
{
    protected $table         = 'invoices';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['tenant_id','number','description','amount','status','issued_at'];
}
