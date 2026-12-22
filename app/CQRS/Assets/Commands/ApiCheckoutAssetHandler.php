<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Contracts\CommandHandler;
use App\Helpers\Helper;
use App\Models\Asset;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ApiCheckoutAssetHandler implements CommandHandler
{
    /**
     * @return array<string, mixed>
     */
    public function handle(ApiCheckoutAssetCommand $command): array
    {
        $request = $command->request;

        if ($command->assetTag !== null) {
            $byTag = Asset::where('asset_tag', $command->assetTag)->first();
            if (! $byTag) {
                return Helper::formatStandardApiResponse('error', null, 'Asset not found');
            }
            $assetId = $byTag->id;
        } else {
            $assetId = $command->assetId;
        }

        Gate::authorize('checkout', Asset::class);
        $asset = Asset::findOrFail($assetId);

        if (! $asset->availableForCheckout()) {
            return Helper::formatStandardApiResponse('error', ['asset' => e($asset->asset_tag)], trans('admin/hardware/message.checkout.not_available'));
        }

        Gate::authorize('checkout', $asset);

        $errorPayload = [
            'asset' => [
                'id' => $asset->id,
                'asset_tag' => $asset->asset_tag,
            ],
        ];

        $target = null;

        if ($request->input('checkout_to_type') == 'location') {
            $target = Location::withoutGlobalScopes()->find($request->input('assigned_location'));
            $asset->location_id = $target ? $target->id : '';
            $errorPayload['target_id'] = $request->input('assigned_location');
            $errorPayload['target_type'] = 'location';
        } elseif ($request->input('checkout_to_type') == 'asset') {
            $target = Asset::withoutGlobalScopes()->where('id', '!=', $assetId)->find($request->input('assigned_asset'));
            $asset->location_id = $target ? ($target->location_id ?: $target->rtd_location_id) : '';
            $errorPayload['target_id'] = $request->input('assigned_asset');
            $errorPayload['target_type'] = 'asset';
        } elseif ($request->input('checkout_to_type') == 'user') {
            $target = User::withoutGlobalScopes()->find($request->input('assigned_user'));
            $asset->location_id = ($target && isset($target->location_id)) ? $target->location_id : '';
            $errorPayload['target_id'] = $request->input('assigned_user');
            $errorPayload['target_type'] = 'user';
        }

        if (isset($target) && ! empty($target->deleted_at)) {
            $target = null;
        }

        if ($request->filled('status_id')) {
            $asset->status_id = $request->input('status_id');
        }

        if ($request->has('requestable')) {
            $asset->requestable = $request->boolean('requestable');
        }

        if (! isset($target)) {
            return Helper::formatStandardApiResponse('error', $errorPayload, 'Checkout target for asset '.e($asset->asset_tag).' is invalid - '.$errorPayload['target_type'].' does not exist.');
        }

        if (! $asset->canCheckoutTo($target)) {
            return Helper::formatStandardApiResponse('error', null, trans('general.error_user_company'));
        }

        $checkoutAt = $request->input('checkout_at', date('Y-m-d H:i:s'));
        $expectedCheckin = $request->input('expected_checkin', null);
        $note = $request->input('note', null);
        $assetName = $request->has('name') ? $request->input('name') : $asset->name;
        $actor = $command->actor;

        $wasCheckedOut = DB::transaction(function () use ($asset, $target, $actor, $checkoutAt, $expectedCheckin, $note, $assetName): bool {
            $locked = Asset::whereKey($asset->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->availableForCheckout()) {
                return false;
            }

            return (bool) $asset->checkOut($target, $actor, $checkoutAt, $expectedCheckin, $note, $assetName, $asset->location_id);
        });

        if ($wasCheckedOut) {
            return Helper::formatStandardApiResponse('success', ['asset' => e($asset->asset_tag)], trans('admin/hardware/message.checkout.success'));
        }

        return Helper::formatStandardApiResponse('error', ['asset' => e($asset->asset_tag)], trans('admin/hardware/message.checkout.error'));
    }
}
