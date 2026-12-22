<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Helpers\Helper;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetAssetSelectlistHandler implements QueryHandler
{
    public function handle(GetAssetSelectlistQuery $query): LengthAwarePaginator
    {
        $request = $query->request;
        $actor = $query->actor;

        $assets = Asset::select([
            'assets.id',
            'assets.name',
            'assets.asset_tag',
            'assets.model_id',
            'assets.assigned_to',
            'assets.assigned_type',
            'assets.status_id',
        ])->with('model', 'status', 'assignedTo')
            ->NotArchived();

        $assets = Company::scopeCompanyables($assets);

        if ((Setting::getSettings()->full_multiple_companies_support == '1')
            && $request->filled('companyId')
            && ! $actor?->isSuperUser()) {
            $companyIds = array_values(array_filter(array_map('intval', explode(',', (string) $request->input('companyId')))));
            if (! empty($companyIds)) {
                if (Setting::getSettings()->null_company_is_floater) {
                    $assets->where(function ($q) use ($companyIds): void {
                        $q->whereIn('assets.company_id', $companyIds)
                            ->orWhereNull('assets.company_id');
                    });
                } else {
                    $assets->whereIn('assets.company_id', $companyIds);
                }
            }
        }

        if ($request->filled('excludeId')) {
            $assets->where('assets.id', '!=', (int) $request->input('excludeId'));
        }

        if ($request->filled('assignedTo')) {
            $assignedUserId = (int) $request->input('assignedTo');
            $assets->where('assets.assigned_to', $assignedUserId)
                ->where('assets.assigned_type', User::class);
        }

        if ($request->filled('statusType') && $request->input('statusType') === 'RTD') {
            $assets = $assets->RTD();
        }

        if ($request->filled('search')) {
            $assets = $assets->AssignedSearch($request->input('search'));
        }

        $paginated = Helper::paginateBuilderOrAll($assets);

        foreach ($paginated as $asset) {
            $asset->use_text = $asset->present()->fullName;

            if ($asset->checkedOutToUser() && $asset->assigned) {
                $asset->use_text .= ' → '.$asset->assigned->display_name;
            }

            if ($asset->status->getStatuslabelType() == 'pending') {
                $asset->use_text .= '('.$asset->status->getStatuslabelType().')';
            }

            $asset->use_image = $asset->getImageUrl() ? $asset->getImageUrl() : null;
        }

        return $paginated;
    }
}
