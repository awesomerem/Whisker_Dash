<?php

namespace App\Models;

use CodeIgniter\Model;

class SeasonModel extends Model
{
    protected $table         = 'seasons';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['name', 'status', 'starts_at', 'ends_at'];
}
