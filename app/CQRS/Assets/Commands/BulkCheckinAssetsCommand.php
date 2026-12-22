<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @implements Command<array{
 *     status: string,
 *     asset_count: int,
 *     errors: array<string, mixed>,
 *     error_message: ?string,
 * }>
 */
class BulkCheckinAssetsCommand implements Command
{
    public function __construct(
        public readonly Request $request,
        public readonly ?User $actor,
    ) {}
}
