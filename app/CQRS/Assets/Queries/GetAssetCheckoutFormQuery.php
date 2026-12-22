<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Assets\Results\AssetCheckoutFormResult;
use App\CQRS\Contracts\Query;
use App\Models\Asset;

/**
 * @implements Query<AssetCheckoutFormResult>
 */
class GetAssetCheckoutFormQuery implements Query
{
    public function __construct(
        public readonly Asset $asset,
        public readonly ?int $requestId = null,
    ) {}
}
