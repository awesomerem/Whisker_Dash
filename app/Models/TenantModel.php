<?php

namespace App\Models;

use App\Libraries\TenantContext;
use CodeIgniter\Model;

/**
 * Base class for every table that belongs to a tenant.
 *
 * - Every query is automatically restricted with  WHERE <table>.tenant_id = <current tenant>.
 * - Inserts get tenant_id injected, and an insert for a different tenant is refused.
 * - Using a tenant model with no tenant in context throws, so a forgotten filter
 *   fails loudly instead of leaking another player's data (FR-03).
 *
 * Cross-tenant access must be explicit:  XModel::forAdmin()  (admin console, cron jobs)
 *                                        XModel::forTenant($id)  (services acting for a known tenant)
 */
abstract class TenantModel extends Model
{
    protected $beforeInsert = ['injectTenant'];

    protected string $tenantColumn = 'tenant_id';
    protected ?int $boundTenant    = null;
    protected bool $unscoped       = false;

    public static function forTenant(int $tenantId): static
    {
        $m              = new static();
        $m->boundTenant = $tenantId;

        return $m;
    }

    public static function forAdmin(): static
    {
        $m           = new static();
        $m->unscoped = true;

        return $m;
    }

    private function scopeId(): int
    {
        return $this->boundTenant ?? TenantContext::require();
    }

    public function builder(?string $table = null)
    {
        $builder = parent::builder($table);

        if (! $this->unscoped && ($table === null || $table === $this->table)) {
            $builder->where($this->table . '.' . $this->tenantColumn, $this->scopeId());
        }

        return $builder;
    }

    protected function injectTenant(array $data): array
    {
        if ($this->unscoped) {
            return $data;
        }

        $tid = $this->scopeId();

        if (! isset($data['data'][$this->tenantColumn])) {
            $data['data'][$this->tenantColumn] = $tid;
        } elseif ((int) $data['data'][$this->tenantColumn] !== $tid) {
            throw new \LogicException('Refusing to write a row for a different tenant.');
        }

        return $data;
    }
}
