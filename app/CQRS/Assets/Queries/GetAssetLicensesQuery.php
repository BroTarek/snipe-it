<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;
use App\Models\Asset;
use Illuminate\Support\Collection;

/**
 * @implements Query<Collection<int, \App\Models\LicenseSeat>>
 */
class GetAssetLicensesQuery implements Query
{
    public function __construct(
        public readonly Asset $asset,
    ) {}
}
