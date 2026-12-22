<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\Query;
use App\Models\Asset;

/**
 * @implements Query<array{
 *     asset: Asset,
 *     settings: \App\Models\Setting,
 *     qr_code: object,
 *     audit_log: ?\App\Models\Actionlog,
 *     use_currency: string,
 *     total_maintenance_cost: float|int|null,
 *     total_asset_cost: float|int,
 *     total_license_cost: float|int,
 *     total_accessory_cost: float|int,
 *     total_component_cost: float|int,
 *     total_cost_for_asset: float|int,
 *     audit_custom_field_columns: array<int, array<string, mixed>>,
 * }>
 */
class GetAssetDetailQuery implements Query
{
    public function __construct(
        public readonly Asset $asset,
    ) {}
}
