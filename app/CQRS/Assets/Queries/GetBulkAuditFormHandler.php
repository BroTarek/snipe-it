<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Contracts\QueryHandler;
use App\Models\Asset;
use App\Models\Setting;
use Carbon\Carbon;

class GetBulkAuditFormHandler implements QueryHandler
{
    /**
     * @return array{
     *     next_audit_date: ?string,
     *     shared_company_id: ?int,
     *     hide_location_fields: bool,
     * }
     */
    public function handle(GetBulkAuditFormQuery $query): array
    {
        $settings = Setting::getSettings();

        $nextAuditDate = $settings->audit_interval
            ? Carbon::now()->addMonths((int) $settings->audit_interval)->toDateString()
            : null;

        [$sharedCompanyId, $hideLocationFields] = $this->auditLocationVisibility($settings, $query->selectedAssetIds);

        return [
            'next_audit_date' => $nextAuditDate,
            'shared_company_id' => $sharedCompanyId,
            'hide_location_fields' => $hideLocationFields,
        ];
    }

    /**
     * @param  array<int, int|string>|null  $selected
     * @return array{0: ?int, 1: bool}
     */
    private function auditLocationVisibility(Setting $settings, ?array $selected): array
    {
        if (! $settings->scope_locations_fmcs) {
            return [null, false];
        }

        if (! is_array($selected) || empty($selected)) {
            return [null, false];
        }

        $companyIds = Asset::whereIn('id', $selected)
            ->distinct()
            ->pluck('company_id')
            ->filter(fn ($id) => $id !== null)
            ->unique();

        if ($companyIds->count() === 1) {
            return [(int) $companyIds->first(), false];
        }

        if ($companyIds->count() > 1) {
            return [null, true];
        }

        return [null, false];
    }
}
