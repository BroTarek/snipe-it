<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Assets\Support\BulkAssetSupport;
use App\CQRS\Contracts\QueryHandler;
use App\Helpers\Helper;
use App\Models\Asset;

class GetBulkEditFormHandler implements QueryHandler
{
    public function __construct(
        private readonly BulkAssetSupport $support,
    ) {}

    /**
     * @return array{
     *     found: bool,
     *     asset_ids: array<int, int|string>,
     *     statuslabel_list: array<int|string, string>,
     *     fieldsets: \Illuminate\Support\Collection,
     *     field_labels: array<int, list<string>>,
     *     model_names: array<int, ?string>,
     * }
     */
    public function handle(GetBulkEditFormQuery $query): array
    {
        $assets = Asset::with('model')->withTrashed()->whereIn('id', $query->assetIds)->get();

        if ($assets->isEmpty()) {
            return [
                'found' => false,
                'asset_ids' => $query->assetIds,
                'statuslabel_list' => [],
                'fieldsets' => collect(),
                'field_labels' => [],
                'model_names' => [],
            ];
        }

        $models = $assets->unique('model_id');
        $modelNames = [];

        foreach ($models as $model) {
            $modelNames[] = $model->model->name;
        }

        return [
            'found' => true,
            'asset_ids' => $query->assetIds,
            'statuslabel_list' => Helper::statusLabelList(),
            'fieldsets' => $models->pluck('custom_fieldset')->filter()->unique('id'),
            'field_labels' => $this->support->customFieldLabels($models),
            'model_names' => $modelNames,
        ];
    }
}
