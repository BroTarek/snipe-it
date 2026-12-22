<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;
use App\Http\Requests\FilterRequest;
use Illuminate\Database\Eloquent\Collection;

/**
 * @implements Query<array{
 *     assets: Collection<int, \App\Models\Asset>,
 *     total: int,
 *     transformer: class-string,
 * }>
 */
class ListAssetsQuery implements Query
{
    public function __construct(
        public readonly FilterRequest $request,
        public readonly ?string $action = null,
        public readonly ?string $upcomingStatus = null,
        public readonly bool $isDepreciationReport = false,
    ) {}
}
