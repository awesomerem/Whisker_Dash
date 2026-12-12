<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/** php spark db:seed DatabaseSeeder   — skins + demo accounts/data.  (Production: seed only SkinSeeder.) */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call('SkinSeeder');
        $this->call('DemoSeeder');
    }
}
