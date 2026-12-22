<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\ComponentAssignment;

class ListAssignedComponentsHandler implements QueryHandler
{
    /**
     * @return array{
     *     components: \Illuminate\Database\Eloquent\Collection<int, ComponentAssignment>,
     *     total: int,
     * }
     */
    public function handle(ListAssignedComponentsQuery $query): array
    {
        $asset = $query->asset;
        $request = $query->request;

        $asset->loadCount('components');

        $allowedColumns = [
            'created_at',
            'assigned_qty',
            'note',
        ];

        $componentCheckouts = ComponentAssignment::where('asset_id', $asset->id)
            ->with('adminuser')
            ->with('component');

        $sortOverride = (string) $request->input('sort');
        $columnSort = ($sortOverride !== '' && in_array($sortOverride, $allowedColumns, true))
            ? $sortOverride
            : 'created_at';
        $order = $request->input('order') === 'asc' ? 'asc' : 'desc';

        switch ($sortOverride) {
            case 'created_by':
                $componentCheckouts = $componentCheckouts->OrderByCreatedByName($order);
                break;
            case 'name':
                $componentCheckouts = $componentCheckouts->OrderByComponentName($order);
                break;
            default:
                $componentCheckouts = $componentCheckouts->orderBy($columnSort, $order);
                break;
        }

        $total = $componentCheckouts->count();
        $offset = ($request->input('offset') > $total) ? $total : app('api_offset_value');
        $limit = app('api_limit_value');

        return [
            'components' => $componentCheckouts->skip($offset)->take($limit)->get(),
            'total' => $total,
        ];
    }
}
