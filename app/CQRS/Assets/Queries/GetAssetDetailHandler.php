<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Setting;

class GetAssetDetailHandler implements QueryHandler
{
    /**
     * @return array{
     *     asset: Asset,
     *     settings: Setting,
     *     qr_code: object,
     *     audit_log: ?Actionlog,
     *     use_currency: string,
     *     total_maintenance_cost: float|int|null,
     *     total_asset_cost: float|int,
     *     total_license_cost: float|int,
     *     total_accessory_cost: float|int,
     *     total_component_cost: float|int,
     *     total_cost_for_asset: float|int,
     *     audit_custom_field_columns: array<int, array<string, mixed>>,
     * }
     */
    public function handle(GetAssetDetailQuery $query): array
    {
        $asset = $query->asset;
        $settings = Setting::getSettings();

        $asset->loadMissing('externalSources');

        $auditLog = Actionlog::where('action_type', '=', 'audit')
            ->where('item_id', '=', $asset->id)
            ->where('item_type', '=', Asset::class)
            ->orderBy('created_at', 'DESC')
            ->first();

        if ($asset->location) {
            $useCurrency = $asset->location->currency;
        } elseif ($settings->default_currency != '') {
            $useCurrency = $settings->default_currency;
        } else {
            $useCurrency = trans('general.currency');
        }

        $qrCode = (object) [
            'display' => $settings->qr_code == '1',
            'url' => route('qr_code/common', ['object_type' => 'hardware', 'id' => $asset->id]),
        ];

        $totalMaintenanceCost = $asset->maintenances?->sum('cost');
        $totalAssetCost = ($asset->assignedAssets()?->AssetsForShow()) ? $asset->assignedAssets()?->AssetsForShow()?->sum('purchase_cost') : 0;
        $totalLicenseCost = ($asset->licenses) ? $asset->licenses->sum('purchase_cost') : 0;
        $totalAccessoryCost = $asset->getAccessoryCost();
        $totalComponentCost = ($asset->components) ? $asset->components->sum('calculated_purchase_cost') : 0;

        $totalCostForAsset = $asset->purchase_cost + $totalMaintenanceCost + $totalAssetCost + $totalLicenseCost + $totalAccessoryCost + $totalComponentCost;

        $auditCustomFieldColumns = [];
        if ($asset->custom_fieldset) {
            $auditCustomFieldColumns = $asset->custom_fieldset->fields
                ->where('display_audit', '1')
                ->map(fn ($field): array => [
                    'field' => $field->db_column,
                    'searchable' => false,
                    'sortable' => false,
                    'switchable' => true,
                    'title' => e($field->name),
                    'visible' => true,
                ])
                ->values()
                ->all();
        }

        return [
            'asset' => $asset,
            'settings' => $settings,
            'qr_code' => $qrCode,
            'audit_log' => $auditLog,
            'use_currency' => $useCurrency,
            'total_maintenance_cost' => $totalMaintenanceCost,
            'total_asset_cost' => $totalAssetCost,
            'total_license_cost' => $totalLicenseCost,
            'total_accessory_cost' => $totalAccessoryCost,
            'total_component_cost' => $totalComponentCost,
            'total_cost_for_asset' => $totalCostForAsset,
            'audit_custom_field_columns' => $auditCustomFieldColumns,
        ];
    }
}
