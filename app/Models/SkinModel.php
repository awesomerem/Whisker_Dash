<?php

namespace App\Models;


class SkinModel extends \CodeIgniter\Model
{
    protected $table         = 'skins';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['slug','name','price_coins','body','dark','cream','accessory','is_default','is_active','created_at','bulky','patch','is_special'];
}
