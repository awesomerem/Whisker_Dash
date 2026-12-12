<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Game version 2: seasons, power-ups, milestone coin awards, dogs-dodged stat, special skins.
 * Existing runs stay in the history but belong to no season, so they no longer rank.
 * (database/02_upgrade_existing_db.sql is the same change as plain SQL for phpMyAdmin.)
 */
class UpgradeWhiskerDashV2 extends Migration
{
    private function make(string $table, array $fields, array $unique = [], array $index = []): void
    {
        $this->forge->addField($fields);
        $this->forge->addKey('id', true);
        foreach ($unique as $u) {
            $this->forge->addUniqueKey($u);
        }
        foreach ($index as $i) {
            $this->forge->addKey($i);
        }
        $this->forge->createTable($table, true);
    }

    public function up(): void
    {
        $id   = ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true];
        $int  = fn (array $o = []) => array_merge(['type' => 'INT', 'constraint' => 11, 'unsigned' => true], $o);
        $str  = fn (int $n = 255, array $o = []) => array_merge(['type' => 'VARCHAR', 'constraint' => $n], $o);
        $dt   = fn (bool $null = false) => ['type' => 'DATETIME', 'null' => $null];
        $flag = ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0];

        // ---- runs: version, season and the new stats ----
        $this->forge->addColumn('runs', [
            'sim_version'    => ['type' => 'TINYINT', 'constraint' => 3, 'default' => 1],   // 1 = legacy rules, 2 = this release
            'season_id'      => $int(['null' => true]),
            'dogs_dodged'    => $int(['default' => 0]),
            'near_misses'    => $int(['default' => 0]),
            'max_streak'     => $int(['default' => 0]),
            'powerups'       => $str(20, ['null' => true]),      // issued by the server at start, e.g. "slow,shield"
            'powerups_used'  => $str(20, ['null' => true]),
        ]);

        // ---- skins: bulky body, patch colour, "Special" ribbon ----
        $this->forge->addColumn('skins', [
            'bulky'      => $flag,
            'patch'      => $str(9, ['null' => true]),
            'is_special' => $flag,
        ]);

        // ---- seasons ----
        $this->make('seasons', [
            'id'        => $id,
            'name'      => $str(60),
            'status'    => $str(10, ['default' => 'active']),    // active | ended
            'starts_at' => $dt(),
            'ends_at'   => $dt(true),
        ], [], ['status']);

        $this->make('season_awards', [
            'id'         => $id,
            'season_id'  => $int(),
            'tenant_id'  => $int(),
            'league'     => $str(6),
            'rank'       => ['type' => 'TINYINT', 'constraint' => 3],
            'skin_id'    => $int(['null' => true]),
            'created_at' => $dt(),
        ], [], ['season_id', 'tenant_id']);

        // ---- power-ups (catalog) and what each player holds ----
        $this->make('powerups', [
            'id'          => $id,
            'slug'        => $str(20),
            'name'        => $str(30),
            'description' => $str(120),
            'price_coins' => $int(['default' => 0]),
            'is_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
        ], ['slug']);

        $this->make('player_powerups', [
            'id'         => $id,
            'tenant_id'  => $int(),
            'powerup_id' => $int(),
            'qty'        => $int(['default' => 0]),
            'equipped'   => $flag,
        ], [], ['tenant_id']);
        $this->db->query('CREATE UNIQUE INDEX uq_player_powerups ON player_powerups (tenant_id, powerup_id)');

        // ---- coin milestones already paid (one row per player / track / threshold) ----
        $this->make('milestone_awards', [
            'id'         => $id,
            'tenant_id'  => $int(),
            'track'      => $str(8),                                 // score | dogs
            'threshold'  => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'coins'      => $int(),
            'run_id'     => $int(['null' => true]),
            'created_at' => $dt(),
        ], [], ['tenant_id', 'track']);
        $this->db->query('CREATE UNIQUE INDEX uq_milestone ON milestone_awards (tenant_id, track, threshold)');

        // ---- starter rows ----
        $now = gmdate('Y-m-d H:i:s');
        $this->db->table('seasons')->insert(['name' => 'Season 1', 'status' => 'active', 'starts_at' => $now]);
        $this->db->table('powerups')->insertBatch([
            ['slug' => 'slow',   'name' => 'Slow-Mo', 'description' => 'Slows the world to half speed for 3 seconds. Press S or tap the clock.', 'price_coins' => 10, 'is_active' => 1],
            ['slug' => 'shield', 'name' => 'Shield',  'description' => 'Absorbs one hit, then breaks. Activates by itself.',                      'price_coins' => 20, 'is_active' => 1],
        ]);

        // ---- leaderboard view: now per season, with the dogs board ----
        $this->db->query('DROP VIEW IF EXISTS v_board_best');
        $this->db->query(
            'CREATE VIEW v_board_best AS '
            . 'SELECT r.tenant_id AS tenant_id, u.display_name AS display_name, r.league AS league, r.season_id AS season_id, '
            . 'MAX(r.score) AS best_score, MAX(r.duration_ms) AS best_duration_ms, MAX(r.dogs_dodged) AS best_dogs, MAX(r.ended_at) AS last_played '
            . 'FROM runs r JOIN users u ON u.id = r.user_id '
            . "WHERE r.ranked = 1 AND r.validation_status = 'valid' AND r.season_id IS NOT NULL AND u.leaderboard_optout = 0 AND u.status = 'active' "
            . 'GROUP BY r.tenant_id, u.display_name, r.league, r.season_id'
        );
    }

    public function down(): void
    {
        $this->db->query('DROP VIEW IF EXISTS v_board_best');
        foreach (['milestone_awards', 'player_powerups', 'powerups', 'season_awards', 'seasons'] as $t) {
            $this->forge->dropTable($t, true);
        }
        $this->forge->dropColumn('skins', ['bulky', 'patch', 'is_special']);
        $this->forge->dropColumn('runs', ['sim_version', 'season_id', 'dogs_dodged', 'near_misses', 'max_streak', 'powerups', 'powerups_used']);
        $this->db->query(
            'CREATE VIEW v_board_best AS '
            . 'SELECT r.tenant_id AS tenant_id, u.display_name AS display_name, r.league AS league, '
            . 'MAX(r.score) AS best_score, MAX(r.duration_ms) AS best_duration_ms, MAX(r.ended_at) AS last_played '
            . 'FROM runs r JOIN users u ON u.id = r.user_id '
            . "WHERE r.ranked = 1 AND r.validation_status = 'valid' AND u.leaderboard_optout = 0 AND u.status = 'active' "
            . 'GROUP BY r.tenant_id, u.display_name, r.league'
        );
    }
}
