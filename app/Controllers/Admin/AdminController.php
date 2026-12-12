<?php

namespace App\Controllers\Admin;

use App\Controllers\WdController;
use App\Libraries\SubscriptionService;

/** Base for the admin console. Cross-tenant by design: models are used with forAdmin() / plain queries. */
abstract class AdminController extends WdController
{
    protected function admin(string $view, array $data = []): string
    {
        return view($view, array_merge(['me' => $this->me()], $data));
    }

    /** Effective plan state for a subscription row (no writes). */
    protected function stateOf(array $subRow): array
    {
        return (new SubscriptionService())->state($subRow, wd_now());
    }

    /** Midnight (Manila) of the current day as a UTC timestamp. */
    protected function todayStart(): int
    {
        $tz = new \DateTimeZone(config(\Config\Plans::class)->timezone);

        return (new \DateTimeImmutable('today', $tz))->setTimestamp(wd_now())->setTime(0, 0)->getTimestamp();
    }
}
