<?php

namespace App\Models;

use CodeIgniter\Model;

/** Power-up catalog (shared, not tenant data). */
class PowerupModel extends Model
{
    protected $table         = 'powerups';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['slug', 'name', 'description', 'price_coins', 'is_active'];
}
