<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Http\Requests\AssetCheckoutRequest;
use App\Models\User;

/**
 * @implements Command<array{
 *     status: string,
 *     asset_ids: array<int, int|string>,
 *     errors: array<string, mixed>,
 *     error_message: ?string,
 * }>
 */
class BulkCheckoutAssetsCommand implements Command
{
    public function __construct(
        public readonly AssetCheckoutRequest $request,
        public readonly ?User $actor,
    ) {}
}
