<?php

namespace App\Commands;

use App\Libraries\Auth;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark wd:make-admin you@example.com "StrongPass123" ["Display Name"]
 * Creates (or promotes) a Platform Admin account. Use this on your real server instead of the demo seed.
 */
class MakeAdmin extends BaseCommand
{
    protected $group       = 'Whisker Dash';
    protected $name        = 'wd:make-admin';
    protected $usage       = 'wd:make-admin <email> <password> [display name]';
    protected $description = 'Create a Platform Admin account (or promote an existing player).';

    public function run(array $params)
    {
        $email = strtolower(trim((string) ($params[0] ?? '')));
        $pass  = (string) ($params[1] ?? '');
        $name  = (string) ($params[2] ?? 'Admin Mia');
        if ($email === '' || $pass === '') {
            CLI::error('Usage: php spark wd:make-admin <email> <password> [display name]');

            return EXIT_USER_INPUT;
        }
        $db   = db_connect();
        $user = $db->table('users')->where('email', Auth::normalizeEmail($email))->get()->getRowArray();
        if ($user === null) {
            $res = (new Auth())->register($email, $name, $pass, true, true);
            if (! $res['ok']) {
                CLI::error(implode(' ', $res['errors']));

                return EXIT_ERROR;
            }
            $db->table('users')->where('id', $res['user']['id'])->update(['role' => 'platform_admin', 'status' => 'active', 'email_verified_at' => wd_dt()]);
            CLI::write("Created admin {$email}.", 'green');
        } else {
            $db->table('users')->where('id', $user['id'])->update(['role' => 'platform_admin', 'status' => 'active', 'email_verified_at' => $user['email_verified_at'] ?? wd_dt()]);
            CLI::write("Promoted {$email} to admin.", 'green');
        }

        return EXIT_SUCCESS;
    }
}
