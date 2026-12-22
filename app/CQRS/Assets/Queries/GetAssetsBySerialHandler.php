<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\Asset;

class GetAssetsBySerialHandler implements QueryHandler
{
    /**
     * @return array{
     *     assets: \Illuminate\Database\Eloquent\Collection<int, Asset>,
     *     total: int,
     * }
     */
    public function handle(GetAssetsBySerialQuery $query): array
    {
        $builder = Asset::where('serial', $query->serial)->with([
            'status',
            'assignedTo',
            'company',
            'defaultLoc',
            'location',
            'model.category',
            'model.depreciation',
            'custom_fieldset',
            'model.manufacturer',
            'supplier',
        ]);

        if ($query->includeDeleted) {
            $builder = $builder->withTrashed();
        }

        $total = $builder->count();
        $offset = ($query->requestedOffset > $total) ? $total : app('api_offset_value');
        $limit = app('api_limit_value');

        $assets = $builder->skip($offset)->take($limit)->get();

        return [
            'assets' => $assets,
            'total' => $total,
        ];
    }
}
