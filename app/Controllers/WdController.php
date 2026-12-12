<?php

namespace App\Controllers;

use App\Libraries\Auth;
use App\Libraries\CoinService;
use App\Libraries\SubscriptionService;
use CodeIgniter\HTTP\ResponseInterface;

/** Shared helpers for every Whisker Dash controller. */
abstract class WdController extends BaseController
{
    protected function me(): array
    {
        $u = Auth::user();
        if ($u === null) {
            throw new \RuntimeException('Route is missing the auth filter.');
        }

        return $u;
    }

    /** Subscription state of the logged-in player. */
    protected function sub(): array
    {
        return (new SubscriptionService())->current((int) $this->me()['tenant_id']);
    }

    /** Render a page inside the layout, with the data every page needs (nav, plan badge, coins). */
    protected function page(string $view, array $data = []): string
    {
        if (Auth::user() === null && session()->get('uid')) {
            Auth::load((int) session()->get('uid'));
        }
        $user   = Auth::user();
        $common = ['me' => $user, 'navSub' => null, 'navCoins' => 0];
        if ($user !== null) {
            $common['navSub']   = (new SubscriptionService())->current((int) $user['tenant_id']);
            $common['navCoins'] = (new CoinService())->balance((int) $user['tenant_id']);
        }

        return view($view, array_merge($common, $data));
    }

    protected function json(array $data, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON($data);
    }

    /** Token-bucket style limit; returns true if the request may go on. */
    protected function allow(string $key, int $capacity, int $seconds = 60): bool
    {
        return service('throttler')->check(md5($key), $capacity, $seconds);
    }

    protected function ip(): string
    {
        return $this->request->getIPAddress();
    }
}
