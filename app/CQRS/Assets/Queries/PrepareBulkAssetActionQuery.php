<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;

/**
 * @implements Query<array{
 *     assets: \Illuminate\Database\Eloquent\Collection<int, \App\Models\Asset>,
 *     models: \Illuminate\Database\Eloquent\Collection<int, \App\Models\Asset>,
 *     model_names: array<int, ?string>,
 *     fieldsets: \Illuminate\Support\Collection,
 *     field_labels: array<int, list<string>>,
 * }>
 */
class PrepareBulkAssetActionQuery implements Query
{
    /**
     * @param  array<int, int|string>  $assetIds
     */
    public function __construct(
        public readonly array $assetIds,
        public readonly ?string $sort = null,
        public readonly ?string $order = null,
    ) {}
}
