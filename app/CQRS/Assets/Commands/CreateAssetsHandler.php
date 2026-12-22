<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Enums\FileStorage;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Company;
use App\Models\Location;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class CreateAssetsHandler implements CommandHandler
{
    /**
     * @return array{
     *     status: string,
     *     asset: ?Asset,
     *     successes: list<string>,
     *     failures: list<string>,
     *     serial_errors: array<string, string>,
     *     error_message: ?string,
     *     checkout_skipped_for_permission: bool,
     * }
     */
    public function handle(CreateAssetsCommand $command): array
    {
        $request = $command->request;
        $actor = $command->actor;

        $requestedCheckout = $request->filled('assigned_user')
            || $request->filled('assigned_asset')
            || $request->filled('assigned_location');

        $checkoutSkippedForPermission = $requestedCheckout && ! Gate::allows('checkout', Asset::class);
        if ($checkoutSkippedForPermission) {
            $clearAssignment = [
                'assigned_user' => null,
                'assigned_asset' => null,
                'assigned_location' => null,
                'assigned_to' => null,
            ];
            $request->merge($clearAssignment);
            request()->merge($clearAssignment);
        }

        $assetTags = $request->input('asset_tags');
        $model = AssetModel::find($request->input('model_id'));
        $serialErrors = [];
        $serials = $request->input('serials');
        $settings = Setting::getSettings();

        for ($a = 1, $aMax = count($assetTags); $a <= $aMax; $a++) {
            if ($model && $model->require_serial === 1 && empty($serials[$a])) {
                $serialErrors["serials.$a"] = trans('admin/hardware/form.serial_required', ['number' => $a]);
            }
        }

        if (! empty($serialErrors)) {
            return [
                'status' => 'serial_errors',
                'asset' => null,
                'successes' => [],
                'failures' => [],
                'serial_errors' => $serialErrors,
                'error_message' => null,
                'checkout_skipped_for_permission' => $checkoutSkippedForPermission,
            ];
        }

        $asset = null;
        $companyId = Company::getIdForCurrentUser($request->input('company_id'));
        $successes = [];
        $failures = [];

        try {
            DB::beginTransaction();

            for ($a = 1, $aMax = count($assetTags); $a <= $aMax; $a++) {
                $asset = new Asset;
                $asset->model()->associate($model);
                $asset->name = $request->input('name');

                if ($serials && array_key_exists($a, $serials)) {
                    $asset->serial = $serials[$a];
                }

                if ($assetTags && array_key_exists($a, $assetTags)) {
                    $asset->asset_tag = $assetTags[$a];
                }

                $asset->company_id = $companyId;
                $asset->model_id = $request->input('model_id');
                $asset->order_number = $request->input('order_number');
                $asset->notes = $request->input('notes');
                $asset->created_by = $actor?->id;
                $asset->status_id = request('status_id');
                $asset->warranty_months = request('warranty_months', null);
                $asset->purchase_cost = request('purchase_cost');
                $asset->purchase_date = request('purchase_date', null);
                $asset->asset_eol_date = request('asset_eol_date', null);
                $asset->assigned_to = request('assigned_to', null);
                $asset->supplier_id = request('supplier_id', null);
                $asset->requestable = request('requestable', 0);
                $asset->rtd_location_id = request('rtd_location_id', null);
                $asset->byod = request('byod', 0);

                if (! empty($settings->audit_interval)) {
                    $asset->next_audit_date = Carbon::now()->addMonths((int) $settings->audit_interval)->toDateString();
                }

                if (! request('assigned_user') && ! request('assigned_asset') && ! request('assigned_location')) {
                    $asset->location_id = $request->input('rtd_location_id', null);
                }

                if ($request->has('use_cloned_image')) {
                    $cloned = Asset::findOrFail($request->input('clone_image_from_id'));
                    Gate::authorize('clone', $cloned);

                    $sourceImage = $cloned->image;
                    if ($sourceImage) {
                        $newImageName = 'clone-'.date('U').'-'.$sourceImage;
                        $copied = Storage::disk('public')->copy(
                            FileStorage::Assets->publicPath().$sourceImage,
                            FileStorage::Assets->publicPath().$newImageName,
                        );
                        if ($copied) {
                            $asset->image = $newImageName;
                        }
                    }
                } else {
                    $request->handleImages($asset);
                }

                $asset->custom_fill($request, only_present: false);

                if ($asset->isValid() && $asset->save()) {
                    $target = null;
                    $location = null;

                    if ($userId = request('assigned_user')) {
                        $target = User::find($userId);
                        if (! $target) {
                            DB::rollBack();

                            return [
                                'status' => 'target_not_found',
                                'asset' => $asset,
                                'successes' => [],
                                'failures' => [],
                                'serial_errors' => [],
                                'error_message' => trans('admin/hardware/message.create.target_not_found.user'),
                                'checkout_skipped_for_permission' => $checkoutSkippedForPermission,
                            ];
                        }
                        $location = $target->location_id;
                    } elseif ($assetId = request('assigned_asset')) {
                        $target = Asset::find($assetId);
                        if (! $target) {
                            DB::rollBack();

                            return [
                                'status' => 'target_not_found',
                                'asset' => $asset,
                                'successes' => [],
                                'failures' => [],
                                'serial_errors' => [],
                                'error_message' => trans('admin/hardware/message.create.target_not_found.asset'),
                                'checkout_skipped_for_permission' => $checkoutSkippedForPermission,
                            ];
                        }
                        $location = $target->location_id;
                    } elseif ($locationId = request('assigned_location')) {
                        $target = Location::find($locationId);
                        if (! $target) {
                            DB::rollBack();

                            return [
                                'status' => 'target_not_found',
                                'asset' => $asset,
                                'successes' => [],
                                'failures' => [],
                                'serial_errors' => [],
                                'error_message' => trans('admin/hardware/message.create.target_not_found.location'),
                                'checkout_skipped_for_permission' => $checkoutSkippedForPermission,
                            ];
                        }
                        $location = $target->id;
                    }

                    if (isset($target)) {
                        $asset->checkOut($target, $actor, date('Y-m-d H:i:s'), $request->input('expected_checkin', null), 'Checked out on asset creation', $request->input('name'), $location);
                    }

                    $successes[] = "<a href='".route('hardware.show', $asset)."' style='color: white;'>".e($asset->asset_tag).'</a>';
                } else {
                    $asset->throwValidationException();
                    $failures[] = implode(',', $asset->getErrors()->all());
                }
            }
        } catch (\Throwable $e) {
            Log::debug('Caught exception in multi-create - rolling back: '.$e->getMessage());
            DB::rollBack();
            throw $e;
        }

        DB::commit();

        return [
            'status' => ! empty($successes) ? 'success' : 'failed',
            'asset' => $asset,
            'successes' => $successes,
            'failures' => $failures,
            'serial_errors' => [],
            'error_message' => null,
            'checkout_skipped_for_permission' => $checkoutSkippedForPermission,
        ];
    }
}
