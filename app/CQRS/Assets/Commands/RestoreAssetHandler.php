<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Models\Asset;
use Illuminate\Support\Facades\Gate;

class RestoreAssetHandler implements CommandHandler
{
    /**
     * @return array{
     *     status: string,
     *     asset: ?Asset,
     *     remaining_trashed_count: int,
     *     first_error: ?string,
     * }
     */
    public function handle(RestoreAssetCommand $command): array
    {
        $asset = Asset::withTrashed()->find($command->assetId);

        if (! $asset) {
            return [
                'status' => 'not_found',
                'asset' => null,
                'remaining_trashed_count' => 0,
                'first_error' => null,
            ];
        }

        Gate::authorize('restore', $asset);

        if ($asset->deleted_at == '') {
            return [
                'status' => 'not_deleted',
                'asset' => $asset,
                'remaining_trashed_count' => 0,
                'first_error' => null,
            ];
        }

        if ($asset->restore()) {
            return [
                'status' => 'success',
                'asset' => $asset,
                'remaining_trashed_count' => Asset::onlyTrashed()->count(),
                'first_error' => null,
            ];
        }

        return [
            'status' => 'failed',
            'asset' => $asset,
            'remaining_trashed_count' => 0,
            'first_error' => $asset->getErrors()->first(),
        ];
    }
}
