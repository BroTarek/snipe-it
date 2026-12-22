<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Assets\Support\AssetCheckoutTargetResolver;
use App\CQRS\Contracts\CommandHandler;
use App\Models\Asset;
use App\Models\AssetModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ApiCreateAssetHandler implements CommandHandler
{
    public function __construct(
        private readonly AssetCheckoutTargetResolver $targetResolver,
    ) {}

    /**
     * @return array{
     *     status: string,
     *     asset: ?Asset,
     *     message: ?string,
     *     errors: mixed,
     * }
     */
    public function handle(ApiCreateAssetCommand $command): array
    {
        $request = $command->request;
        $actor = $command->actor;

        $model = AssetModel::find((int) $request->input('model_id'));

        $asset = new Asset;
        $asset->model()->associate($model);
        $asset->fill($request->validated());
        $asset->created_by = $actor?->id;

        if ($request->has('image_source')) {
            $request->offsetSet('image', $request->offsetGet('image_source'));
        }

        $request->handleImages($asset);
        $asset->custom_fill($request, true);

        $target = $this->targetResolver->resolveApiTargetForMutation($request);
        $requestedCheckout = $request->filled('assigned_user')
            || $request->filled('assigned_asset')
            || $request->filled('assigned_location');

        if ($requestedCheckout && ! $target) {
            return [
                'status' => 'error',
                'asset' => null,
                'message' => trans('admin/hardware/message.does_not_exist'),
                'errors' => null,
            ];
        }

        $checkoutSkippedForPermission = $requestedCheckout && ! Gate::allows('checkout', $asset);
        if ($checkoutSkippedForPermission) {
            $requestedCheckout = false;
            $target = null;
        }

        if ($requestedCheckout && ! $asset->canCheckoutTo($target)) {
            return [
                'status' => 'error',
                'asset' => null,
                'message' => trans('general.error_user_company'),
                'errors' => null,
            ];
        }

        $stored = DB::transaction(function () use ($asset, $request, $target, $requestedCheckout, $actor): bool {
            if (! $asset->save()) {
                return false;
            }

            if ($requestedCheckout) {
                return (bool) $asset->checkOut($target, $actor, date('Y-m-d H:i:s'), '', 'Checked out on asset creation', e($request->input('name')));
            }

            return true;
        });

        if ($stored) {
            if ($asset->image) {
                $asset->image = $asset->getImageUrl();
            }

            $message = $checkoutSkippedForPermission
                ? trans('admin/hardware/message.create.success_no_checkout')
                : trans('admin/hardware/message.create.success');

            return [
                'status' => 'success',
                'asset' => $asset,
                'message' => $message,
                'errors' => null,
            ];
        }

        return [
            'status' => 'validation_error',
            'asset' => $asset,
            'message' => null,
            'errors' => $asset->getErrors(),
        ];
    }
}
