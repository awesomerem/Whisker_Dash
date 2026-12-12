<?php

namespace App\Models;

/** One row per coin milestone a player has been paid for (unique per tenant + track + threshold). */
class MilestoneAwardModel extends TenantModel
{
    protected $table         = 'milestone_awards';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['tenant_id', 'track', 'threshold', 'coins', 'run_id', 'created_at'];
}
