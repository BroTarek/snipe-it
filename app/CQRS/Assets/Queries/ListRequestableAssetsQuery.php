<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;
use Illuminate\Http\Request;

/**
 * @implements Query<array{
 *     assets: \Illuminate\Database\Eloquent\Collection<int, \App\Models\Asset>,
 *     total: int,
 * }>
 */
class ListRequestableAssetsQuery implements Query
{
    public function __construct(
        public readonly Request $request,
    ) {}
}
