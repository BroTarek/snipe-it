<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;

/**
 * @implements Query<array{
 *     assets: \Illuminate\Database\Eloquent\Collection<int, \App\Models\Asset>,
 *     total: int,
 *     include_deleted: bool,
 * }>
 */
class GetAssetsByTagQuery implements Query
{
    public function __construct(
        public readonly string $tag,
        public readonly bool $includeDeleted = false,
    ) {}
}
