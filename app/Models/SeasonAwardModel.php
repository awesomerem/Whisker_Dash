<?php

namespace App\Models;

/** Season podium badges (top 3 per league) and any exclusive skin granted with them. */
class SeasonAwardModel extends TenantModel
{
    protected $table         = 'season_awards';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['season_id', 'tenant_id', 'league', 'rank', 'skin_id', 'created_at'];
}
