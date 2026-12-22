<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\License;
use App\Models\LicenseSeat;
use Illuminate\Support\Collection;

class GetAssetLicensesHandler implements QueryHandler
{
    /**
     * @return Collection<int, LicenseSeat>
     */
    public function handle(GetAssetLicensesQuery $query): Collection
    {
        return $query->asset->licenseseats()->get()->filter(function (LicenseSeat $seat): bool {
            return License::find($seat->license_id) !== null;
        })->values();
    }
}
