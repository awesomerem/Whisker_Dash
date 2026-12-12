<?php

namespace App\Models;

/** What a player holds: quantity and whether it is switched on for the next runs. */
class PlayerPowerupModel extends TenantModel
{
    protected $table         = 'player_powerups';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['tenant_id', 'powerup_id', 'qty', 'equipped'];
}
