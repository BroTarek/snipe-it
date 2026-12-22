<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * @implements Query<LengthAwarePaginator>
 */
class GetAssetSelectlistQuery implements Query
{
    public function __construct(
        public readonly Request $request,
        public readonly ?User $actor,
    ) {}
}
