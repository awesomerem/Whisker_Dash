<?php

namespace App\Models;


class SubscriptionModel extends TenantModel
{
    protected $table         = 'subscriptions';
    protected $primaryKey    = 'tenant_id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['tenant_id','plan_key','is_trial','started_at','expires_at','banked_seconds','queued_hours','updated_at'];
}
