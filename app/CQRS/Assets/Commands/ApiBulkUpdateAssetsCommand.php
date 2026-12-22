<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Http\Requests\BulkUpdateAssetsRequest;
use App\Models\User;

/**
 * @implements Command<array{status: string, messages: string, results: array<int, array<string, mixed>>}>
 */
class ApiBulkUpdateAssetsCommand implements Command
{
    public function __construct(
        public readonly BulkUpdateAssetsRequest $request,
        public readonly ?User $actor,
    ) {}
}
