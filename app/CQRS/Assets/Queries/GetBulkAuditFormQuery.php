<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;

/**
 * @implements Query<array{
 *     next_audit_date: ?string,
 *     shared_company_id: ?int,
 *     hide_location_fields: bool,
 * }>
 */
class GetBulkAuditFormQuery implements Query
{
    /**
     * @param  array<int, int|string>|null  $selectedAssetIds
     */
    public function __construct(
        public readonly ?array $selectedAssetIds = null,
    ) {}
}
