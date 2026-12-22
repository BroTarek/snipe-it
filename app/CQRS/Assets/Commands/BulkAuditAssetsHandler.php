<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Enums\FileStorage;
use App\Http\Requests\UploadFileRequest;
use App\Models\Asset;
use App\Models\Location;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BulkAuditAssetsHandler implements CommandHandler
{
    /**
     * @return array{
     *     status: string,
     *     succeeded: int,
     *     errors: array<int, mixed>,
     *     error_message: ?string,
     * }
     */
    public function handle(BulkAuditAssetsCommand $command): array
    {
        $request = $command->request;

        if (! is_array($request->input('selected_assets'))) {
            return [
                'status' => 'no_assets_selected',
                'succeeded' => 0,
                'errors' => [],
                'error_message' => trans('admin/hardware/message.multi-audit.no_assets_selected'),
            ];
        }

        $assetIds = array_filter($request->input('selected_assets'));
        $assets = Asset::whereIn('id', $assetIds)->get();

        $submittedLocation = null;
        if ($request->filled('location_id')) {
            $submittedLocation = Location::find($request->input('location_id'));
            if (! $submittedLocation) {
                return [
                    'status' => 'location_not_found',
                    'succeeded' => 0,
                    'errors' => [],
                    'error_message' => trans('admin/hardware/message.create.target_not_found.location'),
                ];
            }

            if (Setting::getSettings()->scope_locations_fmcs) {
                $selectedCompanies = $assets->pluck('company_id')->filter()->unique();
                if ($selectedCompanies->count() > 1) {
                    $submittedLocation = null;
                }
            }
        }

        $errors = [];
        $succeeded = 0;

        DB::transaction(function () use ($assets, $request, $submittedLocation, &$errors, &$succeeded): void {
            foreach ($assets as $asset) {
                $lockedAsset = Asset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
                $rowError = $this->auditSingleAsset($lockedAsset, $request, $submittedLocation);
                if ($rowError === null) {
                    $succeeded++;
                } else {
                    $errors[$asset->id] = $rowError;
                }
            }
        });

        return [
            'status' => empty($errors) ? 'success' : 'errors',
            'succeeded' => $succeeded,
            'errors' => $errors,
            'error_message' => null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function auditSingleAsset(Asset $asset, UploadFileRequest $request, ?Location $submittedLocation): ?array
    {
        Gate::authorize('audit', $asset);

        if ($request->filled('next_audit_date')) {
            $asset->next_audit_date = $request->input('next_audit_date');
        }
        $asset->last_audit_date = date('Y-m-d H:i:s');

        if ($submittedLocation && $request->input('update_location') == '1') {
            $asset->location_id = $submittedLocation->id;
        }

        if (! $asset->isValid()) {
            return $asset->getErrors()->toArray();
        }

        $fileName = null;
        if ($request->hasFile('file.0')) {
            $fileName = $request->handleFile(FileStorage::Audits->privateStorageKey(), 'audit-'.$asset->id, $request->file('file.0'));
        }

        $asset->logAudit(
            $request->input('note'),
            $submittedLocation?->id,
            $fileName,
        );

        return null;
    }
}
