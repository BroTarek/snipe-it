<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Models\Asset;

/**
 * Shared command for restoring a soft-deleted asset.
 * Used by both Web and API AssetsController.
 *
 * @implements Command<array{
 *     status: string,
 *     asset: ?Asset,
 *     remaining_trashed_count: int,
 *     first_error: ?string,
 * }>
 */
class RestoreAssetCommand implements Command
{
    public function __construct(
        public readonly int|string|null $assetId,
    ) {}
}
