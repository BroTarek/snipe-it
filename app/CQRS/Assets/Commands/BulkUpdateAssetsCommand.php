<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @implements Command<array{
 *     status: string,
 *     error_message: ?string,
 *     errors: array<string, list<string>>,
 *     asset_ids: array<int, int|string>,
 * }>
 */
class BulkUpdateAssetsCommand implements Command
{
    public function __construct(
        public readonly Request $request,
        public readonly ?User $actor,
    ) {}
}
