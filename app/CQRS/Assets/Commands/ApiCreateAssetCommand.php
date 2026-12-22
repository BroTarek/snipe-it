<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Http\Requests\StoreAssetRequest;
use App\Models\Asset;
use App\Models\User;

/**
 * @implements Command<array{
 *     status: string,
 *     asset: ?Asset,
 *     message: ?string,
 *     errors: mixed,
 * }>
 */
class ApiCreateAssetCommand implements Command
{
    public function __construct(
        public readonly StoreAssetRequest $request,
        public readonly ?User $actor,
    ) {}
}
