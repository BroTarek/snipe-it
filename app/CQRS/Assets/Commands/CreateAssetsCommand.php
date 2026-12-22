<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Http\Requests\CreateMultipleAssetRequest;
use App\Models\Asset;
use App\Models\User;

/**
 * @implements Command<array{
 *     status: string,
 *     asset: ?Asset,
 *     successes: list<string>,
 *     failures: list<string>,
 *     serial_errors: array<string, string>,
 *     error_message: ?string,
 *     checkout_skipped_for_permission: bool,
 * }>
 */
class CreateAssetsCommand implements Command
{
    public function __construct(
        public readonly CreateMultipleAssetRequest $request,
        public readonly ?User $actor,
    ) {}
}
