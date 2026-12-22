<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\Asset;

class FindAssetByTagHandler implements QueryHandler
{
    public function handle(FindAssetByTagQuery $query): ?Asset
    {
        $assets = Asset::where('asset_tag', '=', $query->tag);

        if ($assets->count() !== 1) {
            return null;
        }

        return $assets->first();
    }
}
