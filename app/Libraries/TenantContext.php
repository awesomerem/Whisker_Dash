<?php

namespace App\Libraries;

/**
 * The tenant (player account) the current request acts for.
 * Set once by the auth filter; read by TenantModel on every query.
 */
final class TenantContext
{
    private static ?int $id = null;

    public static function set(?int $tenantId): void
    {
        self::$id = $tenantId;
    }

    public static function get(): ?int
    {
        return self::$id;
    }

    public static function require(): int
    {
        if (self::$id === null) {
            throw new \LogicException('No tenant in context: a tenant-scoped model was used outside an authenticated request. '
                . 'Use Model::forTenant($id) or Model::forAdmin() explicitly.');
        }

        return self::$id;
    }
}
