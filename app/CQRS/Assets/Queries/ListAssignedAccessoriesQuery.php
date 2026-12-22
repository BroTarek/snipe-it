<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;
use App\Models\Asset;

/**
 * @implements Query<array{
 *     accessories: \Illuminate\Database\Eloquent\Collection<int, \App\Models\AccessoryCheckout>,
 *     total: int,
 * }>
 */
class ListAssignedAccessoriesQuery implements Query
{
    public function __construct(
        public readonly Asset $asset,
        public readonly mixed $requestedOffset = null,
    ) {}
}
