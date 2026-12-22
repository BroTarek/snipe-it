<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Helpers\Helper;
use App\Models\Asset;

class GetBulkCheckoutFormHandler implements QueryHandler
{
    /**
     * @return array{
     *     assignable_ids: array<int, int>|null,
     *     removed_assets: \Illuminate\Support\Collection,
     *     status_label_list: array<int|string, string>,
     * }
     */
    public function handle(GetBulkCheckoutFormQuery $query): array
    {
        $alreadyAssigned = collect();
        $assignableIds = null;

        if (! empty($query->selectedAssetIds)) {
            $assets = Asset::findMany($query->selectedAssetIds);

            [$assignable, $alreadyAssigned] = $assets->partition(function (Asset $asset): bool {
                return ! $asset->assigned_to;
            });

            $assignableIds = $assignable->pluck('id')->values()->toArray();
        }

        $doNotChange = ['' => trans('general.do_not_change')];
        $statusLabelList = $doNotChange + Helper::deployableStatusLabelList();

        return [
            'assignable_ids' => $assignableIds,
            'removed_assets' => $alreadyAssigned,
            'status_label_list' => $statusLabelList,
        ];
    }
}
