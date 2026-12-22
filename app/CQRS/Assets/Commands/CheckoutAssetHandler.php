<?php

namespace App\CQRS\Assets\Commands;

use App\Actions\Acceptances\CreateCheckoutAcceptanceAction;
use App\CQRS\Assets\Results\AssetCheckoutResult;
use App\CQRS\Assets\Support\AssetCheckoutTargetResolver;
use App\CQRS\Contracts\CommandHandler;
use App\Events\CheckoutableCheckedIn;
use App\Exceptions\CheckoutNotAllowed;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\LicenseSeat;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CheckoutAssetHandler implements CommandHandler
{
    public function __construct(
        private readonly AssetCheckoutTargetResolver $targetResolver,
    ) {}

    public function handle(CheckoutAssetCommand $command): AssetCheckoutResult
    {
        $request = $command->request;
        $admin = $command->actor;
        $asset = null;

        try {
            if (! $asset = Asset::find($command->assetId)) {
                return new AssetCheckoutResult(
                    status: 'not_found',
                    errorMessage: trans('admin/hardware/message.does_not_exist'),
                );
            }

            if (! $asset->availableForCheckout()) {
                return new AssetCheckoutResult(
                    status: 'not_available',
                    asset: $asset,
                    errorMessage: trans('admin/hardware/message.checkout.not_available'),
                );
            }

            Gate::authorize('checkout', $asset);

            if (! $asset->model) {
                return new AssetCheckoutResult(
                    status: 'invalid_model',
                    asset: $asset,
                    errorMessage: trans('admin/hardware/general.model_invalid_fix'),
                );
            }

            $target = $this->targetResolver->resolveWebTarget($request);

            if (! $asset->canCheckoutTo($target)) {
                $targetType = match (class_basename($target)) {
                    'User' => trans('general.user'),
                    'Location' => trans('general.location'),
                    default => trans('general.asset'),
                };

                return new AssetCheckoutResult(
                    status: 'company_mismatch',
                    asset: $asset,
                    errorMessage: trans('general.error_checkout_company_mismatch', [
                        'item' => trans('general.asset').' "'.$asset->display_name.'"',
                        'item_company' => $asset->company?->name ?? trans('general.unassigned'),
                        'target' => $targetType.' "'.($target->name ?? $target->username ?? $target->id).'"',
                    ]),
                );
            }

            $asset = $this->targetResolver->applyLocationFromTarget($asset, $target, $request->input('checkout_to_type'));

            foreach (['location_id', 'rtd_location_id'] as $field) {
                if (! $request->filled($field)) {
                    continue;
                }
                $submittedLocation = Location::find($request->input($field));
                if (! $submittedLocation) {
                    return new AssetCheckoutResult(
                        status: 'location_not_found',
                        asset: $asset,
                        errorMessage: trans('admin/hardware/message.create.target_not_found.location'),
                    );
                }
                $asset->{$field} = $submittedLocation->id;
            }

            $checkoutAt = date('Y-m-d H:i:s');
            if ($request->filled('checkout_at') && $request->input('checkout_at') != date('Y-m-d')) {
                $checkoutAt = $request->input('checkout_at');
            }

            $expectedCheckin = '';
            if ($request->filled('expected_checkin')) {
                $expectedCheckin = $request->input('expected_checkin');
            }

            if ($request->filled('status_id')) {
                $asset->status_id = $request->input('status_id');
            }

            $asset->requestable = $request->boolean('requestable');

            if (! empty($asset->licenseseats->all()) && $request->input('checkout_to_type') == 'user') {
                foreach ($asset->licenseseats as $seat) {
                    if ($seat->unreassignable_seat) {
                        return new AssetCheckoutResult(
                            status: 'license_unavailable',
                            asset: $asset,
                            errorMessage: trans('admin/licenses/message.checkout.unavailable'),
                        );
                    }

                    $isOccupiedByOther = $seat->assigned_to !== null && (int) $seat->assigned_to !== (int) $target->id;
                    if ($isOccupiedByOther && ! $seat->license->reassignable) {
                        return new AssetCheckoutResult(
                            status: 'license_unavailable',
                            asset: $asset,
                            errorMessage: trans('admin/licenses/message.checkout.unavailable'),
                        );
                    }
                }

                foreach ($asset->licenseseats as $seat) {
                    $previousHolderId = $seat->assigned_to;

                    if ($previousHolderId !== null && (int) $previousHolderId !== (int) $target->id) {
                        $displaced = User::withoutGlobalScopes()->find($previousHolderId);
                        if ($displaced) {
                            CheckoutAcceptance::pending()
                                ->where('checkoutable_type', LicenseSeat::class)
                                ->where('checkoutable_id', $seat->id)
                                ->where('assigned_to_id', $displaced->id)
                                ->get()
                                ->each(fn ($a) => $a->delete());

                            $seat->logCheckin($displaced, null);
                            event(new CheckoutableCheckedIn($seat, $displaced, $admin, null));
                        }
                    }

                    $seat->assigned_to = $target->id;
                    $seat->saveOrFail();
                }
            }

            $asset->custom_fill($request, false, 'display_checkout');

            $checkedOut = DB::transaction(function () use ($asset, $target, $admin, $checkoutAt, $expectedCheckin, $request): bool {
                $locked = Asset::whereKey($asset->id)->lockForUpdate()->first();
                if (! $locked || ! $locked->availableForCheckout()) {
                    return false;
                }

                return (bool) $asset->checkOut(
                    $target,
                    $admin,
                    $checkoutAt,
                    $expectedCheckin,
                    $request->input('note'),
                    $request->input('name'),
                    $asset->location_id,
                    $request->boolean('sign_in_place'),
                );
            });

            if ($checkedOut) {
                if ($request->boolean('sign_in_place') && $target instanceof User) {
                    $acceptance = CheckoutAcceptance::where('checkoutable_type', Asset::class)
                        ->where('checkoutable_id', $asset->id)
                        ->where('assigned_to_id', $target->id)
                        ->pending()
                        ->latest()
                        ->first();

                    if (! $acceptance) {
                        $acceptance = CreateCheckoutAcceptanceAction::run($asset, $target);
                    }

                    return new AssetCheckoutResult(
                        status: 'sign_in_place',
                        asset: $asset,
                        signInPlaceAcceptance: $acceptance,
                    );
                }

                return new AssetCheckoutResult(
                    status: 'success',
                    asset: $asset,
                );
            }

            return new AssetCheckoutResult(
                status: 'failed',
                asset: $asset,
                errorMessage: trans('admin/hardware/message.checkout.error'),
                errors: $asset->getErrors(),
            );
        } catch (ModelNotFoundException) {
            return new AssetCheckoutResult(
                status: 'target_not_found',
                asset: $asset,
                errorMessage: trans('admin/hardware/message.checkout.error'),
                errors: $asset?->getErrors(),
            );
        } catch (CheckoutNotAllowed $e) {
            return new AssetCheckoutResult(
                status: 'not_allowed',
                asset: $asset,
                errorMessage: $e->getMessage(),
            );
        }
    }
}
