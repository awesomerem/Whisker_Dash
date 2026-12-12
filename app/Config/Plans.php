<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Single source of truth for plans, entitlements, access-card types and
 * every tunable number in the billing/chat rules (NFR-05).
 *
 * Scalar values can be overridden from .env, e.g.  plans.trialHours = 24
 */
class Plans extends BaseConfig
{
    public int $trialHours = 168;            // 7 days, no card required
    public int $graceHours = 72;             // after a paid plan runs out
    public int $cardHours = 720;             // one plan card = 30 days
    public int $chatRetentionDays = 30;
    public int $chatMaxLength = 200;
    public int $chatCooldownSeconds = 3;
    public int $maxFailedRedeems = 5;        // per user, per rolling hour
    public int $minAge = 13;
    public bool $requireEmailVerification = false;  // set true once SMTP is configured
    public string $timezone = 'Asia/Manila';  // display + "runs per day" reset
    public string $currency = '₱';

    /**
     * Entitlements per plan. Every limit in the app is read from here.
     *
     * @var array<string, array<string, mixed>>
     */
    public array $plans = [
        'free' => [
            'name'             => 'Free',
            'price'            => 0,
            'runs_per_day'     => 5,        // null = unlimited
            'league'           => 'free',
            'use_bought_skins' => false,
            'all_skins'        => false,
            'buy_skins'        => false,
            'full_rankings'    => false,
            'own_rank'         => false,
            'chat_post'        => false,
            'badge'            => null,
            'support'          => 'FAQ only',
            'sla'              => 'None',
        ],
        'regular' => [
            'name'             => 'Regular',
            'price'            => 49,
            'runs_per_day'     => null,
            'league'           => 'paid',
            'use_bought_skins' => true,
            'all_skins'        => false,
            'buy_skins'        => true,
            'full_rankings'    => true,
            'own_rank'         => true,
            'chat_post'        => true,
            'badge'            => null,
            'support'          => 'Email, 2 business days',
            'sla'              => '99.0% monthly uptime',
        ],
        'premium' => [
            'name'             => 'Premium',
            'price'            => 99,
            'runs_per_day'     => null,
            'league'           => 'paid',
            'use_bought_skins' => true,
            'all_skins'        => true,      // every skin usable while Premium is active
            'buy_skins'        => false,     // shop is closed to Premium (skins are included)
            'full_rankings'    => true,
            'own_rank'         => true,
            'chat_post'        => true,
            'badge'            => 'PRO',
            'support'          => 'Email, 1 business day',
            'sla'              => '99.5% monthly uptime',
        ],
    ];

    /**
     * Prepaid access-card products sold through resellers.
     *
     * @var array<string, array<string, mixed>>
     */
    public array $cardTypes = [
        'regular_30' => ['label' => 'Regular · 30 days',  'kind' => 'plan',  'plan' => 'regular', 'price' => 49],
        'premium_30' => ['label' => 'Premium · 30 days',  'kind' => 'plan',  'plan' => 'premium', 'price' => 99],
        'coins_100'  => ['label' => '100 Paw Coins',      'kind' => 'coins', 'coins' => 100,      'price' => 20],
        'coins_250'  => ['label' => '250 Paw Coins',      'kind' => 'coins', 'coins' => 250,      'price' => 45],
        'coins_500'  => ['label' => '500 Paw Coins',      'kind' => 'coins', 'coins' => 500,      'price' => 80],
    ];

    /**
     * Coin milestones (hidden from players, not announced anywhere in the UI).
     * Lifetime totals from valid runs: thresholds run 100, 500, 1 000, 5 000, 10 000, 50 000 ... (x5, x2, x5 ...).
     * Tier 1 pays milestoneCoins[0], tier 2 milestoneCoins[1] ...; beyond the list each tier pays
     * the last value + milestoneCoinStep per extra tier. Applies to both tracks: score and dogs dodged.
     *
     * @var list<int>
     */
    public array $milestoneCoins = [1, 2, 3, 5, 8, 12, 20];
    public int $milestoneCoinStep = 10;

    /** Most of one power-up a player may hold. */
    public int $powerupMax = 9;

    /** Words blocked in global chat (extend as needed). */
    public array $blockedWords = ['fuck', 'shit', 'bitch', 'asshole', 'putang', 'gago', 'tangina', 'bobo', 'tarantado'];
}
