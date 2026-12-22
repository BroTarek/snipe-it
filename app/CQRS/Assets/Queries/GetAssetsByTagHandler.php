<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\Asset;

class GetAssetsByTagHandler implements QueryHandler
{
    /**
     * @return array{
     *     assets: \Illuminate\Database\Eloquent\Collection<int, Asset>,
     *     total: int,
     *     include_deleted: bool,
     * }
     */
    public function handle(GetAssetsByTagQuery $query): array
    {
        $builder = Asset::where('asset_tag', $query->tag)->with('status')->with('assignedTo');

        if ($query->includeDeleted) {
            $builder = $builder->withTrashed();
        }

        $assets = $builder->get();

        return [
            'assets' => $assets,
            'total' => $assets->count(),
            'include_deleted' => $query->includeDeleted,
        ];
    }
}
