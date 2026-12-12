<?php

namespace App\Models;


class RunModel extends TenantModel
{
    protected $table         = 'runs';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['tenant_id','user_id','token','seed','status','validation_status','validation_note','plan_at_time','league','ranked','skin_id','score','duration_ms','max_speed','obstacles_spawned','death_cause','input_log','client_info','started_at','ended_at','sim_version','season_id','dogs_dodged','near_misses','max_streak','powerups','powerups_used'];
}
