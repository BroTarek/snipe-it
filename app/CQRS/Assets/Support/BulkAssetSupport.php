<?php

namespace App\CQRS\Assets\Support;

use App\Models\Asset;
use Illuminate\Database\Eloquent\Collection;

class BulkAssetSupport
{
    /**
     * @param  array<int, int|string>  $assetIds
     * @return array{status: true, tags: array<int, array{id: int, asset_tag: ?string}>, asset_ids: array<int, int|string>}|false
     */
    public function findUndeployableAssets(array $assetIds): array|false
    {
        $undeployable = Asset::whereIn('id', $assetIds)
            ->undeployable()
            ->get();

        $undeployableTags = $undeployable->map(function (Asset $asset): array {
            return [
                'id' => $asset->id,
                'asset_tag' => $asset->asset_tag,
            ];
        })->toArray();

        $undeployableIds = array_column($undeployableTags, 'id');
        $filteredIds = array_diff($assetIds, $undeployableIds);

        if ($undeployable->isNotEmpty()) {
            return [
                'status' => true,
                'tags' => $undeployableTags,
                'asset_ids' => $filteredIds,
            ];
        }

        return false;
    }

    /**
     * @param  Collection<int, Asset>  $assets
     * @return array<int, list<string>>
     */
    public function customFieldLabels(Collection $assets): array
    {
        $labels = [];

        foreach ($assets as $asset) {
            foreach ($asset->custom_fieldset->fields ?? [] as $field) {
                $name = $asset->model?->name;
                if ($name !== null && ! in_array($name, $labels[$field->id] ?? [], true)) {
                    $labels[$field->id][] = $name;
                }
            }
        }

        return $labels;
    }
}
