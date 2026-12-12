<?php

namespace App\Filters;

use App\Libraries\Auth;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Requires a logged-in, active player and sets the tenant context for the request. */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $uid  = session()->get('uid');
        $user = $uid ? Auth::load((int) $uid) : null;

        if ($user === null) {
            if ($uid) {
                session()->destroy();
            }
            if (str_starts_with($request->getUri()->getPath(), 'api/') || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
                return service('response')->setStatusCode(401)->setJSON(['error' => 'Please log in again.', 'login' => true]);
            }

            return redirect()->to('/login')->with('error', 'Please log in to continue.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
