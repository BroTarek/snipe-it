<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;

/**
 * @implements Query<array{
 *     found: bool,
 *     asset_ids: array<int, int|string>,
 *     statuslabel_list: array<int|string, string>,
 *     fieldsets: \Illuminate\Support\Collection,
 *     field_labels: array<int, list<string>>,
 *     model_names: array<int, ?string>,
 * }>
 */
class GetBulkEditFormQuery implements Query
{
    /**
     * @param  array<int, int|string>  $assetIds
     */
    public function __construct(
        public readonly array $assetIds,
    ) {}
}
