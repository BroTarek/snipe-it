<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Models\Asset;

class BulkRestoreAssetsHandler implements CommandHandler
{
    /**
     * @return array{status: string}
     */
    public function handle(BulkRestoreAssetsCommand $command): array
    {
        $assetIds = $command->assetIds;

        if (empty($assetIds)) {
            return ['status' => 'nothing_updated'];
        }

        foreach ($assetIds as $assetId) {
            if ($asset = Asset::withTrashed()->find($assetId)) {
                $asset->restore();
            }
        }

        return ['status' => 'success'];
    }
}
