<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\Asset;

class FindAssetBySerialHandler implements QueryHandler
{
    public function handle(FindAssetBySerialQuery $query): ?Asset
    {
        return Asset::where('serial', '=', $query->serial)->first();
    }
}
