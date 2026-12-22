<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\Command;

/**
 * @implements Command<array{
 *     status: string,
 *     assigned_count: int,
 *     assigned_tags: string,
 * }>
 */
class BulkDeleteAssetsCommand implements Command
{
    /**
     * @param  array<int, int|string>|null  $assetIds
     */
    public function __construct(
        public readonly ?array $assetIds,
    ) {}
}
