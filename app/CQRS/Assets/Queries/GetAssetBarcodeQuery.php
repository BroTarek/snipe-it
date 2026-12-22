<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;

/**
 * @implements Query<array{status: string, content: ?string, content_type: ?string}>
 */
class GetAssetBarcodeQuery implements Query
{
    public function __construct(
        public readonly int|string|null $assetId,
    ) {}
}
