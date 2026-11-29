<?php

declare(strict_types=1);

namespace Modules\Orchestration\Domain\Models;

use Modules\Customers\Contracts\CustomerScoped;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $customer_id
 * @property string $category
 * @property int $max_count
 */
final class CustomerQuota extends TenantModel implements CustomerScoped
{
    protected $fillable = ['customer_id', 'category', 'max_count'];

    public function customerId(): string
    {
        return $this->customer_id;
    }

    protected function casts(): array
    {
        return ['max_count' => 'integer'];
    }
}
