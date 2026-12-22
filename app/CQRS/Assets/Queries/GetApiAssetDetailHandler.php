<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\Asset;

class GetApiAssetDetailHandler implements QueryHandler
{
    public function handle(GetApiAssetDetailQuery $query): ?Asset
    {
        return Asset::with('status')
            ->with('assignedTo')
            ->withTrashed()
            ->withCount('checkins as checkins_count', 'checkouts as checkouts_count', 'userRequests as user_requests_count')
            ->find($query->id);
    }
}
