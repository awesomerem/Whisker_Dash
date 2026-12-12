<?php

namespace App\Models;


class UserSkinModel extends TenantModel
{
    protected $table         = 'user_skins';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['tenant_id','skin_id','price_paid','purchased_at'];
}
