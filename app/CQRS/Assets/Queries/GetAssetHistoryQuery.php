<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;
use App\Models\Asset;
use Illuminate\Http\Request;

/**
 * @implements Query<array{
 *     history: \Illuminate\Database\Eloquent\Collection,
 *     total: int,
 * }>
 */
class GetAssetHistoryQuery implements Query
{
    public function __construct(
        public readonly Asset $asset,
        public readonly Request $request,
    ) {}
}
