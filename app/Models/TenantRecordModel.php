<?php

namespace App\Models;


class TenantRecordModel extends \CodeIgniter\Model
{
    protected $table         = 'tenants';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['name','status','coin_balance','equipped_skin_id','created_at'];
}
