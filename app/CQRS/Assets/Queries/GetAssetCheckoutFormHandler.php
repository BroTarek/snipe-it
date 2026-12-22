<?php

namespace App\CQRS\Assets\Queries;

use App\CQRS\Assets\Results\AssetCheckoutFormResult;
use App\CQRS\Contracts\QueryHandler;
use App\Helpers\Helper;
use App\Models\Asset;
use App\Models\CheckoutRequest;

class GetAssetCheckoutFormHandler implements QueryHandler
{
    public function handle(GetAssetCheckoutFormQuery $query): AssetCheckoutFormResult
    {
        $asset = $query->asset;

        if (! $asset->model) {
            return new AssetCheckoutFormResult(
                status: 'invalid_model',
                asset: $asset,
            );
        }

        if ($asset->isInvalid()) {
            return new AssetCheckoutFormResult(
                status: 'invalid_asset',
                asset: $asset,
                errors: $asset->getErrors(),
            );
        }

        if (! $asset->availableForCheckout()) {
            return new AssetCheckoutFormResult(
                status: 'not_available',
                asset: $asset,
            );
        }

        $context = CheckoutRequest::contextForCheckout(
            $query->requestId,
            Asset::class,
            $asset->id,
        );

        return new AssetCheckoutFormResult(
            status: 'ready',
            asset: $asset,
            statusLabelList: Helper::deployableStatusLabelList(),
            checkoutRequest: $context['checkoutRequest'],
            otherPendingRequests: $context['otherPendingRequests'],
        );
    }
}
