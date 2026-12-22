<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Models\Asset;
use App\Models\User;

/**
 * Shared command for deleting an asset (auto-checking it in if assigned).
 * Used by both Web and API AssetsController.
 *
 * @implements Command<bool>
 */
class DeleteAssetCommand implements Command
{
    public function __construct(
        public readonly Asset $asset,
        public readonly ?User $actor,
    ) {}
}
