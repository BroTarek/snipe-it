<?php

namespace App\Http\Controllers\Assets;

use App\CQRS\Assets\Commands\CheckoutAssetCommand;
use App\CQRS\Assets\Queries\GetAssetCheckoutFormQuery;
use App\CQRS\Contracts\Mediator;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssetCheckoutRequest;
use App\Models\Asset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AssetCheckoutController extends Controller
{
    public function __construct(
        private readonly Mediator $mediator,
    ) {}

    /**
     * Returns a view that presents a form to check an asset out to a user.
     */
    public function create(Request $request, Asset $asset): View|RedirectResponse
    {
        $this->authorize('checkout', $asset);

        $result = $this->mediator->query(new GetAssetCheckoutFormQuery(
            asset: $asset,
            requestId: $request->integer('request_id') ?: null,
        ));

        return match ($result->status) {
            'invalid_model' => redirect()->route('hardware.show', $asset)
                ->with('error', trans('admin/hardware/general.model_invalid_fix')),
            'invalid_asset' => redirect()->route('hardware.edit', $asset)
                ->withErrors($result->errors)
                ->with('multi_error_messages', $result->errors->all()),
            'ready' => view('hardware/checkout', ['asset' => $result->asset])
                ->with('statusLabel_list', $result->statusLabelList)
                ->with('table_name', 'Assets')
                ->with('item', $result->asset)
                ->with('checkoutRequest', $result->checkoutRequest)
                ->with('otherPendingRequests', $result->otherPendingRequests),
            default => redirect()->route('hardware.index')
                ->with('error', trans('admin/hardware/message.checkout.not_available')),
        };
    }

    /**
     * Validate and process the form data to check out an asset to a user.
     */
    public function store(AssetCheckoutRequest $request, $assetId): RedirectResponse
    {
        $result = $this->mediator->send(new CheckoutAssetCommand(
            request: $request,
            assetId: $assetId,
            actor: auth()->user(),
        ));

        if (in_array($result->status, ['success', 'sign_in_place', 'failed'], true)) {
            session()->put([
                'redirect_option' => $request->input('redirect_option'),
                'checkout_to_type' => $request->input('checkout_to_type'),
                'sign_in_place' => $request->boolean('sign_in_place'),
            ]);
        }

        return match ($result->status) {
            'not_found', 'not_available' => redirect()->route('hardware.index')
                ->with('error', $result->errorMessage),
            'invalid_model' => redirect()->route('hardware.show', $result->asset)
                ->with('error', $result->errorMessage),
            'company_mismatch' => redirect()->route('hardware.checkout.create', $result->asset)
                ->with('error', $result->errorMessage),
            'location_not_found', 'license_unavailable' => redirect()->back()
                ->withInput()
                ->with('error', $result->errorMessage),
            'sign_in_place' => $this->redirectToSignInPlace($result->asset, $result->signInPlaceAcceptance->id),
            'success' => Helper::getRedirectOption($request, $result->asset->id, 'Assets')
                ->with('success', trans('admin/hardware/message.checkout.success')),
            'target_not_found' => redirect()->back()
                ->with('error', $result->errorMessage)
                ->withErrors($result->errors ?? [])
                ->with('multi_error_messages', $result->errors ? $result->errors->all() : []),
            'not_allowed' => redirect()->back()->with('error', $result->errorMessage),
            default => redirect()->route('hardware.checkout.create', $result->asset)
                ->with('error', $result->errorMessage)
                ->with('multi_error_messages', $result->errors ? $result->errors->all() : []),
        };
    }

    private function redirectToSignInPlace(Asset $asset, int $acceptanceId): RedirectResponse
    {
        session([
            'sign_in_place_acceptance_id' => $acceptanceId,
            'sign_in_place_item_id' => $asset->id,
            'sign_in_place_resource_type' => 'Assets',
        ]);

        return redirect()->route('account.accept.item', $acceptanceId)
            ->with('success', trans('admin/hardware/message.checkout.success'));
    }
}
