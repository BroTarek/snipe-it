<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Assets\Support\BulkAssetSupport;
use App\CQRS\Contracts\QueryHandler;
use App\Models\Asset;

class PrepareBulkAssetActionHandler implements QueryHandler
{
    public function __construct(
        private readonly BulkAssetSupport $support,
    ) {}

    /**
     * @return array{
     *     assets: \Illuminate\Database\Eloquent\Collection<int, Asset>,
     *     models: \Illuminate\Database\Eloquent\Collection<int, Asset>,
     *     model_names: array<int, ?string>,
     *     fieldsets: \Illuminate\Support\Collection,
     *     field_labels: array<int, list<string>>,
     * }
     */
    public function handle(PrepareBulkAssetActionQuery $query): array
    {
        $allowedColumns = [
            'id',
            'name',
            'asset_tag',
            'serial',
            'model_number',
            'last_checkout',
            'notes',
            'expected_checkin',
            'order_number',
            'image',
            'assigned_to',
            'created_at',
            'updated_at',
            'purchase_date',
            'purchase_cost',
            'last_audit_date',
            'next_audit_date',
            'warranty_months',
            'checkout_counter',
            'checkin_counter',
            'requests_counter',
            'byod',
            'asset_eol_date',
        ];

        $order = $query->order === 'asc' ? 'asc' : 'desc';
        $sortOverride = str_replace('custom_fields.', '', (string) $query->sort);
        $columnSort = in_array($sortOverride, $allowedColumns, true) ? $sortOverride : 'assets.id';

        $builder = Asset::with('assignedTo', 'location', 'model')
            ->whereIn('assets.id', $query->assetIds)
            ->withTrashed();

        switch ($sortOverride) {
            case 'model':
                $builder->OrderModels($order);
                break;
            case 'model_number':
                $builder->OrderModelNumber($order);
                break;
            case 'category':
                $builder->OrderCategory($order);
                break;
            case 'manufacturer':
                $builder->OrderManufacturer($order);
                break;
            case 'company':
                $builder->OrderCompany($order);
                break;
            case 'location':
                $builder->OrderLocation($order);
                break;
            case 'rtd_location':
                $builder->OrderRtdLocation($order);
                break;
            case 'status_label':
                $builder->OrderStatus($order);
                break;
            case 'supplier':
                $builder->OrderSupplier($order);
                break;
            case 'assigned_to':
                $builder->OrderAssigned($order);
                break;
            default:
                $builder->orderBy($columnSort, $order);
                break;
        }

        $assets = $builder->get();
        $models = $assets->unique('model_id');
        $modelNames = [];

        foreach ($models as $model) {
            $modelNames[] = $model->model?->name;
        }

        return [
            'assets' => $assets,
            'models' => $models,
            'model_names' => $modelNames,
            'fieldsets' => $models->pluck('custom_fieldset')->filter()->unique('id'),
            'field_labels' => $this->support->customFieldLabels($models),
        ];
    }
}
