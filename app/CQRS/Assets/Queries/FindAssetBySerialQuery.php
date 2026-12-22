<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;
use App\Models\Asset;

/**
 * @implements Query<?Asset>
 */
class FindAssetBySerialQuery implements Query
{
    public function __construct(
        public readonly ?string $serial,
    ) {}
}
