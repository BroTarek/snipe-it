<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\AccessoryCheckout;

class ListAssignedAccessoriesHandler implements QueryHandler
{
    /**
     * @return array{
     *     accessories: \Illuminate\Database\Eloquent\Collection<int, AccessoryCheckout>,
     *     total: int,
     * }
     */
    public function handle(ListAssignedAccessoriesQuery $query): array
    {
        $builder = AccessoryCheckout::AssetsAssigned()
            ->where('assigned_to', $query->asset->id)
            ->with('adminuser')
            ->with('accessories');

        $total = $builder->count();
        $offset = ($query->requestedOffset > $total) ? $total : app('api_offset_value');
        $limit = app('api_limit_value');

        return [
            'accessories' => $builder->skip($offset)->take($limit)->get(),
            'total' => $total,
        ];
    }
}
