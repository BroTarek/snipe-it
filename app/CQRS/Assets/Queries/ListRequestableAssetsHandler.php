<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\Asset;
use App\Models\CustomField;

class ListRequestableAssetsHandler implements QueryHandler
{
    /**
     * @return array{
     *     assets: \Illuminate\Database\Eloquent\Collection<int, Asset>,
     *     total: int,
     * }
     */
    public function handle(ListRequestableAssetsQuery $query): array
    {
        $request = $query->request;

        $allowedColumns = [
            'name',
            'asset_tag',
            'serial',
            'model_number',
            'image',
            'expected_checkin',
        ];

        $allCustomFields = CustomField::all();

        foreach ($allCustomFields as $field) {
            if ($field->show_in_requestable_list == '1' && $field->field_encrypted == '0' && $field->db_column) {
                $allowedColumns[] = $field->db_column_name();
            }
        }

        $assets = Asset::select('assets.*')
            ->with(
                'location',
                'status',
                'assetlog',
                'company',
                'assignedTo',
                'model.category',
                'model.manufacturer',
                'custom_fieldset',
                'supplier',
                'requests',
            );

        if ($request->filled('search')) {
            $search = $request->input('search');
            $assets->where(function ($q) use ($search, $allCustomFields): void {
                $q->where('assets.name', 'LIKE', '%'.$search.'%')
                    ->orWhere('assets.asset_tag', 'LIKE', '%'.$search.'%')
                    ->orWhere('assets.serial', 'LIKE', '%'.$search.'%')
                    ->orWhereHas('model', function ($mq) use ($search): void {
                        $mq->where('models.name', 'LIKE', '%'.$search.'%')
                            ->orWhere('models.model_number', 'LIKE', '%'.$search.'%');
                    });

                foreach ($allCustomFields as $field) {
                    if ($field->show_in_requestable_list == '1' && $field->field_encrypted == '0' && $field->db_column) {
                        $q->orWhere('assets.'.$field->db_column_name(), 'LIKE', '%'.$search.'%');
                    }
                }
            });
        }

        foreach ($allCustomFields as $field) {
            if ($field->show_in_requestable_list != '1' || $field->field_encrypted != '0') {
                continue;
            }
            if ($request->filled($field->db_column_name())) {
                $assets->where($field->db_column_name(), '=', $request->input($field->db_column_name()));
            }
        }

        $order = $request->input('order') === 'asc' ? 'asc' : 'desc';
        $sortOverride = str_replace('custom_fields.', '', (string) $request->input('sort'));
        $columnSort = ($sortOverride !== '' && in_array($sortOverride, $allowedColumns, true))
            ? $sortOverride
            : 'assets.created_at';

        switch ($request->input('sort')) {
            case 'model':
                $assets->OrderModels($order);
                break;
            case 'model_number':
                $assets->OrderModelNumber($order);
                break;
            case 'location':
                $assets->OrderLocation($order);
                break;
            default:
                $assets->orderBy($columnSort, $order);
                break;
        }

        $assets->requestable();

        $total = $assets->count();
        $offset = ($request->input('offset') > $total) ? $total : app('api_offset_value');
        $limit = app('api_limit_value');

        return [
            'assets' => $assets->skip($offset)->take($limit)->get(),
            'total' => $total,
        ];
    }
}
