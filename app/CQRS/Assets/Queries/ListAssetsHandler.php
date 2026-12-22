<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Http\Transformers\AssetsTransformer;
use App\Http\Transformers\DepreciationReportTransformer;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

class ListAssetsHandler implements QueryHandler
{
    /**
     * @return array{
     *     assets: \Illuminate\Support\Collection<int, Asset>,
     *     total: int,
     *     transformer: class-string,
     * }
     */
    public function handle(ListAssetsQuery $query): array
    {
        $request = $query->request;
        $action = $query->action === 'audit' ? 'audits' : $query->action;
        $upcomingStatus = $query->upcomingStatus;
        $filterNonDeprecableAssets = $query->isDepreciationReport;
        $transformer = $query->isDepreciationReport
            ? DepreciationReportTransformer::class
            : AssetsTransformer::class;

        $settings = Setting::getSettings();

        $allowedColumns = [
            'id',
            'name',
            'asset_tag',
            'serial',
            'model_number',
            'last_checkout',
            'last_checkin',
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
            'requestable',
            'jobtitle',
            'company',
            'model',
            'location',
            'rtd_location',
            'category',
            'manufacturer',
            'supplier',
            'status',
            'created_by',
            'primary_mac',
            'primary_ip',
            'external_os',
            'external_os_version',
            'last_seen',
            'licenses_count',
            'components_count',
            'maintenances_count',
            'assigned_assets_count',
            'age',
        ];

        $allCustomFields = CustomField::all();
        foreach ($allCustomFields as $field) {
            $allowedColumns[] = $field->db_column_name();
        }

        $assets = Asset::select('assets.*')
            ->with(
                'model',
                'location',
                'status',
                'company',
                'defaultLoc',
                'assignedTo',
                'adminuser',
                'model.depreciation',
                'model.category',
                'model.manufacturer',
                'custom_fieldset',
                'model.depreciation',
                'supplier',
                'externalSources',
            )
            ->withCount([
                'licenses as licenses_count',
                'components as components_count',
                'maintenances as maintenances_count',
                'assignedAssets as assigned_assets_count' => fn ($q) => $q->withoutTrashed(),
            ]);

        if ($filterNonDeprecableAssets) {
            $nonDeprecableModels = AssetModel::select('id')->whereNotNull('depreciation_id')->get();
            $assets->InModelList($nonDeprecableModels->toArray());
        }

        if ($request->filled('filter') || $request->filled('search')) {
            $assets->TextSearch($request->input('filter') ? $request->input('filter') : $request->input('search'));
        }

        switch ($action) {
            case 'audits':
                switch ($upcomingStatus) {
                    case 'due':
                        $assets->DueForAudit($settings);
                        break;
                    case 'overdue':
                        $assets->OverdueForAudit();
                        break;
                    case 'due-or-overdue':
                        $assets->DueOrOverdueForAudit($settings);
                        break;
                }
                break;

            case 'checkins':
                switch ($upcomingStatus) {
                    case 'due':
                        $assets->DueForCheckin($settings);
                        break;
                    case 'overdue':
                        $assets->OverdueForCheckin();
                        break;
                    case 'due-or-overdue':
                        $assets->DueOrOverdueForCheckin($settings);
                        break;
                }
                break;
        }

        if ($request->boolean('past_eol')) {
            $assets->PastEol();
        }

        $statusTypeKey = null;
        if ($request->filled('status_type')) {
            $statusTypeKey = $request->input('status_type');
        } elseif ($request->filled('status')) {
            $statusTypeKey = $request->input('status');
        }

        switch ($statusTypeKey) {
            case 'Deleted':
                $assets->onlyTrashed();
                break;
            case 'Pending':
                $assets->join('status_labels AS status_alias', function ($join): void {
                    $join->on('status_alias.id', '=', 'assets.status_id')
                        ->where('status_alias.deployable', '=', 0)
                        ->where('status_alias.pending', '=', 1)
                        ->where('status_alias.archived', '=', 0);
                });
                break;
            case 'RTD':
                $assets->whereNull('assets.assigned_to')
                    ->join('status_labels AS status_alias', function ($join): void {
                        $join->on('status_alias.id', '=', 'assets.status_id')
                            ->where('status_alias.deployable', '=', 1)
                            ->where('status_alias.pending', '=', 0)
                            ->where('status_alias.archived', '=', 0);
                    });
                break;
            case 'Undeployable':
                $assets->Undeployable();
                break;
            case 'Archived':
                $assets->join('status_labels AS status_alias', function ($join): void {
                    $join->on('status_alias.id', '=', 'assets.status_id')
                        ->where('status_alias.deployable', '=', 0)
                        ->where('status_alias.pending', '=', 0)
                        ->where('status_alias.archived', '=', 1);
                });
                break;
            case 'Requestable':
                $assets->where('assets.requestable', '=', 1)
                    ->join('status_labels AS status_alias', function ($join): void {
                        $join->on('status_alias.id', '=', 'assets.status_id')
                            ->where('status_alias.deployable', '=', 1)
                            ->where('status_alias.pending', '=', 0)
                            ->where('status_alias.archived', '=', 0);
                    });
                break;
            case 'Deployed':
                $assets->whereNotNull('assets.assigned_to');
                break;
            case 'byod':
                $assets->where('assets.byod', '=', '1');
                break;
            default:
                if (! $request->filled('status_id') && ($settings->show_archived_in_list != '1')) {
                    $assets->join('status_labels AS status_alias', function ($join): void {
                        $join->on('status_alias.id', '=', 'assets.status_id')
                            ->where('status_alias.archived', '=', 0);
                    });
                } else {
                    $assets->join('status_labels AS status_alias', function ($join): void {
                        $join->on('status_alias.id', '=', 'assets.status_id');
                    });
                }
        }

        if ($request->filled('status_id')) {
            $assets->where('assets.status_id', '=', $request->input('status_id'));
        }

        if ($request->filled('asset_tag')) {
            $assets->where('assets.asset_tag', '=', $request->input('asset_tag'));
        }

        if ($request->filled('serial')) {
            $assets->where('assets.serial', '=', $request->input('serial'));
        }

        if ($request->input('requestable') == 'true') {
            $assets->where('assets.requestable', '=', '1');
        }

        if ($request->filled('model_id')) {
            if (is_array($request->input('model_id'))) {
                $assets->InModelList($request->input('model_id'));
            } else {
                $assets->InModelList([$request->input('model_id')]);
            }
        }

        if ($request->filled('category_id')) {
            $assets->InCategory($request->input('category_id'));
        }

        if ($request->filled('location_id')) {
            $assets->where('assets.location_id', '=', $request->input('location_id'));
        }

        if ($request->filled('rtd_location_id')) {
            $assets->where('assets.rtd_location_id', '=', $request->input('rtd_location_id'));
        }

        if ($request->filled('supplier_id')) {
            $assets->where('assets.supplier_id', '=', $request->input('supplier_id'));
        }

        if ($request->filled('asset_eol_date')) {
            $assets->where('assets.asset_eol_date', '=', $request->input('asset_eol_date'));
        }

        if ($request->filled('assigned_to') && $request->filled('assigned_type')) {
            $assets->where('assets.assigned_to', '=', $request->input('assigned_to'))
                ->where('assets.assigned_type', '=', $request->input('assigned_type'));
        }

        if ($request->filled('company_id')) {
            if ($request->boolean('expand_company_hierarchy')) {
                $assets->whereIn('assets.company_id', Company::reachableCompanyIds($request->input('company_id')));
            } else {
                $assets->where('assets.company_id', '=', $request->input('company_id'));
            }
        }

        if ($request->filled('manufacturer_id')) {
            $assets->ByManufacturer($request->input('manufacturer_id'));
        }

        if ($request->filled('depreciation_id')) {
            $assets->ByDepreciationId($request->input('depreciation_id'));
        }

        if ($request->filled('byod')) {
            $assets->where('assets.byod', '=', $request->input('byod'));
        }

        if ($request->filled('order_number')) {
            $assets->where('assets.order_number', '=', strval($request->input('order_number')));
        }

        foreach ($allCustomFields as $field) {
            if ($field->db_column_name() && $request->filled($field->db_column_name())) {
                $assets->where($field->db_column_name(), '=', $request->input($field->db_column_name()));
            }
        }

        $sortOverride = str_replace('custom_fields.', '', (string) $request->input('sort'));
        $columnSort = ($sortOverride !== '' && in_array($sortOverride, $allowedColumns, true))
            ? $sortOverride
            : 'assets.created_at';
        $order = $request->input('order') === 'asc' ? 'asc' : 'desc';

        switch ($sortOverride) {
            case 'model':
                $assets->OrderModels($order);
                break;
            case 'model_number':
                $assets->OrderModelNumber($order);
                break;
            case 'category':
                $assets->OrderCategory($order);
                break;
            case 'manufacturer':
                $assets->OrderManufacturer($order);
                break;
            case 'company':
                $assets->OrderCompany($order);
                break;
            case 'location':
                $assets->OrderLocation($order);
                break;
            case 'rtd_location':
                $assets->OrderRtdLocation($order);
                break;
            case 'status':
                $assets->OrderStatus($order);
                break;
            case 'supplier':
                $assets->OrderSupplier($order);
                break;
            case 'assigned_to':
                $assets->OrderAssigned($order);
                break;
            case 'jobtitle':
                $assets->OrderByJobTitle($order);
                break;
            case 'created_by':
                $assets->OrderByCreatedByName($order);
                break;
            case 'eol':
                $assets->orderBy('assets.asset_eol_date', $order);
                break;
            case 'primary_mac':
                $assets->OrderExternalSource($order, 'primary_mac');
                break;
            case 'primary_ip':
                $assets->OrderExternalSource($order, 'primary_ip');
                break;
            case 'external_os':
                $assets->OrderExternalSource($order, 'os');
                break;
            case 'external_os_version':
                $assets->OrderExternalSource($order, 'os_version');
                break;
            case 'last_seen':
                $assets->OrderExternalSource($order, 'last_seen');
                break;
            case 'licenses_count':
                $assets->orderLicensesCount($order);
                break;
            case 'components_count':
                $assets->orderComponentsCount($order);
                break;
            case 'maintenances_count':
                $assets->orderMaintenancesCount($order);
                break;
            case 'assigned_assets_count':
                $assets->orderAssignedAssetsCount($order);
                break;
            case 'age':
                $assets->orderBy('assets.purchase_date', $order === 'asc' ? 'desc' : 'asc');
                break;
            default:
                $numericSort = false;
                if (array_search($columnSort, $allCustomFields->pluck('db_column')->toArray()) !== false) {
                    foreach ($allCustomFields as $field) {
                        if (($field->db_column == $sortOverride) && ($field->format == 'NUMERIC')) {
                            $numericSort = true;
                            break;
                        }
                    }

                    if ($numericSort) {
                        $assets->orderByRaw(DB::getTablePrefix().'assets.'.$sortOverride.' * 1 '.$order);
                    } else {
                        $assets->orderBy('assets.'.$sortOverride, $order);
                    }
                } else {
                    $qualifiedSort = str_contains($columnSort, '.') ? $columnSort : 'assets.'.$columnSort;
                    $assets->orderBy($qualifiedSort, $order);
                }
                break;
        }

        $total = $assets->count();
        $offset = ($request->input('offset') > $total) ? $total : app('api_offset_value');
        $limit = app('api_limit_value');

        $ids = (clone $assets)->select('assets.id')->skip($offset)->take($limit)->pluck('id')->all();

        if (empty($ids)) {
            $resultAssets = Asset::query()->whereRaw('1 = 0')->get();
        } else {
            $idOrder = array_flip($ids);
            $resultAssets = Asset::query()
                ->withTrashed()
                ->whereIn('assets.id', $ids)
                ->setEagerLoads($assets->getEagerLoads())
                ->withCount([
                    'licenses as licenses_count',
                    'components as components_count',
                    'maintenances as maintenances_count',
                    'assignedAssets as assigned_assets_count' => fn ($q) => $q->withoutTrashed(),
                ])
                ->get()
                ->sortBy(fn ($model) => $idOrder[$model->getKey()] ?? PHP_INT_MAX)
                ->values();
        }

        if ($request->input('components')) {
            $resultAssets->loadMissing(['components' => function ($q): void {
                $q->orderBy('created_at', 'desc');
            }]);
        }

        return [
            'assets' => $resultAssets,
            'total' => $total,
            'transformer' => $transformer,
        ];
    }
}
