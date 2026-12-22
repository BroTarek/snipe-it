<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;

/**
 * @implements Query<array{
 *     assignable_ids: array<int, int>|null,
 *     removed_assets: \Illuminate\Support\Collection,
 *     status_label_list: array<int|string, string>,
 * }>
 */
class GetBulkCheckoutFormQuery implements Query
{
    /**
     * @param  array<int, int|string>|null  $selectedAssetIds
     */
    public function __construct(
        public readonly ?array $selectedAssetIds = null,
    ) {}
}
