<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Http\Requests\UpdateAssetRequest;
use App\Models\Asset;
use App\Models\User;

/**
 * @implements Command<array<string, mixed>>
 */
class ApiUpdateAssetCommand implements Command
{
    public function __construct(
        public readonly Asset $asset,
        public readonly UpdateAssetRequest $request,
        public readonly ?User $actor,
    ) {}
}
