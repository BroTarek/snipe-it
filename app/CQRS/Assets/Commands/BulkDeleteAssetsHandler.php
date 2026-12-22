<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Models\Asset;

class BulkDeleteAssetsHandler implements CommandHandler
{
    /**
     * @return array{
     *     status: string,
     *     assigned_count: int,
     *     assigned_tags: string,
     * }
     */
    public function handle(BulkDeleteAssetsCommand $command): array
    {
        $assetIds = $command->assetIds;

        if (empty($assetIds)) {
            return [
                'status' => 'nothing_updated',
                'assigned_count' => 0,
                'assigned_tags' => '',
            ];
        }

        $assignedAssets = Asset::whereIn('id', $assetIds)->whereNotNull('assigned_to')->get();
        if ($assignedAssets->isNotEmpty()) {
            return [
                'status' => 'assigned_to_error',
                'assigned_count' => $assignedAssets->count(),
                'assigned_tags' => $assignedAssets->pluck('asset_tag')->implode(', '),
            ];
        }

        foreach (Asset::whereIn('id', $assetIds)->get() as $asset) {
            $asset->delete();
        }

        return [
            'status' => 'success',
            'assigned_count' => 0,
            'assigned_tags' => '',
        ];
    }
}
