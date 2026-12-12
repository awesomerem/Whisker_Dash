<?php

namespace App\Controllers\Admin;

use Config\Plans;

class System extends AdminController
{
    /** Last $lines lines of the newest file matching the pattern. */
    private function tail(string $pattern, int $lines = 40): string
    {
        $files = glob(WRITEPATH . $pattern) ?: [];
        if ($files === []) {
            return '(nothing logged yet)';
        }
        rsort($files);
        $text = (string) @file_get_contents($files[0]);

        return implode("\n", array_slice(explode("\n", trim($text)), -$lines));
    }

    public function index(): string
    {
        $db = db_connect();
        $dbOk = true;

        try {
            $db->query('SELECT 1');
        } catch (\Throwable) {
            $dbOk = false;
        }
        $tables = [];
        foreach (['tenants', 'users', 'runs', 'access_cards', 'invoices', 'chat_messages', 'moderation_log'] as $t) {
            $tables[$t] = $db->table($t)->countAllResults();
        }

        return $this->admin('admin/system', [
            'title'  => 'System',
            'health' => ['app' => 'ok', 'database' => $dbOk ? 'ok' : 'down', 'driver' => $db->DBDriver, 'php' => PHP_VERSION, 'env' => ENVIRONMENT, 'time' => gmdate('c')],
            'plans'  => config(Plans::class),
            'tables' => $tables,
            'errors' => $this->tail('logs/log-*.log'),
            'mail'   => $this->tail('logs/mail.log', 25),
        ]);
    }
}
