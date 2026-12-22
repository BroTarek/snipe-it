<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;
use App\Models\Asset;
use Illuminate\Http\Request;

/**
 * @implements Query<array{
 *     components: \Illuminate\Database\Eloquent\Collection<int, \App\Models\ComponentAssignment>,
 *     total: int,
 * }>
 */
class ListAssignedComponentsQuery implements Query
{
    public function __construct(
        public readonly Asset $asset,
        public readonly Request $request,
    ) {}
}
