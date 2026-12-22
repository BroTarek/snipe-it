<?php

namespace App\CQRS\Assets\Commands;

use App\CQRS\Assets\Support\AssetCheckoutTargetResolver;
use App\CQRS\Contracts\CommandHandler;
use App\Events\CheckoutablesCheckedOutInBulk;
use App\Models\Asset;
use App\Models\Setting;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BulkCheckoutAssetsHandler implements CommandHandler
{
    public function __construct(
        private readonly AssetCheckoutTargetResolver $targetResolver,
    ) {}

    /**
     * @return array{
     *     status: string,
     *     asset_ids: array<int, int|string>,
     *     errors: array<string, mixed>,
     *     error_message: ?string,
     * }
     */
    public function handle(BulkCheckoutAssetsCommand $command): array
    {
        $request = $command->request;
        $admin = $command->actor;

        try {
            $target = $this->targetResolver->resolveWebTarget($request);

            if (! is_array($request->input('selected_assets'))) {
                return [
                    'status' => 'no_assets_selected',
                    'asset_ids' => [],
                    'errors' => [],
                    'error_message' => trans('admin/hardware/message.checkout.no_assets_selected'),
                ];
            }

            $assetIds = array_filter($request->input('selected_assets'));
            $assets = Asset::findOrFail($assetIds);

            if ($assets->pluck('assigned_to')->unique()->filter()->isNotEmpty()) {
                return [
                    'status' => 'already_checked_out',
                    'asset_ids' => $assetIds,
                    'errors' => [],
                    'error_message' => trans('general.error_assets_already_checked_out'),
                ];
            }

            if (Setting::getSettings()->full_multiple_companies_support) {
                $companyIds = $assets->pluck('company_id')->filter()->unique();

                if ($companyIds->isNotEmpty()) {
                    if ($companyIds->count() > 1) {
                        $mismatch = true;
                    } else {
                        $mismatch = ! $assets->first()->canCheckoutTo($target);
                    }

                    if ($mismatch) {
                        return [
                            'status' => 'company_mismatch',
                            'asset_ids' => $assetIds,
                            'errors' => [],
                            'error_message' => trans('general.error_user_company_multiple'),
                        ];
                    }
                }
            }

            if ($request->input('checkout_to_type') == 'asset') {
                foreach ($assetIds as $assetId) {
                    if ($target->id == $assetId) {
                        return [
                            'status' => 'self_checkout',
                            'asset_ids' => $assetIds,
                            'errors' => [],
                            'error_message' => 'You cannot check an asset out to itself.',
                        ];
                    }
                }
            }

            $checkoutAt = date('Y-m-d H:i:s');
            if ($request->filled('checkout_at') && $request->input('checkout_at') != date('Y-m-d')) {
                $checkoutAt = $request->input('checkout_at');
            }

            $expectedCheckin = '';
            if ($request->filled('expected_checkin')) {
                $expectedCheckin = $request->input('expected_checkin');
            }

            $errors = [];

            DB::transaction(function () use ($target, $admin, $checkoutAt, $expectedCheckin, &$errors, $assets, $request): void {
                foreach ($assets as $asset) {
                    Gate::authorize('checkout', $asset);

                    if ($request->filled('status_id')) {
                        $asset->status_id = $request->input('status_id');
                    }

                    $asset->requestable = $request->boolean('requestable');

                    $locked = Asset::whereKey($asset->id)->lockForUpdate()->first();
                    if (! $locked || ! $locked->availableForCheckout()) {
                        $errors = array_merge_recursive($errors, [
                            'asset_'.$asset->id => [trans('admin/hardware/message.checkout.not_available')],
                        ]);

                        continue;
                    }

                    $checkoutSuccess = $asset->checkOut($target, $admin, $checkoutAt, $expectedCheckin, e($request->input('note')), $asset->name, null);

                    if ($target->location_id != '') {
                        $asset->location_id = $target->location_id;
                        $asset::withoutEvents(function () use ($asset): void {
                            $asset->save();
                        });
                    }

                    if (! $checkoutSuccess) {
                        $errors = array_merge_recursive($errors, $asset->getErrors()->toArray());
                    }
                }
            });

            if (! $errors) {
                CheckoutablesCheckedOutInBulk::dispatch(
                    $assets,
                    $target,
                    $admin,
                    $checkoutAt,
                    $expectedCheckin,
                    e($request->get('note')),
                );

                return [
                    'status' => 'success',
                    'asset_ids' => $assetIds,
                    'errors' => [],
                    'error_message' => null,
                ];
            }

            return [
                'status' => 'errors',
                'asset_ids' => $assetIds,
                'errors' => $errors,
                'error_message' => null,
            ];
        } catch (ModelNotFoundException) {
            return [
                'status' => 'not_found',
                'asset_ids' => is_array($request->input('selected_assets')) ? $request->input('selected_assets') : [],
                'errors' => [],
                'error_message' => null,
            ];
        }
    }
}
