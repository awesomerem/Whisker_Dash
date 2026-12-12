<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark wd:backup
 * SQLite: copies the database file. MySQL: uses mysqldump if it is installed, otherwise writes a JSON dump of every table.
 * Output goes to writable/backups/ (keep that folder out of the public web root — it is, by design).
 */
class Backup extends BaseCommand
{
    protected $group       = 'Whisker Dash';
    protected $name        = 'wd:backup';
    protected $description = 'Write a database backup to writable/backups/.';

    public function run(array $params)
    {
        $dir = WRITEPATH . 'backups/';
        is_dir($dir) || mkdir($dir, 0750, true);
        $stamp = gmdate('Ymd-His');
        $db    = db_connect();

        if (str_starts_with($db->DBDriver, 'SQLite')) {
            $src = $db->database;
            if (! is_file($src) && is_file(WRITEPATH . $src)) {
                $src = WRITEPATH . $src;
            }
            $dst = $dir . "whiskerdash-{$stamp}.db";
            copy($src, $dst);
            CLI::write("Copied to {$dst}", 'green');

            return;
        }

        $cfg = config('Database')->default;
        $dst = $dir . "whiskerdash-{$stamp}.sql";
        $bin = trim((string) @shell_exec('command -v mysqldump 2>/dev/null'));
        if ($bin !== '') {
            $cmd = sprintf('%s -h%s -u%s %s %s > %s', escapeshellarg($bin), escapeshellarg($cfg['hostname']), escapeshellarg($cfg['username']),
                $cfg['password'] !== '' ? '-p' . escapeshellarg($cfg['password']) : '', escapeshellarg($cfg['database']), escapeshellarg($dst));
            @shell_exec($cmd);
            if (is_file($dst) && filesize($dst) > 0) {
                CLI::write("mysqldump written to {$dst}", 'green');

                return;
            }
        }
        $dump = [];
        foreach ($db->listTables() as $t) {
            $dump[$t] = $db->table($t)->get()->getResultArray();
        }
        $dst = $dir . "whiskerdash-{$stamp}.json";
        file_put_contents($dst, json_encode($dump, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        CLI::write("JSON dump written to {$dst} (mysqldump not available)", 'green');
    }
}
