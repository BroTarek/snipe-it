<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;

class GetAssetHistoryHandler implements QueryHandler
{
    /**
     * @return array{
     *     history: \Illuminate\Database\Eloquent\Collection,
     *     total: int,
     * }
     */
    public function handle(GetAssetHistoryQuery $query): array
    {
        $historyQuery = $query->asset->getHistory($query->request);
        $total = (clone $historyQuery)->count();
        $offset = ($query->request->input('offset') > $total) ? $total : app('api_offset_value');
        $limit = app('api_limit_value');

        return [
            'history' => (clone $historyQuery)->skip($offset)->take($limit)->get(),
            'total' => $total,
        ];
    }
}
