<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;

/**
 * @implements Query<array{
 *     status: string,
 *     http_status: int,
 *     pdf: ?string,
 *     message: string,
 *     error_payload: ?array<string, mixed>,
 * }>
 */
class GenerateAssetLabelsPdfQuery implements Query
{
    public function __construct(
        public readonly mixed $assetTags,
    ) {}
}
