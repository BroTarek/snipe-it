<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Helpers\Helper;
use App\Http\Traits\MigratesLegacyAssetLocations;
use App\Models\Asset;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ApiCheckinAssetHandler implements CommandHandler
{
    use MigratesLegacyAssetLocations;

    /**
     * @return array<string, mixed>
     */
    public function handle(ApiCheckinAssetCommand $command): array
    {
        $request = $command->request;
        $assetId = $command->assetId;

        if ($command->resolveByBody) {
            Gate::authorize('checkin', Asset::class);

            $resolved = $this->resolveCheckinAssetFromBody($request, $command->tag);

            if (! $resolved) {
                $displayKey = $command->tag
                    ?? $request->input('checkin_key')
                    ?? $request->input('asset_tag');

                return Helper::formatStandardApiResponse('error', [
                    'asset' => e($displayKey),
                ], 'Asset with tag '.e($displayKey).' not found');
            }

            $assetId = $resolved->id;
        }

        $asset = Asset::with('model')->findOrFail($assetId);
        Gate::authorize('checkin', $asset);

        $actor = $command->actor;

        $outcome = DB::transaction(function () use ($asset, $request, $actor): array {
            $locked = Asset::with(['model', 'licenseseats'])
                ->whereKey($asset->id)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return ['status' => 'already_checked_in', 'asset' => $asset];
            }

            $target = $locked->assignedTo;
            $alreadyCheckedIn = is_null($target);

            $hasFieldUpdates = $request->filled('status_id')
                || $request->filled('location_id')
                || $request->has('name')
                || $request->input('clear_name') == '1';

            if ($alreadyCheckedIn && ! $hasFieldUpdates) {
                return ['status' => 'already_checked_in', 'asset' => $locked];
            }

            if (! $alreadyCheckedIn) {
                $locked->expected_checkin = null;
                $locked->last_checkin = now();
                $locked->assignedTo()->disassociate($locked);
                $locked->accepted = null;
            }

            if ($request->input('clear_name') == '1') {
                $locked->name = null;
            } elseif ($request->has('name')) {
                $locked->name = $request->input('name');
            }

            $this->migrateLegacyLocations($locked);

            if (! $alreadyCheckedIn) {
                $locked->location_id = $locked->rtd_location_id;
            }

            if ($request->filled('location_id')) {
                $locked->location_id = $request->input('location_id');

                if ($request->input('update_default_location')) {
                    $locked->rtd_location_id = $request->input('location_id');
                }
            }

            if ($request->filled('status_id')) {
                $locked->status_id = $request->input('status_id');
            }

            $checkinAt = $request->filled('checkin_at') ? $request->input('checkin_at').' '.date('H:i:s') : date('Y-m-d H:i:s');

            if (! $alreadyCheckedIn) {
                $saved = $locked->saveCheckin($target, $actor, $request->input('note'), $checkinAt);

                return ['status' => $saved ? 'success' : 'save_failed', 'asset' => $locked];
            }

            if (! $locked->save()) {
                return ['status' => 'save_failed', 'asset' => $locked];
            }

            return ['status' => 'updated_without_checkin', 'asset' => $locked];
        });

        $asset = $outcome['asset'];

        if ($outcome['status'] === 'already_checked_in') {
            return Helper::formatStandardApiResponse('error', [
                'asset_tag' => e($asset->asset_tag),
                'model' => e($asset->model->name),
                'model_number' => e($asset->model->model_number),
            ], trans('admin/hardware/message.checkin.already_checked_in'));
        }

        if ($outcome['status'] === 'updated_without_checkin') {
            return Helper::formatStandardApiResponse('success', [
                'asset_tag' => e($asset->asset_tag),
                'model' => e($asset->model->name),
                'model_number' => e($asset->model->model_number),
            ], trans('admin/hardware/message.checkin.updated_without_checkin'));
        }

        if ($outcome['status'] === 'success') {
            return Helper::formatStandardApiResponse('success', [
                'asset_tag' => e($asset->asset_tag),
                'model' => e($asset->model->name),
                'model_number' => e($asset->model->model_number),
            ], trans('admin/hardware/message.checkin.success'));
        }

        return Helper::formatStandardApiResponse('error', ['asset' => e($asset->asset_tag)], trans('admin/hardware/message.checkin.error'));
    }

    private function resolveCheckinAssetFromBody(Request $request, ?string $tag): ?Asset
    {
        if ($tag !== null) {
            return Asset::where('asset_tag', $tag)->first();
        }

        $settings = Setting::getSettings();
        $checkinByField = $request->input('checkin_by_field', 'asset_tag');
        $checkinKey = $request->input('checkin_key', null);

        if ($settings->unique_serial == '1' && $checkinByField === 'serial' && $checkinKey) {
            return Asset::where('serial', '=', trim($checkinKey))->first();
        }

        if ($checkinByField === 'asset_tag' && $checkinKey) {
            return Asset::where('asset_tag', '=', trim($checkinKey))->first();
        }

        if ($request->filled('asset_tag')) {
            return Asset::where('asset_tag', '=', $request->input('asset_tag'))->first();
        }

        return null;
    }
}
