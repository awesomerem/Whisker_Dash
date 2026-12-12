<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Whisker Dash schema. Every tenant-owned table carries tenant_id.
 * Written with Forge so it runs on MySQL (production) and SQLite (local tests).
 * All timestamps are stored in UTC.
 */
class CreateWhiskerDash extends Migration
{
    private function make(string $table, array $fields, string $pk = 'id', array $unique = [], array $index = []): void
    {
        $this->forge->addField($fields);
        $this->forge->addKey($pk, true);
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
        $sint = fn (array $o = []) => array_merge(['type' => 'INT', 'constraint' => 11], $o);
        $str  = fn (int $n = 255, array $o = []) => array_merge(['type' => 'VARCHAR', 'constraint' => $n], $o);
        $dt   = fn (bool $null = false) => ['type' => 'DATETIME', 'null' => $null];
        $flag = ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0];
        $text = ['type' => 'TEXT', 'null' => true];

        $this->make('tenants', [
            'id'              => $id,
            'name'            => $str(60),
            'status'          => $str(12, ['default' => 'active']),      // active | suspended | deleted
            'coin_balance'    => $int(['default' => 0]),
            'equipped_skin_id' => $int(['null' => true]),
            'created_at'      => $dt(),
        ]);

        $this->make('users', [
            'id'                 => $id,
            'tenant_id'          => $int(),
            'email'              => $str(190),
            'password_hash'      => $str(255),
            'display_name'       => $str(24),
            'role'               => $str(16, ['default' => 'tenant_admin']), // platform_admin | tenant_admin
            'status'             => $str(12, ['default' => 'active']),
            'email_verified_at'  => $dt(true),
            'verify_token'       => $str(64, ['null' => true]),
            'age_confirmed_at'   => $dt(true),
            'leaderboard_optout' => $flag,
            'chat_muted_until'   => $dt(true),
            'chat_banned'        => $flag,
            'created_at'         => $dt(),
            'last_login_at'      => $dt(true),
        ], 'id', ['email', 'display_name'], ['tenant_id']);

        $this->make('subscriptions', [
            'tenant_id'      => $int(),
            'plan_key'       => $str(12, ['default' => 'free']),
            'is_trial'       => $flag,
            'started_at'     => $dt(true),
            'expires_at'     => $dt(true),
            'banked_seconds' => $int(['default' => 0]),   // Regular time paused while Premium runs
            'queued_hours'   => $int(['default' => 0]),   // Regular cards queued behind Premium
            'updated_at'     => $dt(),
        ], 'tenant_id');

        $this->make('access_batches', [
            'id'         => $id,
            'type'       => $str(20),
            'quantity'   => $int(),
            'created_by' => $int(),
            'expires_at' => $dt(true),
            'created_at' => $dt(),
        ]);

        $this->make('access_cards', [
            'id'                 => $id,
            'batch_id'           => $int(),
            'type'               => $str(20),
            'code_hash'          => $str(64),
            'code_hint'          => $str(4),
            'status'             => $str(10, ['default' => 'unused']), // unused | redeemed | voided | expired
            'expires_at'         => $dt(true),
            'redeemed_by_tenant' => $int(['null' => true]),
            'redeemed_at'        => $dt(true),
            'created_at'         => $dt(),
        ], 'id', ['code_hash'], ['batch_id', 'status']);

        $this->make('card_attempts', [
            'id'         => $id,
            'user_id'    => $int(),
            'success'    => $flag,
            'created_at' => $dt(),
        ], 'id', [], ['user_id']);

        $this->make('invoices', [
            'id'          => $id,
            'tenant_id'   => $int(),
            'number'      => $str(24),
            'description' => $str(120),
            'amount'      => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0],
            'status'      => $str(10, ['default' => 'paid']),
            'issued_at'   => $dt(),
        ], 'id', ['number'], ['tenant_id']);

        $this->make('payments', [
            'id'         => $id,
            'tenant_id'  => $int(),
            'invoice_id' => $int(),
            'method'     => $str(24),
            'reference'  => $str(60, ['null' => true]),
            'amount'     => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0],
            'status'     => $str(10, ['default' => 'succeeded']),
            'paid_at'    => $dt(),
        ], 'id', [], ['tenant_id', 'invoice_id']);

        $this->make('skins', [
            'id'          => $id,
            'slug'        => $str(30),
            'name'        => $str(40),
            'price_coins' => $int(['default' => 0]),
            'body'        => $str(9),
            'dark'        => $str(9),
            'cream'       => $str(9),
            'accessory'   => $str(12, ['default' => 'none']),
            'is_default'  => $flag,
            'is_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'  => $dt(),
        ], 'id', ['slug']);

        $this->make('user_skins', [
            'id'           => $id,
            'tenant_id'    => $int(),
            'skin_id'      => $int(),
            'price_paid'   => $int(['default' => 0]),
            'purchased_at' => $dt(),
        ], 'id', [], ['tenant_id']);
        $this->db->query('CREATE UNIQUE INDEX uq_user_skins ON user_skins (tenant_id, skin_id)');

        $this->make('coin_ledger', [
            'id'            => $id,
            'tenant_id'     => $int(),
            'type'          => $str(12),               // card | purchase | adjust
            'amount'        => $sint(),
            'balance_after' => $sint(),
            'ref'           => $str(80, ['null' => true]),
            'created_at'    => $dt(),
        ], 'id', [], ['tenant_id']);

        $this->make('runs', [
            'id'                => $id,
            'tenant_id'         => $int(),
            'user_id'           => $int(),
            'token'             => $str(32),
            'seed'              => $int(),
            'status'            => $str(10, ['default' => 'started']),     // started | finished
            'validation_status' => $str(10, ['default' => 'pending']),     // pending | valid | flagged | rejected
            'validation_note'   => $str(255, ['null' => true]),
            'plan_at_time'      => $str(12),
            'league'            => $str(6),                                 // paid | free
            'ranked'            => $flag,
            'skin_id'           => $int(['null' => true]),
            'score'             => $int(['default' => 0]),
            'duration_ms'       => $int(['default' => 0]),
            'max_speed'         => $int(['default' => 0]),
            'obstacles_spawned' => $int(['default' => 0]),
            'death_cause'       => $str(12, ['null' => true]),
            'input_log'         => $text,
            'client_info'       => $str(120, ['null' => true]),
            'started_at'        => $dt(),
            'ended_at'          => $dt(true),
        ], 'id', [], ['tenant_id', 'league', 'validation_status']);

        $this->make('usage_daily', [
            'id'           => $id,
            'tenant_id'    => $int(),
            'day'          => $str(10),
            'runs_started' => $int(['default' => 0]),
        ], 'id', [], ['tenant_id']);
        $this->db->query('CREATE UNIQUE INDEX uq_usage_daily ON usage_daily (tenant_id, day)');

        $this->make('chat_messages', [
            'id'            => $id,
            'tenant_id'     => $int(),
            'user_id'       => $int(['null' => true]),
            'display_name'  => $str(24),
            'badge'         => $str(8, ['null' => true]),
            'body'          => $str(255),
            'hidden'        => $flag,
            'hidden_by'     => $int(['null' => true]),
            'hidden_at'     => $dt(true),
            'created_at'    => $dt(),
        ], 'id', [], ['created_at', 'user_id']);

        $this->make('chat_reports', [
            'id'          => $id,
            'message_id'  => $int(),
            'reporter_id' => $int(),
            'reason'      => $str(120, ['null' => true]),
            'status'      => $str(10, ['default' => 'open']),
            'created_at'  => $dt(),
        ], 'id', [], ['message_id', 'status']);

        $this->make('moderation_log', [
            'id'          => $id,
            'admin_id'    => $int(),
            'action'      => $str(32),
            'target_type' => $str(16, ['null' => true]),
            'target_id'   => $int(['null' => true]),
            'detail'      => $str(255, ['null' => true]),
            'created_at'  => $dt(),
        ]);

        // Read-only leaderboard view: the ONLY deliberate cross-tenant read of run data.
        // Exposes display name + best values per league. Opted-out, suspended,
        // flagged and rejected runs never appear.
        $this->db->query('DROP VIEW IF EXISTS v_board_best');
        $this->db->query(
            'CREATE VIEW v_board_best AS '
            . 'SELECT r.tenant_id AS tenant_id, u.display_name AS display_name, r.league AS league, '
            . 'MAX(r.score) AS best_score, MAX(r.duration_ms) AS best_duration_ms, MAX(r.ended_at) AS last_played '
            . 'FROM runs r JOIN users u ON u.id = r.user_id '
            . "WHERE r.ranked = 1 AND r.validation_status = 'valid' AND u.leaderboard_optout = 0 AND u.status = 'active' "
            . 'GROUP BY r.tenant_id, u.display_name, r.league'
        );
    }

    public function down(): void
    {
        $this->db->query('DROP VIEW IF EXISTS v_board_best');
        foreach (['moderation_log', 'chat_reports', 'chat_messages', 'usage_daily', 'runs', 'coin_ledger', 'user_skins', 'skins',
            'payments', 'invoices', 'card_attempts', 'access_cards', 'access_batches', 'subscriptions', 'users', 'tenants'] as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
