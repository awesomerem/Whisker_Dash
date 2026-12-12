<?php

namespace App\Models;


class UsageDailyModel extends TenantModel
{
    protected $table         = 'usage_daily';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['tenant_id','day','runs_started'];
}
