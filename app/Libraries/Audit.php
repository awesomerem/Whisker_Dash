<?php

namespace App\Libraries;

/** Append-only record of every moderation / admin action. */
class Audit
{
    public static function log(int $adminId, string $action, ?string $targetType = null, ?int $targetId = null, ?string $detail = null): void
    {
        db_connect()->table('moderation_log')->insert([
            'admin_id' => $adminId, 'action' => $action, 'target_type' => $targetType, 'target_id' => $targetId,
            'detail' => $detail !== null ? mb_substr($detail, 0, 255) : null, 'created_at' => wd_dt(),
        ]);
    }
}
