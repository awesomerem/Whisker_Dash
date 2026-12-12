<?php

namespace App\Libraries;

use App\Models\SubscriptionModel;
use Config\Plans;

/**
 * Access-time rules. One row per tenant holds the paid plan and its expires_at;
 * "now" is compared against it on EVERY gated action (no ticking counters).
 *
 *  status      meaning
 *  trialing    7-day trial, Regular benefits
 *  active      paid time left
 *  grace       paid time ran out < graceHours ago: benefits kept, upgrade prompt shown
 *  free        no paid time (never paid, trial over, or grace over)
 *
 * Time rules (see Terms):
 *  - same-plan card          adds cardHours to the existing expires_at
 *  - Premium card on Regular Premium starts now; remaining Regular time is paused ("banked")
 *  - Regular card on Premium queued; starts when Premium ends
 */
class SubscriptionService
{
    private Plans $cfg;

    public function __construct(?Plans $cfg = null)
    {
        $this->cfg = $cfg ?? config(Plans::class);
    }

    /** Start the free trial for a brand-new tenant. */
    public function startTrial(int $tenantId, ?int $now = null): void
    {
        $now ??= Clock::now();
        SubscriptionModel::forTenant($tenantId)->insert([
            'tenant_id'      => $tenantId,
            'plan_key'       => 'regular',
            'is_trial'       => 1,
            'started_at'     => wd_dt($now),
            'expires_at'     => wd_dt($now + $this->cfg->trialHours * 3600),
            'banked_seconds' => 0,
            'queued_hours'   => 0,
            'updated_at'     => wd_dt($now),
        ], false);
    }

    /** Give a tenant a plan with a fixed end date (used for the platform admin account). */
    public function grant(int $tenantId, string $plan, int $expiresAt): void
    {
        $model = SubscriptionModel::forTenant($tenantId);
        $data  = ['plan_key' => $plan, 'is_trial' => 0, 'started_at' => wd_dt(), 'expires_at' => wd_dt($expiresAt),
            'banked_seconds' => 0, 'queued_hours' => 0, 'updated_at' => wd_dt(), ];
        if ($model->find($tenantId)) {
            $model->update($tenantId, $data);
        } else {
            $model->insert(['tenant_id' => $tenantId] + $data, false);
        }
    }

    /**
     * Pure function: apply pending transitions to a subscription row.
     * (trial end -> free; Premium end -> paused/queued Regular time resumes)
     *
     * @param array<string,mixed> $row
     *
     * @return array<string,mixed>
     */
    public function settle(array $row, int $now): array
    {
        for ($i = 0; $i < 5; $i++) {
            if ($row['plan_key'] === 'free' || empty($row['expires_at'])) {
                break;
            }
            $exp = wd_ts($row['expires_at']);
            if ($now < $exp) {
                break;
            }
            if ((int) $row['is_trial'] === 1) {          // trial over: straight to Free, no grace
                $row['plan_key']   = 'free';
                $row['is_trial']   = 0;
                $row['expires_at'] = null;

                break;
            }
            $extra = (int) $row['banked_seconds'] + (int) $row['queued_hours'] * 3600;
            if ($row['plan_key'] === 'premium' && $extra > 0) {
                $row['plan_key']       = 'regular';
                $row['expires_at']     = wd_dt($exp + $extra);
                $row['banked_seconds'] = 0;
                $row['queued_hours']   = 0;

                continue;
            }

            break;
        }

        return $row;
    }

    /**
     * Pure function: what is this tenant entitled to right now?
     *
     * @param array<string,mixed> $row
     *
     * @return array<string,mixed>
     */
    public function state(array $row, int $now): array
    {
        $row   = $this->settle($row, $now);
        $paid  = $row['plan_key'];
        $exp   = wd_ts($row['expires_at'] ?? null);
        $grace = $this->cfg->graceHours * 3600;

        $status    = 'free';
        $effective = 'free';
        $remaining = 0;
        $graceEnds = null;

        if ($paid !== 'free' && $exp !== null) {
            if ($now < $exp) {
                $status    = ((int) $row['is_trial'] === 1) ? 'trialing' : 'active';
                $effective = $paid;
                $remaining = $exp - $now;
            } elseif ($now < $exp + $grace) {
                $status    = 'grace';
                $effective = $paid;
                $graceEnds = $exp + $grace;
            }
        }

        return [
            'row'            => $row,
            'plan'           => $effective,
            'plan_name'      => wd_plan($effective)['name'],
            'paid_plan'      => $paid,
            'status'         => $status,
            'is_trial'       => $status === 'trialing',
            'expires_at'     => $exp,
            'remaining'      => $remaining,
            'grace_ends'     => $graceEnds,
            'banked_seconds' => (int) $row['banked_seconds'],
            'queued_hours'   => (int) $row['queued_hours'],
            'now'            => $now,
        ];
    }

    /** Current entitlement for a tenant; persists any due transition. */
    public function current(int $tenantId, ?int $now = null): array
    {
        $now ??= Clock::now();
        $model = SubscriptionModel::forTenant($tenantId);
        $row   = $model->find($tenantId);

        if ($row === null) {
            $row = ['tenant_id' => $tenantId, 'plan_key' => 'free', 'is_trial' => 0, 'started_at' => null, 'expires_at' => null,
                'banked_seconds' => 0, 'queued_hours' => 0, 'updated_at' => wd_dt($now), ];
            $model->insert($row, false);
        }

        $state = $this->state($row, $now);
        $new   = $state['row'];
        if ($new['plan_key'] !== $row['plan_key'] || $new['expires_at'] !== $row['expires_at'] || (int) $new['is_trial'] !== (int) $row['is_trial']) {
            $model->update($tenantId, [
                'plan_key' => $new['plan_key'], 'is_trial' => $new['is_trial'], 'expires_at' => $new['expires_at'],
                'banked_seconds' => $new['banked_seconds'], 'queued_hours' => $new['queued_hours'], 'updated_at' => wd_dt($now),
            ]);
        }

        return $state;
    }

    /**
     * Apply a redeemed plan card.
     *
     * @return array{before:array<string,mixed>,after:array<string,mixed>,note:string}
     */
    public function applyPlanCard(int $tenantId, string $plan, ?int $now = null): array
    {
        $now ??= Clock::now();
        $before = $this->current($tenantId, $now);
        $row    = $before['row'];
        $secs   = $this->cfg->cardHours * 3600;
        $hours  = $this->cfg->cardHours;
        $name   = wd_plan($plan)['name'];

        if (in_array($before['status'], ['free', 'grace'], true)) {
            // nothing active: fresh start from now
            $row = array_merge($row, ['plan_key' => $plan, 'is_trial' => 0, 'started_at' => wd_dt($now),
                'expires_at' => wd_dt($now + $secs), 'banked_seconds' => 0, 'queued_hours' => 0, ]);
            $note = "$name activated for {$hours} hours.";
        } else {
            $cur = $row['plan_key'];
            $exp = wd_ts($row['expires_at']);
            if ($cur === $plan) {
                $row['expires_at'] = wd_dt($exp + $secs);
                $row['is_trial']   = 0;
                $note              = "$name extended by {$hours} hours.";
            } elseif ($cur === 'regular' && $plan === 'premium') {
                $row['banked_seconds'] = max(0, $exp - $now);
                $row                   = array_merge($row, ['plan_key' => 'premium', 'is_trial' => 0, 'started_at' => wd_dt($now),
                    'expires_at' => wd_dt($now + $secs), ]);
                $note = 'Premium started now; your remaining Regular time is paused and resumes after Premium ends.';
            } else { // premium active, regular card
                $row['queued_hours'] = (int) $row['queued_hours'] + $hours;
                $note                = "Regular card queued: its {$hours} hours start when Premium ends.";
            }
        }

        SubscriptionModel::forTenant($tenantId)->update($tenantId, [
            'plan_key' => $row['plan_key'], 'is_trial' => $row['is_trial'], 'started_at' => $row['started_at'],
            'expires_at' => $row['expires_at'], 'banked_seconds' => $row['banked_seconds'],
            'queued_hours' => $row['queued_hours'], 'updated_at' => wd_dt($now),
        ]);

        return ['before' => $before, 'after' => $this->current($tenantId, $now), 'note' => $note];
    }
}
