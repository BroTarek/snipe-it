<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;
use App\Models\Asset;

/**
 * @implements Query<array{
 *     assets: \Illuminate\Database\Eloquent\Collection<int, Asset>,
 *     total: int,
 * }>
 */
class ListAssignedAssetsQuery implements Query
{
    public function __construct(
        public readonly Asset $asset,
    ) {}
}
