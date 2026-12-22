<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\Asset;

class ListAssignedAssetsHandler implements QueryHandler
{
    /**
     * @return array{
     *     assets: \Illuminate\Database\Eloquent\Collection<int, Asset>,
     *     total: int,
     * }
     */
    public function handle(ListAssignedAssetsQuery $query): array
    {
        $builder = Asset::where([
            'assigned_to' => $query->asset->id,
            'assigned_type' => Asset::class,
        ]);

        $total = $builder->count();
        $assets = $builder->applyOffsetAndLimit($total)->get();

        return [
            'assets' => $assets,
            'total' => $total,
        ];
    }
}
