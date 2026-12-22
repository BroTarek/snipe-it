<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Assets\Results\AssetCheckoutResult;
use App\CQRS\Contracts\Command;
use App\Http\Requests\AssetCheckoutRequest;
use App\Models\User;

/**
 * @implements Command<AssetCheckoutResult>
 */
class CheckoutAssetCommand implements Command
{
    public function __construct(
        public readonly AssetCheckoutRequest $request,
        public readonly int|string $assetId,
        public readonly ?User $actor,
    ) {}
}
