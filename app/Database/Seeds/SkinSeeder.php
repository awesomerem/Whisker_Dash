<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/** The skin catalog. Skins are pure colour/accessory variations of the player's own cat (no copyrighted characters). */
class SkinSeeder extends Seeder
{
    public function run(): void
    {
        $skins = [
            ['ginger',   'Ginger',           0,   '#f0903c', '#c96a1c', '#fff3d6', 'none',   1],
            ['midnight', 'Midnight',         40,  '#2b2d42', '#14151f', '#8d99ae', 'none',   0],
            ['snowball', 'Snowball',         60,  '#f4f4f8', '#c4c8d8', '#ffffff', 'bow',    0],
            ['calico',   'Calico Scarf',     80,  '#e9e0cf', '#8a5a2b', '#fffaf0', 'scarf',  0],
            ['wizard',   'Wizard Whiskers',  150, '#6c63ff', '#3d36b3', '#ece9ff', 'hat',    0],
            ['cyber',    'Cyber Cat',        120, '#2de2e6', '#9d4edd', '#e9ffff', 'shades', 0],
            ['royal',    'Royal Tabby',      200, '#c9a227', '#7a5c00', '#fff4c2', 'crown',  0],
        ];
        // Special skins: bulkier body (drawn inside the same hitbox), 200 coins. [slug, name, body, dark, cream, patch]
        $special = [
            ['mateo',   'Mateo',   '#7f8a99', '#58616e', '#b3bac4', null],       // Russian Blue: true blue-gray, matte
            ['perseus', 'Perseus', '#fbfbfd', '#d9dbe3', '#ffffff', '#ff9a3d'],  // white, small orange patch
            ['sniffer', 'Sniffer', '#fbfbfd', '#d9dbe3', '#ffffff', '#8d939e'],  // white, small gray patch
        ];
        $db  = $this->db->table('skins');
        $now = gmdate('Y-m-d H:i:s');
        foreach ($skins as [$slug, $name, $price, $body, $dark, $cream, $acc, $def]) {
            if ($db->where('slug', $slug)->countAllResults() === 0) {
                $this->db->table('skins')->insert([
                    'slug' => $slug, 'name' => $name, 'price_coins' => $price, 'body' => $body, 'dark' => $dark, 'cream' => $cream,
                    'accessory' => $acc, 'is_default' => $def, 'is_active' => 1, 'created_at' => $now,
                ]);
            }
            $db = $this->db->table('skins');
        }
        foreach ($special as [$slug, $name, $body, $dark, $cream, $patch]) {
            if ($this->db->table('skins')->where('slug', $slug)->countAllResults() === 0) {
                $this->db->table('skins')->insert([
                    'slug' => $slug, 'name' => $name, 'price_coins' => 200, 'body' => $body, 'dark' => $dark, 'cream' => $cream,
                    'accessory' => 'none', 'is_default' => 0, 'is_active' => 1, 'bulky' => 1, 'is_special' => 1, 'patch' => $patch, 'created_at' => $now,
                ]);
            }
        }
    }
}
