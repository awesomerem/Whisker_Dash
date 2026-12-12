<?php

namespace App\Libraries;

use App\Models\TenantRecordModel;
use App\Models\UserModel;
use Config\Plans;

/**
 * Accounts: registration (creates the tenant + trial), login, session, roles.
 * Two roles: platform_admin (operators) and tenant_admin (the player who owns the account).
 */
class Auth
{
    private static ?array $user = null;

    public static function user(): ?array
    {
        return self::$user;
    }

    public static function isAdmin(): bool
    {
        return (self::$user['role'] ?? '') === 'platform_admin';
    }

    public static function forget(): void
    {
        self::$user = null;
        TenantContext::set(null);
    }

    /** Load the logged-in user for this request and set the tenant context. */
    public static function load(int $userId): ?array
    {
        $user = (new UserModel())->find($userId);
        if ($user === null || $user['status'] !== 'active') {
            return null;
        }
        $tenant = (new TenantRecordModel())->find((int) $user['tenant_id']);
        if ($tenant === null || $tenant['status'] !== 'active') {
            return null;
        }
        self::$user = $user;
        TenantContext::set((int) $user['tenant_id']);

        return $user;
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /**
     * @return array{ok:bool,errors?:array<string,string>,user?:array<string,mixed>,verify_url?:string}
     */
    public function register(string $email, string $displayName, string $password, bool $ageOk, bool $termsOk): array
    {
        $cfg    = config(Plans::class);
        $email  = self::normalizeEmail($email);
        $name   = trim($displayName);
        $errors = [];

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{2,19}$/', $name)) {
            $errors['display_name'] = 'Display name: 3–20 characters, letters, numbers, spaces, _ or -.';
        } elseif (in_array(strtolower($name), ['admin', 'administrator', 'moderator', 'system', 'whisker dash', 'staff'], true)) {
            $errors['display_name'] = 'That display name is reserved.';
        }
        if (strlen($password) < 8 || strlen($password) > 72 || ! preg_match('/[A-Za-z]/', $password) || ! preg_match('/\d/', $password)) {
            $errors['password'] = 'Password: 8–72 characters with at least one letter and one number.';
        }
        if (! $ageOk) {
            $errors['age'] = "You must confirm you are at least {$cfg->minAge} years old.";
        }
        if (! $termsOk) {
            $errors['terms'] = 'Please accept the Terms of Service and Privacy Notice.';
        }

        $db = db_connect();
        if (! isset($errors['email']) && $db->table('users')->where('email', $email)->countAllResults() > 0) {
            $errors['email'] = 'An account with this email already exists.';
        }
        if (! isset($errors['display_name']) && $db->table('users')->where('LOWER(display_name) = ' . $db->escape(strtolower($name)), null, false)->countAllResults() > 0) {
            $errors['display_name'] = 'That display name is taken.';
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }

        $needsVerify = $cfg->requireEmailVerification;
        $token       = $needsVerify ? bin2hex(random_bytes(24)) : null;
        $now         = wd_dt();

        try {
            $db->transStart();
            $tenantId = (new TenantRecordModel())->insert([
                'name' => $name, 'status' => 'active', 'coin_balance' => 0,
                'equipped_skin_id' => (new SkinService())->defaultSkin()['id'] ?? null, 'created_at' => $now,
            ]);
            $userId = (new UserModel())->insert([
                'tenant_id' => $tenantId, 'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'display_name' => $name, 'role' => 'tenant_admin', 'status' => 'active',
                'email_verified_at' => $needsVerify ? null : $now, 'verify_token' => $token,
                'age_confirmed_at' => $now, 'created_at' => $now,
            ]);
            (new SubscriptionService($cfg))->startTrial((int) $tenantId);
            $db->transComplete();
        } catch (\Throwable $e) {
            log_message('error', 'Registration failed: ' . $e->getMessage());

            return ['ok' => false, 'errors' => ['email' => 'Could not create the account (the email or name may already be in use).']];
        }

        $result = ['ok' => true, 'user' => (new UserModel())->find($userId)];
        if ($needsVerify) {
            $url                 = site_url('verify/' . $token);
            $result['verify_url'] = $url;
            (new Mailer())->send($email, 'Verify your Whisker Dash account', "Welcome to Whisker Dash!\n\nConfirm your email to start your 7-day free trial:\n{$url}\n");
        }

        return $result;
    }

    /** @return array{ok:bool,error?:string,user?:array<string,mixed>} */
    public function attempt(string $email, string $password): array
    {
        $email = self::normalizeEmail($email);
        $user  = (new UserModel())->where('email', $email)->first();

        // constant-ish work factor even when the email is unknown
        $hash = $user['password_hash'] ?? password_hash('x', PASSWORD_DEFAULT);
        $ok   = password_verify($password, $hash) && $user !== null;

        if (! $ok) {
            return ['ok' => false, 'error' => 'Email or password is incorrect.'];
        }
        if ($user['status'] !== 'active') {
            return ['ok' => false, 'error' => 'This account is not active. Contact support.'];
        }
        $tenant = (new TenantRecordModel())->find((int) $user['tenant_id']);
        if ($tenant === null || $tenant['status'] !== 'active') {
            return ['ok' => false, 'error' => 'This account has been suspended. Contact support.'];
        }
        if ($user['email_verified_at'] === null) {
            return ['ok' => false, 'error' => 'Please verify your email first — check your inbox for the link.'];
        }

        (new UserModel())->update($user['id'], ['last_login_at' => wd_dt()]);

        return ['ok' => true, 'user' => $user];
    }

    public function login(array $user): void
    {
        $session = session();
        $session->regenerate(true);
        $session->set('uid', (int) $user['id']);
    }

    public function logout(): void
    {
        session()->destroy();
        self::forget();
    }

    public function verify(string $token): bool
    {
        if (strlen($token) < 20) {
            return false;
        }
        $db = db_connect();
        $db->table('users')->where('verify_token', $token)->update(['email_verified_at' => wd_dt(), 'verify_token' => null]);

        return $db->affectedRows() === 1;
    }
}
