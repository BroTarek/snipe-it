<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;

/**
 * @implements Query<array{
 *     assets: \Illuminate\Database\Eloquent\Collection<int, \App\Models\Asset>,
 *     total: int,
 * }>
 */
class GetAssetsBySerialQuery implements Query
{
    public function __construct(
        public readonly string $serial,
        public readonly bool $includeDeleted = false,
        public readonly mixed $requestedOffset = null,
    ) {}
}
