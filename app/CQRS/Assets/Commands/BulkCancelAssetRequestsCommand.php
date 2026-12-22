<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;
use App\Models\User;

/**
 * @implements Command<array{status: string, canceled: int}>
 */
class BulkCancelAssetRequestsCommand implements Command
{
    public function __construct(
        public readonly mixed $ids,
        public readonly ?User $actor,
    ) {}
}
