<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;

/**
 * @implements Query<array{
 *     selected_model: ?\App\Models\AssetModel,
 *     fieldset: ?\App\Models\CustomFieldset,
 *     defaultValues: array<string, mixed>,
 *     statuslabel_list: array<int|string, string>,
 *     statuslabel_types: array<string, string>,
 * }>
 */
class GetAssetFormDataQuery implements Query
{
    public function __construct(
        public readonly mixed $modelId,
    ) {}
}
