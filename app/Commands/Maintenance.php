<?php

namespace App\Commands;

use App\Libraries\ChatService;
use App\Libraries\SubscriptionService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark wd:maintenance
 *
 * Safe to run any time (e.g. hourly from a cron job on Hostinger):
 *  - writes pending plan transitions (trial end, grace end, queued/paused time) to the database
 *  - deletes chat messages older than the retention window
 *  - removes old card-attempt rows and abandoned (never finished) runs
 * Access is always enforced against expires_at at request time, so skipping this job never
 * grants anyone extra time — it only keeps the stored rows tidy.
 */
class Maintenance extends BaseCommand
{
    protected $group       = 'Whisker Dash';
    protected $name        = 'wd:maintenance';
    protected $description = 'Settle subscription transitions, purge old chat and stale rows.';

    public function run(array $params)
    {
        $db   = db_connect();
        $subs = new SubscriptionService();
        $n    = 0;
        foreach ($db->table('subscriptions')->select('tenant_id')->get()->getResultArray() as $r) {
            $subs->current((int) $r['tenant_id']);
            $n++;
        }
        CLI::write("Subscriptions checked: {$n}");

        CLI::write('Chat messages purged: ' . (new ChatService())->purge());

        $db->table('card_attempts')->where('created_at <', wd_dt(wd_now() - 2 * 86400))->delete();
        $db->table('runs')->where('status', 'started')->where('started_at <', wd_dt(wd_now() - 6 * 3600))->delete();
        CLI::write('Stale rows cleaned.', 'green');
    }
}
