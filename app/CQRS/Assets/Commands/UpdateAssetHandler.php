<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Enums\ActionType;
use App\Enums\FileStorage;
use App\Events\CheckoutableCheckedIn;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Company;
use App\Models\Statuslabel;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class UpdateAssetHandler implements CommandHandler
{
    /**
     * @return array{
     *     status: string,
     *     asset: Asset,
     *     warning_message: ?string,
     * }
     */
    public function handle(UpdateAssetCommand $command): array
    {
        $request = $command->request;
        $asset = $command->asset;
        $actor = $command->actor;

        $asset->status_id = $request->input('status_id', null);
        $asset->warranty_months = $request->input('warranty_months', null);
        $asset->purchase_cost = $request->input('purchase_cost', null);
        $asset->purchase_date = $request->input('purchase_date', null);
        $asset->next_audit_date = $request->input('next_audit_date', null);

        if ($request->filled('purchase_date') && ! $request->filled('asset_eol_date') && ($asset->model?->eol > 0)) {
            $asset->purchase_date = $request->input('purchase_date', null);
            $asset->asset_eol_date = Carbon::parse($request->input('purchase_date'))->addMonths($asset->model->eol)->format('Y-m-d');
            $asset->eol_explicit = false;
        } elseif ($request->filled('asset_eol_date')) {
            $asset->asset_eol_date = $request->input('asset_eol_date', null);
            $months = (int) Carbon::parse($asset->asset_eol_date)->diffInMonths($asset->purchase_date, true);
            if ($asset->model->eol) {
                $asset->eol_explicit = ($months != $asset->model->eol > 0);
            } else {
                $asset->eol_explicit = true;
            }
        } elseif (! $request->filled('asset_eol_date') && (($asset->model?->eol) == 0)) {
            $asset->asset_eol_date = null;
            $asset->eol_explicit = false;
        }

        $asset->supplier_id = $request->input('supplier_id', null);
        $asset->expected_checkin = $request->input('expected_checkin', null);
        $asset->requestable = $request->input('requestable', 0);
        $asset->rtd_location_id = $request->input('rtd_location_id', null);

        if ($request->has('location_id')) {
            $asset->location_id = $request->input('location_id');
        }
        $asset->byod = $request->input('byod', 0);

        $status = Statuslabel::find($request->input('status_id'));
        $target = $asset->assignedTo;
        $checkinEvent = null;

        if ($status && ($status->getStatuslabelType() != 'pending') && ($status->getStatuslabelType() != 'deployable') && $target) {
            $asset->assigned_to = null;
            $asset->assigned_type = null;
            $asset->accepted = null;
            $asset->last_checkin = now();
            $asset->setLogActionType(ActionType::CheckinFrom);
            $asset->setLogTarget($target);
            $asset->setLogNote('Checkin on asset update with '.$status->getStatuslabelType().' status');
            $asset->checkin_counter++;
            $checkinEvent = new CheckoutableCheckedIn($asset, $target, $actor, 'Checkin on asset update with '.$status->getStatuslabelType().' status', date('Y-m-d H:i:s'));
        }

        if ($request->filled('image_delete')) {
            try {
                Storage::disk('public')->delete(FileStorage::Assets->publicPath().basename($asset->image));
                $asset->image = '';
            } catch (\Exception $e) {
                Log::info($e);
            }
        }

        $serial = $request->input('serials');
        $asset->serial = $serial;
        if (is_array($serial)) {
            $asset->serial = $serial[1];
        }

        $asset->name = $request->input('name');
        $asset->company_id = Company::getIdForCurrentUser($request->input('company_id'));
        $asset->model_id = $request->input('model_id');
        $asset->order_number = $request->input('order_number');

        $assetTags = $request->input('asset_tags');
        $asset->asset_tag = $assetTags;
        if (is_array($assetTags)) {
            $asset->asset_tag = $assetTags[1];
        }

        $asset->notes = $request->input('notes');

        $request->handleImages($asset);

        $model = AssetModel::find($request->input('model_id'));
        $asset->custom_fill($request, only_present: false);

        if ($model && $model->require_serial === 1 && empty($serial[1])) {
            return [
                'status' => 'serial_required_warning',
                'asset' => $asset,
                'warning_message' => trans('admin/hardware/form.serial_required_post_model_update', [
                    'asset_model' => $model->name,
                ]),
            ];
        }

        if ($asset->save()) {
            if ($checkinEvent !== null) {
                event($checkinEvent);
            }

            return [
                'status' => 'success',
                'asset' => $asset,
                'warning_message' => null,
            ];
        }

        return [
            'status' => 'failed',
            'asset' => $asset,
            'warning_message' => null,
        ];
    }
}
