<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Helpers\Helper;
use App\Models\AssetModel;
use App\Models\CustomFieldDefault;
use App\Models\CustomFieldset;

class GetAssetFormDataHandler implements QueryHandler
{
    /**
     * @return array{
     *     selected_model: ?AssetModel,
     *     fieldset: ?CustomFieldset,
     *     defaultValues: array<string, mixed>,
     *     statuslabel_list: array<int|string, string>,
     *     statuslabel_types: array<string, string>,
     * }
     */
    public function handle(GetAssetFormDataQuery $query): array
    {
        $model = is_numeric($query->modelId)
            ? AssetModel::withTrashed()->with('defaultValues')->find((int) $query->modelId)
            : null;

        return [
            'selected_model' => $model,
            'fieldset' => CustomFieldset::with('fields')->find($model?->fieldset_id),
            'defaultValues' => CustomFieldDefault::valuesFor($model),
            'statuslabel_list' => Helper::statusLabelList(),
            'statuslabel_types' => Helper::statusTypeList(),
        ];
    }
}
