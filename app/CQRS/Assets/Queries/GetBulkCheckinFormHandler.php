<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Helpers\Helper;
use App\Models\Asset;

class GetBulkCheckinFormHandler implements QueryHandler
{
    /**
     * @return array{
     *     assigned_ids: array<int, int>|null,
     *     removed_assets: \Illuminate\Support\Collection,
     *     status_label_list: array<int|string, string>,
     * }
     */
    public function handle(GetBulkCheckinFormQuery $query): array
    {
        $notAssigned = collect();
        $assignedIds = null;

        if (! empty($query->selectedAssetIds)) {
            $assets = Asset::withTrashed()->findMany($query->selectedAssetIds);

            [$assigned, $notAssigned] = $assets->partition(function (Asset $asset): bool {
                return (bool) $asset->assigned_to;
            });

            $assignedIds = $assigned->pluck('id')->values()->toArray();
        }

        $doNotChange = ['' => trans('general.do_not_change')];
        $statusLabelList = $doNotChange + Helper::statusLabelList();

        return [
            'assigned_ids' => $assignedIds,
            'removed_assets' => $notAssigned,
            'status_label_list' => $statusLabelList,
        ];
    }
}
