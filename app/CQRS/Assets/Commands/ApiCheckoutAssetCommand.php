<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Http\Requests\AssetCheckoutRequest;
use App\Models\User;

/**
 * @implements Command<array<string, mixed>>
 */
class ApiCheckoutAssetCommand implements Command
{
    public function __construct(
        public readonly AssetCheckoutRequest $request,
        public readonly int|string|null $assetId = null,
        public readonly ?string $assetTag = null,
        public readonly ?User $actor = null,
    ) {}
}
