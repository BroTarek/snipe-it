<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;
use App\Models\Asset;

/**
 * @implements Query<array{status: string, content: ?string, content_type: ?string}>
 */
class GetAssetQrCodeQuery implements Query
{
    public function __construct(
        public readonly Asset $asset,
    ) {}
}
