<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Http\Requests\ImageUploadRequest;
use App\Models\Asset;
use App\Models\User;

/**
 * @implements Command<array{
 *     status: string,
 *     asset: Asset,
 *     warning_message: ?string,
 * }>
 */
class UpdateAssetCommand implements Command
{
    public function __construct(
        public readonly ImageUploadRequest $request,
        public readonly Asset $asset,
        public readonly ?User $actor,
    ) {}
}
