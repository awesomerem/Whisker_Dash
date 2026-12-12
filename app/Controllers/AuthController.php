<?php

namespace App\Controllers;

use App\Libraries\Auth;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Plans;

class AuthController extends WdController
{
    public function login(): string
    {
        return $this->page('auth/login', ['title' => 'Log in']);
    }

    public function attempt(): RedirectResponse
    {
        $email = (string) $this->request->getPost('email');
        if (! $this->allow('login:' . $this->ip() . ':' . Auth::normalizeEmail($email), 8, 60)) {
            return redirect()->back()->withInput()->with('error', 'Too many attempts. Please wait a minute and try again.');
        }

        $auth = new Auth();
        $res  = $auth->attempt($email, (string) $this->request->getPost('password'));
        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('error', $res['error']);
        }
        $auth->login($res['user']);

        return redirect()->to($res['user']['role'] === 'platform_admin' ? '/admin' : '/dashboard');
    }

    public function register(): string
    {
        return $this->page('auth/register', ['title' => 'Create your account', 'cfg' => config(Plans::class)]);
    }

    public function store(): RedirectResponse|string
    {
        if (! $this->allow('register:' . $this->ip(), 10, 3600)) {
            return redirect()->back()->withInput()->with('error', 'Too many sign-ups from this network. Try again later.');
        }

        $auth = new Auth();
        $res  = $auth->register(
            (string) $this->request->getPost('email'),
            (string) $this->request->getPost('display_name'),
            (string) $this->request->getPost('password'),
            (bool) $this->request->getPost('age'),
            (bool) $this->request->getPost('terms'),
        );
        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('errors', $res['errors']);
        }

        if (isset($res['verify_url'])) {
            // development convenience: with no SMTP configured the link is also written to writable/logs/mail.log
            return $this->page('auth/check_email', [
                'title' => 'Check your email', 'email' => $res['user']['email'],
                'devLink' => ENVIRONMENT !== 'production' ? $res['verify_url'] : null,
            ]);
        }
        $auth->login($res['user']);

        return redirect()->to('/dashboard')->with('success', 'Welcome to Whisker Dash! Your 7-day free trial has started — no card needed.');
    }

    public function verify(string $token): RedirectResponse
    {
        $ok = (new Auth())->verify($token);

        return redirect()->to('/login')->with($ok ? 'success' : 'error', $ok ? 'Email verified — you can log in now.' : 'That verification link is invalid or already used.');
    }

    public function logout(): RedirectResponse
    {
        (new Auth())->logout();

        return redirect()->to('/')->with('success', 'You have been logged out.');
    }
}
