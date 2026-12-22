<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Enums\ActionType;
use App\Events\CheckoutableCheckedIn;
use App\Http\Traits\MigratesLegacyAssetLocations;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\LicenseSeat;
use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BulkCheckinAssetsHandler implements CommandHandler
{
    use MigratesLegacyAssetLocations;

    /**
     * @return array{
     *     status: string,
     *     asset_count: int,
     *     errors: array<string, mixed>,
     *     error_message: ?string,
     * }
     */
    public function handle(BulkCheckinAssetsCommand $command): array
    {
        $request = $command->request;
        $admin = $command->actor;

        if (! is_array($request->input('selected_assets'))) {
            return [
                'status' => 'no_assets_selected',
                'asset_count' => 0,
                'errors' => [],
                'error_message' => trans('admin/hardware/message.multi-checkin.no_assets_selected'),
            ];
        }

        $assetIds = array_filter($request->input('selected_assets'));
        $assets = Asset::withTrashed()->findOrFail($assetIds);

        $submittedLocation = null;
        if ($request->filled('location_id')) {
            $submittedLocation = Location::find($request->input('location_id'));

            if (! $submittedLocation) {
                return [
                    'status' => 'location_not_found',
                    'asset_count' => count($assetIds),
                    'errors' => [],
                    'error_message' => trans('admin/hardware/message.create.target_not_found.location'),
                ];
            }
        }

        $checkinAt = date('Y-m-d H:i:s');
        if ($request->filled('checkin_at') && $request->input('checkin_at') != date('Y-m-d')) {
            $checkinAt = $request->input('checkin_at');
        }

        $errors = [];

        DB::transaction(function () use ($assets, $admin, $checkinAt, $request, $submittedLocation, &$errors): void {
            foreach ($assets as $asset) {
                Gate::authorize('checkin', $asset);

                if (is_null($asset->assignedTo)) {
                    continue;
                }

                $target = $asset->assignedTo;

                $asset->expected_checkin = null;
                $asset->assignedTo()->disassociate($asset);
                $asset->accepted = null;

                if ($request->filled('status_id')) {
                    $asset->status_id = $request->input('status_id');
                }

                $this->migrateLegacyLocations($asset);

                $asset->location_id = $asset->rtd_location_id;

                if ($request->has('location_id')) {
                    if ($submittedLocation) {
                        $asset->location_id = $submittedLocation->id;
                        if ($request->input('update_default_location') == 0) {
                            $asset->rtd_location_id = $submittedLocation->id;
                        }
                    } else {
                        $asset->location_id = null;
                    }
                }

                $asset->last_checkin = $checkinAt;

                if ($request->boolean('checkin_licenses')) {
                    $asset->licenseseats->each(function (LicenseSeat $seat): void {
                        $seat->update(['assigned_to' => null]);
                    });
                }

                CheckoutAcceptance::pending()->whereHasMorph('checkoutable', [Asset::class], function (Builder $query) use ($asset): void {
                    $query->where('id', $asset->id);
                })->get()->each->delete();

                $asset->setLogActionType(ActionType::CheckinFrom);
                $asset->setLogTarget($target);
                $asset->setLogNote($request->input('note'));
                $asset->setLogActionDate($checkinAt);
                $asset->checkin_counter++;

                if ($asset->save()) {
                    if ($request->boolean('checkin_child_assets')) {
                        Asset::where('assigned_type', Asset::class)
                            ->where('assigned_to', $asset->id)
                            ->update(['location_id' => $asset->location_id]);
                    }

                    event(new CheckoutableCheckedIn($asset, $target, $admin, $request->input('note'), $checkinAt));
                } else {
                    $errors = array_merge_recursive($errors, $asset->getErrors()->toArray());
                }
            }
        });

        return [
            'status' => empty($errors) ? 'success' : 'errors',
            'asset_count' => count($assetIds),
            'errors' => $errors,
            'error_message' => null,
        ];
    }
}
